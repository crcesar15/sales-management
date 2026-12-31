<?php

declare(strict_types=1);

use App\Enums\CashRegisterShiftStatus;
use App\Enums\PermissionsEnum as Grant;
use App\Enums\PurchaseOrderStatus;
use App\Enums\SalesOrderOrigin;
use App\Enums\SalesOrderStatus;
use App\Models\Batch;
use App\Models\CashRegister;
use App\Models\CashRegisterShift;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\PurchaseOrder;
use App\Models\ReceiptReassignment;
use App\Models\SalesOrder;
use App\Models\SalesOrderPayment;
use App\Models\SalesReceipt;
use App\Models\Store;
use App\Models\User;
use App\Services\SettingsService;
use Carbon\CarbonImmutable;
use Database\Seeders\SettingsSeeder;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Foundation\Application;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Support\ViewErrorBag;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;
use League\Flysystem\Config;
use League\Flysystem\Filesystem as Flysystem;
use League\Flysystem\Local\LocalFilesystemAdapter;
use League\Flysystem\UnableToWriteFile;
use Spatie\Activitylog\Models\Activity;
use Spatie\MediaLibrary\MediaCollections\Events\MediaHasBeenAddedEvent;
use Spatie\MediaLibrary\MediaCollections\Models\Media;
use Symfony\Component\HttpFoundation\Response;

/**
 * @param  array<string, mixed>  $fields
 * @return array<string, mixed>
 */
function adminCollectionInput(array $fields = []): array
{
    return array_replace([
        'operation_id' => (string) Str::uuid(),
        'payment_method' => 'cash',
        'amount' => '90.00',
        'effective_business_date' => '2026-06-16',
    ], $fields);
}

/**
 * @param  array<string, mixed>  $fields
 * @return array<string, mixed>
 */
function adminQrCollection(array $fields = []): array
{
    return adminCollectionInput($fields + ['payment_method' => 'qr', 'qr_confirmed' => true]);
}

/** @return array<string, mixed> */
function adminCollectionState(SalesOrder $sale, CashRegisterShift $shift): array
{
    return [
        'order' => Pest\Laravel\get(route('sales-orders.show', $sale))->assertOk()->assertInertia()->inertiaProps('order'),
        'drawer' => Pest\Laravel\get(route('shifts.show', $shift))->assertOk()->assertInertia()->inertiaProps('reconciliation'),
        'ledger' => $sale->receivableEntries()->orderBy('id')->get()->toArray(),
        'audit_count' => Activity::query()->count(),
        'private_files' => Storage::disk('local')->allFiles(),
        'public_files' => Storage::disk('public')->allFiles(),
    ];
}

/** @return array<string, mixed> */
function adminCollectionProofState(SalesOrder $sale, CashRegisterShift $shift): array
{
    return adminCollectionState($sale, $shift) + [
        'media' => Media::query()->orderBy('id')->get()->toArray(),
        'audit' => Activity::query()->orderBy('id')->get()->toArray(),
    ];
}

/**
 * @param  TestResponse<Response>  $response
 * @param  array<string, mixed>  $before
 */
function assertAdminCollectionProofRejected(TestResponse $response, string $show, array $before, SalesOrder $sale, CashRegisterShift $shift): void
{
    $errors = session('errors');
    $hasProofError = $errors instanceof ViewErrorBag && $errors->getBag('default')->has('proof');
    $after = adminCollectionProofState($sale, $shift);
    $effects = array_filter($after, fn ($value, string $key): bool => $value !== $before[$key], ARRAY_FILTER_USE_BOTH);

    expect([
        'status' => $response->getStatusCode(),
        'redirect' => $response->headers->get('Location'),
        'proof error' => $hasProofError,
        'changed effects' => array_keys($effects),
    ])->toBe(['status' => 302, 'redirect' => $show, 'proof error' => true, 'changed effects' => []]);
}

final class AdminCollectionProofUpload extends UploadedFile
{
    public function __construct(private readonly UploadedFile $fake, string $clientMime)
    {
        parent::__construct($this->fake->getPathname(), $this->fake->getClientOriginalName(), $clientMime, UPLOAD_ERR_OK, true);
    }
}

final class AdminCollectionWriteThenFailAdapter extends LocalFilesystemAdapter
{
    public bool $wrote = false;

    public function write(string $path, string $contents, Config $config): void
    {
        parent::write($path, $contents, $config);
        $this->wrote = true;

        throw UnableToWriteFile::atLocation($path, 'Synthetic failure after writing proof.');
    }

    public function writeStream(string $path, $contents, Config $config): void
    {
        parent::writeStream($path, $contents, $config);
        $this->wrote = true;

        throw UnableToWriteFile::atLocation($path, 'Synthetic failure after writing proof.');
    }
}

function adminCollectionUpload(string $name, string $bytes, string $clientMime): UploadedFile
{
    // Keep the fake's temp handle alive while using the real UploadedFile MIME detection.
    return new AdminCollectionProofUpload(UploadedFile::fake()->createWithContent($name, $bytes), $clientMime);
}

function adminCollectionPdf(?int $size = null, string $note = 'original'): string
{
    $pdf = "%PDF-1.4\n% {$note}\n";
    $objects = [
        '<< /Type /Catalog /Pages 2 0 R >>',
        '<< /Type /Pages /Kids [3 0 R] /Count 1 >>',
        '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 200 200] >>',
    ];
    $offsets = [];
    foreach ($objects as $i => $object) {
        $offsets[] = mb_strlen($pdf, '8bit');
        $pdf .= ($i + 1) . " 0 obj\n{$object}\nendobj\n";
    }
    $xref = mb_strlen($pdf, '8bit');
    $pdf .= "xref\n0 4\n0000000000 65535 f \n";
    foreach ($offsets as $offset) {
        $pdf .= sprintf("%010d 00000 n \n", $offset);
    }
    $pdf .= "trailer\n<< /Size 4 /Root 1 0 R >>\nstartxref\n{$xref}\n%%EOF\n";

    return $size === null ? $pdf : mb_str_pad($pdf, $size, "\n", encoding: '8bit');
}

function adminCollectionImage(string $extension): string
{
    $image = imagecreatetruecolor(2, 2);
    if ($image === false) {
        throw new RuntimeException('Could not create a synthetic receipt image.');
    }
    ob_start();
    try {
        $extension === 'jpg' ? imagejpeg($image) : imagepng($image);

        return (string) ob_get_contents();
    } finally {
        ob_end_clean();
    }
}

/** @param TestResponse<Response> $download */
function assertAdminCollectionDownload(TestResponse $download, string $name, string $bytes): void
{
    $download->assertOk()->assertDownload($name);
    ob_start();
    try {
        $download->baseResponse->sendContent();
        expect(ob_get_contents())->toBe($bytes);
    } finally {
        ob_end_clean();
    }
}

/**
 * @pest-property User $collector
 * @pest-property Store $store
 * @pest-property CashRegisterShift $shift
 * @pest-property SalesOrder $sale
 * @pest-property string $testStorage
 */
beforeEach(function (): void {
    $this->withoutVite();
    $this->travelTo(CarbonImmutable::parse('2026-06-16T04:05:00Z'));
    $this->seed(SettingsSeeder::class);
    $this->testStorage = sys_get_temp_dir() . '/sales-admin-collection-' . Str::uuid();
    $app = app(Application::class);
    $originalStorage = $app->storagePath();
    $app->useStoragePath($this->testStorage);
    try {
        Storage::fake('local', ['throw' => true]);
        Storage::fake('public', ['throw' => true]);
    } finally {
        $app->useStoragePath($originalStorage);
    }
    $this->store = Store::factory()->create(['status' => 'active']);
    $register = CashRegister::factory()->for($this->store)->create();
    $this->collector = User::factory()->create()->givePermissionTo(
        Grant::SALES_VIEW, Grant::SALES_MANAGE, Grant::SHIFTS_VIEW, Grant::SHIFTS_OPEN, Grant::SHIFTS_CLOSE,
    );
    $this->collector->stores()->attach($this->store);
    $this->actingAs($this->collector)->post(route('shifts.open'), ['cash_register_id' => $register->id, 'opening_balance' => '50.00'])
        ->assertRedirect(route('shifts'))->assertSessionHasNoErrors();
    $this->shift = $register->currentShift()->firstOrFail();
    $this->travelTo(CarbonImmutable::parse('2026-06-16T04:30:00Z'));
    $this->sale = SalesOrder::factory()->for($this->collector)->for($this->store)->create([
        'status' => SalesOrderStatus::FULFILLED,
        'fulfilled_at' => '2026-06-15 20:00:00',
        'sub_total' => '90.00',
        'total' => '90.00',
    ]);
});

afterEach(function (): void {
    (new Filesystem)->deleteDirectory($this->testStorage);
});

it('posts only net cash and exact change for a full or deliberately edited partial collection', function (string $amount, string $tender, string $balance, string $cashCount, string $redirect): void {
    $this->post(route('sales-orders.pay', $this->sale), adminCollectionInput(['amount' => $amount, 'tendered_amount' => $tender]))
        ->assertRedirect(route($redirect, $this->sale))->assertSessionHasNoErrors();

    $this->get(route('sales-orders.show', $this->sale))->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('order.exact.outstanding_balance', $balance)
        ->where('order.exact.total', '90.00')
        ->has('order.payments', 1)
        ->where('order.payments.0.exact.amount', $amount)
        ->where('order.payments.0.exact.tendered_amount', $tender)
        ->where('order.payments.0.exact.change_amount', '10.00')
        ->has('order.receipts', 1)
        ->where('order.receipts.0.received_amount', $amount)
        ->where('order.receipts.0.settlement_rounding', '0.00')
        ->where('order.receipts.0.excess_amount', '0.00')
        ->where('order.receipts.0.proof_url', null));
    reviewShiftCount($this->shift, $cashCount)
        ->assertJsonPath('data.cash_sales_count', 1)
        ->assertJsonPath('data.exact.cash_sales', $amount)
        ->assertJsonPath('data.exact.expected_closing', $cashCount);
})->with([
    'full' => ['90.00', '100.00', '0.00', '140.00', 'sales-orders.show'],
    'explicit partial' => ['40.00', '50.00', '50.00', '90.00', 'sales-orders.show'],
]);

it('includes registered payments and their receipt evidence on the administrative edit page', function (): void {
    $order = SalesOrder::factory()->for($this->collector)->for($this->store)->create([
        'origin' => SalesOrderOrigin::ADMINISTRATION,
        'status' => SalesOrderStatus::VALIDATED,
        'validated_at' => now(),
        'sub_total' => '90.00',
        'total' => '90.00',
    ]);
    $edit = route('sales-orders.edit', $order);
    $pay = route('sales-orders.pay', $order);
    $this->post($pay, adminCollectionInput(['amount' => '40.00']))->assertRedirect($edit)->assertSessionHasNoErrors();
    $bytes = adminCollectionPdf();
    $this->post($pay, adminQrCollection(['amount' => '50.00', 'proof' => adminCollectionUpload('receipt.pdf', $bytes, 'application/pdf')]))
        ->assertRedirect($edit)->assertSessionHasNoErrors();

    $page = $this->get($edit)->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('SalesOrders/Edit/Index')
        ->where('order.status', 'validated')->where('order.exact.outstanding_balance', '0.00')
        ->has('order.payments', 2)->has('order.receipts', 2)
        ->where('order.receipts.0.payment_method', 'cash')->where('order.receipts.0.received_amount', '40.00')
        ->where('order.receipts.1.payment_method', 'qr')->where('order.receipts.1.received_amount', '50.00'));
    $proofUrl = $page->inertiaProps('order.receipts.1.proof_url');
    expect($page->inertiaProps('order.receipts.0.sales_order_payment_id'))->toBe($page->inertiaProps('order.payments.0.id'))
        ->and($page->inertiaProps('order.receipts.1.sales_order_payment_id'))->toBe($page->inertiaProps('order.payments.1.id'))
        ->and($proofUrl)->toBeString();
    assertAdminCollectionDownload($this->get($proofUrl), 'receipt.pdf', $bytes);

    $outside = User::factory()->create()->givePermissionTo(Grant::SALES_MANAGE, Grant::SALES_VIEW, Grant::SALES_VIEW_ALL);
    $this->actingAs($outside)->get($edit)->assertForbidden();
    $this->get($proofUrl)->assertForbidden();
});

it('keeps exact settlement rounding separate from the cash retained and the original debt', function (): void {
    $this->sale->update(['sub_total' => '10.125', 'total' => '10.125', 'monetary_precision' => 3]);
    $this->post(route('sales-orders.pay', $this->sale), adminCollectionInput(['amount' => '10.13', 'tendered_amount' => '20.00']))
        ->assertRedirect(route('sales-orders.show', $this->sale))->assertSessionHasNoErrors();

    $this->get(route('sales-orders.show', $this->sale))->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('order.exact.total', '10.125')
        ->where('order.exact.outstanding_balance', '0.00')
        ->where('order.payments.0.exact.amount', '10.125')
        ->where('order.payments.0.exact.change_amount', '9.87')
        ->where('order.receipts.0.received_amount', '10.13')
        ->where('order.receipts.0.settlement_rounding', '0.005')
        ->where('order.receipts.0.excess_amount', '0.00'));
    reviewShiftCount($this->shift, '60.13')->assertJsonPath('data.exact.cash_sales', '10.13');
});

it('keeps an advance and full prepayment separate from delivery and charges only delivered debt', function (string $advance, string $pending): void {
    $variant = ProductVariant::factory()->for(Product::factory())->create();
    Batch::factory()->create([
        'product_variant_id' => $variant->id,
        'store_id' => $this->store->id,
        'expiry_date' => now()->addMonth(),
        'initial_quantity' => 10,
        'remaining_quantity' => 10,
        'sold_quantity' => 0,
        'status' => 'active',
    ]);
    $this->collector->givePermissionTo(Grant::SALES_CREATE);
    $this->post(route('sales-orders.store'), [
        'store_id' => $this->store->id,
        'items' => [['product_variant_id' => $variant->id, 'quantity' => 1, 'unit_price' => '200.00']],
    ])->assertRedirect()->assertSessionHasNoErrors();
    $this->collector->revokePermissionTo(Grant::SALES_CREATE);
    $order = SalesOrder::query()->whereKeyNot($this->sale->id)->sole();
    $order->update(['customer_id' => $this->sale->customer_id]);
    $edit = route('sales-orders.edit', $order);
    $show = route('sales-orders.show', $order);
    $url = route('sales-orders.pay', $order);
    $this->patch(route('sales-orders.validate', $order))->assertRedirect($edit)->assertSessionHasNoErrors();
    $this->post($url, adminCollectionInput(['amount' => $advance]))->assertRedirect($edit)->assertSessionHasNoErrors();
    $this->get($edit)->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('order.status', 'validated')
        ->where('order.fulfilled_at', null)
        ->where('order.exact.total', '200.00')
        ->where('order.exact.outstanding_balance', $pending));
    expect($order->receivableEntries()->count())->toBe(0);

    $token = $this->getJson(route('api.v1.sales-orders.handover-preview', $order))->assertOk()->json('data.token');
    $paidInAdvance = $pending === '0.00';
    $this->patch(route('sales-orders.fulfill', $order), ['handover_token' => $token])
        ->assertRedirect($show)->assertSessionHasNoErrors();
    $this->get($show)->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('order.status', $paidInAdvance ? 'completed' : 'fulfilled')
        ->where('order.exact.outstanding_balance', $pending));
    if ($paidInAdvance) {
        expect($order->receivableEntries()->count())->toBe(0);

        return;
    }

    expect($order->receivableEntries()->where('type', 'charge')->sole()->amount)->toBe('150.00');
    $this->post($url, adminCollectionInput(['amount' => '60.00']))->assertRedirect($show)->assertSessionHasNoErrors();
    $this->get($show)->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('order.status', 'fulfilled')->where('order.exact.outstanding_balance', '90.00')->has('order.receipts', 2));
    expect($order->receivableEntries()->where('type', 'payment')->sole()->amount)->toBe('60.00');
})->with([
    'partial advance' => ['50.00', '150.00'],
    'full prepayment' => ['200.00', '0.00'],
]);

it('retains actual confirmed partial QR and independent civil and registration timestamps', function (?string $effectiveAt, ?string $utc): void {
    $fields = ['amount' => '80.00', 'effective_business_date' => '2026-06-15', 'reference' => 'Provider confirmation 52'];
    if ($effectiveAt !== null) {
        $fields['effective_at'] = $effectiveAt;
    }
    $this->post(route('sales-orders.pay', $this->sale), adminQrCollection($fields))
        ->assertRedirect(route('sales-orders.show', $this->sale))->assertSessionHasNoErrors();

    $this->get(route('sales-orders.show', $this->sale))->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('order.exact.outstanding_balance', '10.00')
        ->where('order.payments.0.exact.amount', '80.00')
        ->has('order.receipts', 1, fn (Assert $receipt) => $receipt
            ->where('user_id', $this->collector->id)
            ->where('cash_register_shift_id', $this->shift->id)
            ->where('payment_method', 'qr')
            ->where('reference', 'Provider confirmation 52')
            ->where('effective_business_date', '2026-06-15')
            ->where('effective_at', $utc)
            ->where('registered_at', '2026-06-16T04:30:00.000000Z')
            ->where('confirmed_at', '2026-06-16T04:30:00.000000Z')
            ->where('received_amount', '80.00')
            ->where('excess_amount', '0.00')->etc()));
    reviewShiftCount($this->shift, '50.00')->assertJsonPath('data.cash_sales_count', 0);
    if ($utc !== null) {
        // Arrange a closed shift for the Settings guard; QR review/close is not under test here.
        $this->shift->update(['status' => CashRegisterShiftStatus::CLOSED, 'closed_at' => now()]);
        $settingsActor = User::factory()->create()->givePermissionTo(Grant::SETTINGS_MANAGE);
        app(SettingsService::class)->updateGroup('general', [
            'timezone' => 'America/Halifax',
            'timezone_confirmation' => ['from' => 'America/La_Paz', 'to' => 'America/Halifax', 'version' => 0],
        ], $settingsActor);
        $this->get(route('sales-orders.show', $this->sale))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('order.receipts.0.effective_business_date', '2026-06-15')
            ->where('order.receipts.0.effective_at', $utc)
            ->where('order.receipts.0.registered_at', '2026-06-16T04:30:00.000000Z'));
    }
})->with([
    'date only' => [null, null],
    'actual offset-bearing time' => ['2026-06-15T23:45:00-04:00', '2026-06-16T03:45:00.000000Z'],
]);

it('rejects new Admin QR receipts above the rounded collectible balance without financial effects', function (bool $settled): void {
    $sale = $this->sale;
    $sale->update(['sub_total' => '10.125', 'total' => '10.125', 'monetary_precision' => 3]);
    $url = route('sales-orders.pay', $sale);
    $show = route('sales-orders.show', $sale);

    if ($settled) {
        $this->post($url, adminQrCollection(['amount' => '10.13']))->assertRedirect($show)->assertSessionHasNoErrors();
    }
    $before = adminCollectionState($sale, $this->shift);

    $this->from($show)->post($url, adminQrCollection(['amount' => $settled ? '0.01' : '10.14']))
        ->assertRedirect($show)
        ->assertSessionHasErrors(['payments' => 'El importe por QR no puede superar el importe a cobrar.']);

    expect(adminCollectionState($sale, $this->shift))->toBe($before);
})->with([
    'one minor unit above the rounded balance' => [false],
    'new QR after settlement' => [true],
]);

it('accepts a partial Admin QR and rounded settlement and replays that settlement without new effects', function (): void {
    $sale = $this->sale;
    $sale->update(['sub_total' => '10.125', 'total' => '10.125', 'monetary_precision' => 3]);
    $url = route('sales-orders.pay', $sale);
    $show = route('sales-orders.show', $sale);

    $this->post($url, adminQrCollection(['amount' => '5.00']))->assertRedirect($show)->assertSessionHasNoErrors();
    $this->get($show)->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('order.exact.outstanding_balance', '5.125')
        ->has('order.receipts', 1)
        ->where('order.receipts.0.received_amount', '5.00'));

    $settlement = adminQrCollection(['amount' => '5.13']);
    $this->post($url, $settlement)->assertRedirect($show)->assertSessionHasNoErrors();
    $this->get($show)->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('order.exact.outstanding_balance', '0.00')
        ->has('order.payments', 2)
        ->has('order.receipts', 2));
    $before = adminCollectionState($sale, $this->shift);
    $receipts = $before['order']['receipts'];
    \PHPUnit\Framework\assertIsArray($receipts);
    $receipt = collect($receipts)->firstWhere('received_amount', '5.13');
    expect($receipt['settlement_rounding'])->toBe('0.005')
        ->and($receipt['excess_amount'])->toBe('0.00');

    $this->post($url, $settlement)->assertRedirect($show)->assertSessionHasNoErrors();
    expect(adminCollectionState($sale, $this->shift))->toBe($before);
});

it('rejects malformed collections and business-rule violations without financial or file effects', function (array $fields, string $key, ?string $message = null): void {
    $before = adminCollectionState($this->sale, $this->shift);
    $show = route('sales-orders.show', $this->sale);
    $payload = adminCollectionInput($fields);
    if (array_key_exists('effective_business_date', $fields) && $fields['effective_business_date'] === null) {
        unset($payload['effective_business_date']);
    }
    $this->from($show)->post(route('sales-orders.pay', $this->sale), $payload)
        ->assertRedirect($show)->assertSessionHasErrors($message === null ? [$key] : [$key => $message]);
    expect(adminCollectionState($this->sale, $this->shift))->toBe($before);
})->with([
    'invalid operation identity' => [['operation_id' => 'not-a-uuid'], 'operation_id'],
    'no silent cash partial' => [['tendered_amount' => '80.00'], 'payments', 'Cash tender must cover the amount received.'],
    'cash over-application' => [['amount' => '90.01'], 'payments', 'Cash payments cannot exceed the amount to collect.'],
    'zero' => [['amount' => '0.00'], 'amount'],
    'negative' => [['amount' => '-1.00'], 'amount'],
    'past cash from before this shift' => [['effective_business_date' => '2026-06-15', 'effective_at' => '2026-06-15T23:55:00-04:00'], 'payments', 'Cash must have been received within this shift.'],
    'required civil date' => [['effective_business_date' => null], 'effective_business_date'],
    'malformed civil date' => [['effective_business_date' => '2026-02-30'], 'effective_business_date'],
    'future civil date' => [['effective_business_date' => '2026-06-17'], 'payments', 'The effective receipt date or time is invalid.'],
    'future effective instant' => [['effective_at' => '2026-06-16T00:31:00-04:00'], 'payments', 'The effective receipt date or time is invalid.'],
    'civil day and timestamp disagree' => [['payment_method' => 'qr', 'qr_confirmed' => true, 'effective_at' => '2026-06-15T23:59:00-04:00'], 'payments', 'The effective receipt date or time is invalid.'],
    'offset is required when supplying time' => [['effective_at' => '2026-06-16T00:15:00'], 'effective_at'],
    'direct transfer' => [['payment_method' => 'transfer'], 'payment_method'],
    'direct credit card' => [['payment_method' => 'credit_card'], 'payment_method'],
    'reference without QR confirmation' => [['payment_method' => 'qr', 'reference' => 'Screenshot claimed'], 'qr_confirmed'],
    'false confirmation' => [['payment_method' => 'qr', 'qr_confirmed' => false], 'qr_confirmed'],
]);

it('rejects a JSON number instead of an exact amount string without posting', function (): void {
    $before = adminCollectionState($this->sale, $this->shift);
    $this->postJson(route('sales-orders.pay', $this->sale), adminCollectionInput(['amount' => 90]))
        ->assertUnprocessable()->assertJsonValidationErrors(['amount']);
    expect(adminCollectionState($this->sale, $this->shift))->toBe($before);
});

it('rejects the obsolete batch even when the old transfer or cash fields would have posted', function (): void {
    $before = adminCollectionState($this->sale, $this->shift);
    $show = route('sales-orders.show', $this->sale);
    $batch = ['payments' => [
        ['payment_method' => 'transfer', 'amount' => '20.00'],
        ['payment_method' => 'cash', 'amount' => '70.00'],
    ]];
    $url = route('sales-orders.pay', $this->sale);
    $this->from($show)->post($url, $batch)->assertRedirect($show)->assertSessionHasErrors(['operation_id']);
    expect(adminCollectionState($this->sale, $this->shift))->toBe($before);

    $this->from($show)->post($url, adminCollectionInput() + $batch)->assertRedirect($show)->assertSessionHasErrors(['payments']);
    expect(adminCollectionState($this->sale, $this->shift))->toBe($before);
});

it('keeps an existing unshifted transfer in authorized sale payment history', function (): void {
    SalesOrderPayment::factory()->for($this->sale)->for($this->collector)->create([
        'payment_method' => 'transfer',
        'amount' => '21.00',
        'cash_register_shift_id' => null,
        'reference' => 'Old transfer',
    ]);

    $reader = User::factory()->create()->givePermissionTo(Grant::SALES_VIEW, Grant::SALES_VIEW_ALL);
    $reader->stores()->attach($this->store);
    $this->actingAs($reader)->get(route('sales-orders.show', $this->sale))->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('order.exact.outstanding_balance', '69.00')
        ->has('order.payments', 1)
        ->where('order.payments.0.payment_method', 'transfer')
        ->where('order.payments.0.exact.amount', '21.00')
        ->where('order.payments.0.cash_register_shift_id', null)
        ->where('order.payments.0.reference', 'Old transfer'));
});

it('leaves the independent purchase payment methods available', function (string $method): void {
    $this->collector->givePermissionTo(Grant::PURCHASE_ORDERS_EDIT);
    $purchase = PurchaseOrder::factory()->create(['status' => PurchaseOrderStatus::APPROVED]);
    $show = route('purchase-orders.show', $purchase);
    $this->from($show)->patch(route('purchase-orders.pay', $purchase), [
        'proof_of_payment_type' => $method,
        'proof_of_payment_number' => 'Purchase reference 25',
    ])->assertRedirect($show)->assertSessionHasNoErrors();
    expect($purchase->refresh()->is_paid)->toBeTrue()
        ->and($purchase->proof_of_payment_type?->value)->toBe($method);
})->with(['transfer', 'credit_card']);

it('does not let consultation or an unrelated sale scope authorize collection', function (): void {
    $outsider = User::factory()->create()->givePermissionTo(Grant::SALES_VIEW, Grant::SALES_MANAGE);
    $outsider->stores()->attach($this->store);
    CashRegisterShift::factory()->for($outsider, 'cashier')->for(CashRegister::factory()->for($this->store), 'register')
        ->create(['opened_at' => '2026-06-16 04:05:00']);

    $before = adminCollectionState($this->sale, $this->shift);
    $url = route('sales-orders.pay', $this->sale);
    $this->collector->revokePermissionTo(Grant::SALES_MANAGE);
    $this->postJson($url, adminCollectionInput())->assertForbidden();
    $this->collector->givePermissionTo(Grant::SALES_MANAGE);
    $this->actingAs($outsider)->postJson($url, adminCollectionInput())->assertForbidden();
    $this->actingAs($this->collector);
    expect(adminCollectionState($this->sale, $this->shift))->toBe($before);
});

it('requires an open receiving shift even for confirmed QR', function (): void {
    $review = reviewShiftCount($this->shift, '50.00');
    $this->patch(route('shifts.close', $this->shift), ['closing_balance' => '50.00', 'review_token' => $review->json('data.review_token')])
        ->assertRedirect(route('shifts'))->assertSessionHasNoErrors();
    $before = adminCollectionState($this->sale, $this->shift);
    $show = route('sales-orders.show', $this->sale);
    $this->from($show)->post(route('sales-orders.pay', $this->sale), adminQrCollection())
        ->assertRedirect($show)->assertSessionHasErrors(['payments'])
        ->assertSessionDoesntHaveErrors(['payments' => 'The payments field is required.']);
    expect(adminCollectionState($this->sale, $this->shift))->toBe($before);
});

it('stores original allowed proof privately and permits scoped download without a shift', function (string $extension, string $mime): void {
    $bytes = $extension === 'pdf' ? adminCollectionPdf(5 * 1024 * 1024) : adminCollectionImage($extension);
    $name = "receipt.{$extension}";
    $show = route('sales-orders.show', $this->sale);
    $proof = adminCollectionUpload($name, $bytes, $mime);
    expect($proof->getMimeType())->toBe($mime);
    $this->post(route('sales-orders.pay', $this->sale), adminQrCollection(['proof' => $proof]))
        ->assertRedirect($show)->assertSessionHasNoErrors();
    $this->get($show)->assertOk()->assertInertia(fn (Assert $page) => $page->has('order.receipts', 1)->has('order.receipts.0.proof_url'));
    $receipt = $this->get($show)->assertInertia()->inertiaProps('order.receipts.0');
    expect($receipt)->toBeArray();
    $download = route('sales-orders.receipts.proof', [$this->sale, $receipt['id']]);
    expect($receipt['proof_url'])->toBe($download)
        ->and(Storage::disk('local')->allFiles())->toHaveCount(1)
        ->and(Storage::disk('public')->allFiles())->toBeEmpty();

    $reader = User::factory()->create()->givePermissionTo(Grant::SALES_VIEW, Grant::SALES_VIEW_ALL);
    $reader->stores()->attach($this->store);
    $this->actingAs($reader);
    assertAdminCollectionDownload($this->get($download), $name, $bytes);

    $differentSale = SalesOrder::factory()->for($reader)->for($this->store)->create();
    $this->getJson(route('sales-orders.receipts.proof', [$differentSale, $receipt['id']]))->assertNotFound();
    $reader->revokePermissionTo(Grant::SALES_VIEW_ALL);
    $this->getJson($download)->assertForbidden();
    $foreign = User::factory()->create()->givePermissionTo(Grant::SALES_VIEW, Grant::SALES_VIEW_ALL);
    $this->actingAs($foreign)->getJson($download)->assertForbidden();
})->with([['jpg', 'image/jpeg'], ['png', 'image/png'], ['pdf', 'application/pdf']]);

it('rejects oversized proof, spoofed content and proof without QR confirmation without posting', function (string $kind, string $key): void {
    $proof = match ($kind) {
        'oversize' => adminCollectionUpload('receipt.pdf', adminCollectionPdf(5 * 1024 * 1024 + 1), 'application/pdf'),
        'spoof' => adminCollectionUpload('receipt.pdf', 'This is not a PDF.', 'application/pdf'),
        default => adminCollectionUpload('receipt.pdf', adminCollectionPdf(), 'application/pdf'),
    };
    if ($kind === 'spoof') {
        expect($proof->getClientMimeType())->toBe('application/pdf')->and($proof->getMimeType())->toBe('text/plain');
    }
    $payload = adminQrCollection(['proof' => $proof]);
    if ($kind === 'unconfirmed') {
        unset($payload['qr_confirmed']);
    }
    $before = adminCollectionState($this->sale, $this->shift);
    $show = route('sales-orders.show', $this->sale);
    $this->from($show)->post(route('sales-orders.pay', $this->sale), $payload)
        ->assertRedirect($show)->assertSessionHasErrors([$key]);
    expect(adminCollectionState($this->sale, $this->shift))->toBe($before);
})->with([['oversize', 'proof'], ['spoof', 'proof'], ['unconfirmed', 'qr_confirmed']]);

it('rejects MIME-recognizable incomplete proof without posting or retaining it', function (string $extension, string $mime): void {
    $bytes = $extension === 'png' ? mb_substr(adminCollectionImage('png'), 0, 24, '8bit') : "%PDF-1.4\n";
    $proof = adminCollectionUpload("incomplete.{$extension}", $bytes, $mime);
    expect($proof->getMimeType())->toBe($mime);

    $before = adminCollectionProofState($this->sale, $this->shift);
    $show = route('sales-orders.show', $this->sale);
    $response = $this->from($show)->post(route('sales-orders.pay', $this->sale), adminQrCollection(['proof' => $proof]));
    assertAdminCollectionProofRejected($response, $show, $before, $this->sale, $this->shift);
})->with(['truncated PNG' => ['png', 'image/png'], 'header-only PDF' => ['pdf', 'application/pdf']]);

it('compensates a proof-added listener failure after writing the original bytes and permits retry', function (): void {
    $name = 'listener-failure.pdf';
    $bytes = adminCollectionPdf();
    $payload = adminCollectionInput(['tendered_amount' => '100.00']);
    $show = route('sales-orders.show', $this->sale);
    $url = route('sales-orders.pay', $this->sale);
    $failOnce = true;
    $bytesAtFailure = null;
    Event::listen(MediaHasBeenAddedEvent::class, function (MediaHasBeenAddedEvent $event) use ($name, &$failOnce, &$bytesAtFailure): void {
        $media = $event->media;
        if (! $failOnce || $media->collection_name !== SalesReceipt::PROOF_COLLECTION || $media->name !== $name) {
            return;
        }
        $failOnce = false;
        $bytesAtFailure = Storage::disk($media->disk)->get($media->getPathRelativeToRoot());

        throw new RuntimeException('Synthetic proof-added listener failed after the file was written.');
    });

    $before = adminCollectionProofState($this->sale, $this->shift);
    $response = $this->from($show)->post($url, $payload + ['proof' => adminCollectionUpload($name, $bytes, 'application/pdf')]);
    expect($bytesAtFailure)->toBe($bytes);
    assertAdminCollectionProofRejected($response, $show, $before, $this->sale, $this->shift);

    $this->post($url, $payload + ['proof' => adminCollectionUpload($name, $bytes, 'application/pdf')])
        ->assertRedirect($show)->assertSessionHasNoErrors();
    $page = $this->get($show)->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('order.exact.outstanding_balance', '0.00')->has('order.payments', 1)->has('order.receipts', 1))->assertInertia();
    $proofUrl = $page->inertiaProps('order.receipts.0.proof_url');
    expect($proofUrl)->toBeString()
        ->and(Media::query()->count())->toBe(1)
        ->and(Storage::disk('local')->allFiles())->toHaveCount(1)
        ->and(Storage::disk('public')->allFiles())->toBeEmpty();
    assertAdminCollectionDownload($this->get($proofUrl), $name, $bytes);
    reviewShiftCount($this->shift, '140.00')->assertJsonPath('data.cash_sales_count', 1);
});

it('rolls back a real attachment write failure and accepts a retry of that same operation', function (bool $writeBeforeFailure): void {
    $before = adminCollectionState($this->sale, $this->shift);
    $bytes = adminCollectionPdf();
    $payload = adminCollectionInput(['tendered_amount' => '100.00']);
    $show = route('sales-orders.show', $this->sale);
    $url = route('sales-orders.pay', $this->sale);
    $disk = Storage::disk('local');
    $adapter = null;
    if ($writeBeforeFailure) {
        $adapter = new AdminCollectionWriteThenFailAdapter($disk->path(''));
        $failingDisk = new FilesystemAdapter(new Flysystem($adapter), $adapter, $disk->getConfig());
    } else {
        $blockedRoot = $this->testStorage . '/not-a-directory';
        (new Filesystem)->put($blockedRoot, 'synthetic file blocking disk-root creation');
        $failingDisk = Storage::build(['driver' => 'local', 'root' => $blockedRoot, 'lazy_root_creation' => true, 'throw' => true]);
    }
    Storage::set('local', $failingDisk);
    try {
        $this->from($show)->post($url, $payload + ['proof' => adminCollectionUpload('receipt.pdf', $bytes, 'application/pdf')])
            ->assertRedirect($show)->assertSessionHasErrors(['proof']);
    } finally {
        Storage::set('local', $disk);
    }
    if ($adapter !== null) {
        expect($adapter->wrote)->toBeTrue();
    }
    expect(adminCollectionState($this->sale, $this->shift))->toBe($before);

    $this->post($url, $payload + ['proof' => adminCollectionUpload('receipt.pdf', $bytes, 'application/pdf')])
        ->assertRedirect($show)->assertSessionHasNoErrors();
    $this->get($show)->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('order.exact.outstanding_balance', '0.00')->has('order.receipts', 1)->has('order.payments', 1));
    expect(Storage::disk('local')->allFiles())->toHaveCount(1);
    reviewShiftCount($this->shift, '140.00')->assertJsonPath('data.cash_sales_count', 1);
})->with(['disk unavailable' => [false], 'file written before error' => [true]]);

it('replays identical attached proof but rejects changed or omitted proof without replacing the original', function (): void {
    $bytes = adminCollectionPdf();
    $payload = adminQrCollection();
    $url = route('sales-orders.pay', $this->sale);
    $show = route('sales-orders.show', $this->sale);
    $this->post($url, $payload + ['proof' => adminCollectionUpload('receipt.pdf', $bytes, 'application/pdf')])
        ->assertRedirect($show)->assertSessionHasNoErrors();
    $before = adminCollectionState($this->sale, $this->shift);
    $this->post($url, $payload + ['proof' => adminCollectionUpload('receipt.pdf', $bytes, 'application/pdf')])
        ->assertRedirect($show)->assertSessionHasNoErrors();
    expect(adminCollectionState($this->sale, $this->shift))->toBe($before);

    $changed = adminCollectionUpload('receipt.pdf', adminCollectionPdf(note: 'changed!'), 'application/pdf');
    foreach ([['proof' => $changed], []] as $proof) {
        $this->from($show)->post($url, $payload + $proof)->assertRedirect($show)->assertSessionHasErrors(['payments']);
        expect(adminCollectionState($this->sale, $this->shift))->toBe($before);
    }
    $proofUrl = $this->get($show)->assertInertia()->inertiaProps('order.receipts.0.proof_url');
    expect($proofUrl)->toBeString();
    assertAdminCollectionDownload($this->get($proofUrl), 'receipt.pdf', $bytes);
});

it('retains original proof after an eligible documentary annulment and reassignment', function (): void {
    $bytes = adminCollectionPdf();
    $show = route('sales-orders.show', $this->sale);
    $this->post(route('sales-orders.pay', $this->sale), adminCollectionInput(['proof' => adminCollectionUpload('receipt.pdf', $bytes, 'application/pdf')]))
        ->assertRedirect($show)->assertSessionHasNoErrors();
    $this->travelTo(CarbonImmutable::parse('2026-06-16T04:40:00Z'));
    $review = reviewShiftCount($this->shift, '140.00');
    $this->patch(route('shifts.close', $this->shift), ['closing_balance' => '140.00', 'review_token' => $review->json('data.review_token')])
        ->assertRedirect(route('shifts'))->assertSessionHasNoErrors();
    $destination = SalesOrder::factory()->for($this->collector)->for($this->store)->create([
        'customer_id' => $this->sale->customer_id, 'status' => SalesOrderStatus::FULFILLED,
        'fulfilled_at' => '2026-06-15 20:00:00', 'sub_total' => '90.00', 'total' => '90.00',
    ]);
    $this->collector->givePermissionTo(Grant::SALES_CORRECT_RECEIPT);
    $paymentId = $this->get($show)->assertInertia()->inertiaProps('order.payments.0.id');
    ReceiptReassignment::query()->create([
        'receipt_id' => $paymentId, 'source_sales_order_id' => $this->sale->id,
        'target_sales_order_id' => $destination->id, 'actor_id' => $this->collector->id,
        'reason' => 'Applied to the wrong sale.',
    ]);

    $reader = User::factory()->create()->givePermissionTo(Grant::SALES_VIEW, Grant::SALES_VIEW_ALL);
    $reader->stores()->attach($this->store);
    $this->actingAs($reader)->get($show)->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('order.exact.outstanding_balance', '90.00')->has('order.receipts', 1));
    $proofUrl = $this->get($show)->assertInertia()->inertiaProps('order.receipts.0.proof_url');
    expect($proofUrl)->toBeString();
    assertAdminCollectionDownload($this->get($proofUrl), 'receipt.pdf', $bytes);
});
