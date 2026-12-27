<?php

declare(strict_types=1);

use App\Enums\CashRegisterShiftStatus;
use App\Enums\PermissionsEnum as Grant;
use App\Enums\SalesOrderPaymentStatus;
use App\Enums\SalesOrderStatus;
use App\Models\Batch;
use App\Models\CashRegister;
use App\Models\CashRegisterShift;
use App\Models\Customer;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\SalesOrder;
use App\Models\SalesReceipt;
use App\Models\Store;
use App\Models\User;
use Database\Seeders\SettingsSeeder;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Foundation\Application;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Support\ViewErrorBag;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\MediaLibrary\MediaCollections\Events\MediaHasBeenAddedEvent;

/** @return array<string, mixed> */
function t4CheckoutState(SalesOrder $sale, Batch $batch, CashRegisterShift $shift): array
{
    return [
        'sale' => $sale->refresh()->getRawOriginal(),
        'receipts' => $sale->receipts()->orderBy('id')->get()->toArray(),
        'applications' => $sale->payments()->orderBy('id')->get()->toArray(),
        'credit' => $sale->receivableEntries()->orderBy('id')->get()->toArray(),
        'delivery' => $sale->items()->sole()->stockAllocations()->orderBy('id')->get()->toArray(),
        'stock' => $batch->refresh()->getRawOriginal(),
        'shift' => $shift->refresh()->getRawOriginal(),
        'private_files' => Storage::disk('local')->allFiles(),
        'public_files' => Storage::disk('public')->allFiles(),
    ];
}

/** @pest-property User $cashier
 * @pest-property CashRegisterShift $shift
 * @pest-property SalesOrder $sale
 * @pest-property Batch $batch
 * @pest-property string $handoverToken
 * @pest-property string $testStorage
 */
beforeEach(function (): void {
    $this->withoutVite();
    $this->seed(SettingsSeeder::class);
    $this->testStorage = sys_get_temp_dir() . '/pos-t4-checkout-' . Str::uuid();
    $app = app(Application::class);
    $originalStorage = $app->storagePath();
    $app->useStoragePath($this->testStorage);
    try {
        Storage::fake('local', ['throw' => true]);
        Storage::fake('public', ['throw' => true]);
    } finally {
        $app->useStoragePath($originalStorage);
    }

    $store = Store::factory()->create(['status' => 'active']);
    $this->cashier = User::factory()->create()->givePermissionTo(Grant::POS_ACCESS);
    $this->cashier->stores()->attach($store);
    $this->shift = CashRegisterShift::factory()->for(CashRegister::factory()->for($store), 'register')
        ->for($this->cashier, 'cashier')->create(['status' => CashRegisterShiftStatus::OPEN, 'opening_balance' => '50.00']);
    $variant = ProductVariant::factory()->for(Product::factory()->state(['status' => 'active']))->create(['status' => 'active']);
    $this->batch = Batch::factory()->for($store)->for($variant, 'productVariant')->create([
        'expiry_date' => now()->addMonth(), 'status' => 'active',
        'initial_quantity' => 10, 'remaining_quantity' => 10, 'sold_quantity' => 0,
    ]);
    $this->actingAs($this->cashier)->post(route('pos.sales.store'), [
        'intent' => 'payment', 'customer_id' => Customer::factory()->create()->id,
        'is_walk_in' => false, 'discount_type' => 'flat', 'discount_value' => '0',
        'items' => [['product_variant_id' => $variant->id, 'quantity' => 1, 'unit_price' => '90.00']],
    ])->assertRedirect()->assertSessionHasNoErrors();
    $this->sale = SalesOrder::query()->sole();
    expect($this->sale->total)->toBe('90.00');
    $this->handoverToken = $this->postJson(route('api.v1.pos.sales.handover-preview', $this->sale))->assertOk()->json('data.token');
});

afterEach(function (): void {
    (new Filesystem)->deleteDirectory($this->testStorage);
});

it('settles one POS delivery with independent cash and actual QR receipts, proofs and applications', function (): void {
    $cashProof = UploadedFile::fake()->image('cash-evidence.png', 2, 2);
    $qrProof = UploadedFile::fake()->image('qr-evidence.png', 3, 2);
    $sale = $this->sale;
    $this->post(route('pos.sales.complete', $sale), [
        'handover_token' => $this->handoverToken, 'payment_mode' => 'split',
        'cash_amount' => '30.00', 'cash_received' => '40.00', 'qr_amount' => '60.00', 'qr_confirmed' => true,
        'cash_reference' => 'CASH-30', 'qr_reference' => 'QR-60', 'cash_proof' => $cashProof, 'qr_proof' => $qrProof,
    ])->assertRedirect(route('pos.sales.completed'))->assertSessionHasNoErrors();

    $payments = $sale->payments()->orderBy('payment_method')->get();
    $receipts = $sale->receipts()->with('media')->orderBy('payment_method')->get();
    $allocation = $sale->items()->sole()->stockAllocations()->sole();
    expect($sale->refresh()->status)->toBe(SalesOrderStatus::COMPLETED)
        ->and($sale->payment_status)->toBe(SalesOrderPaymentStatus::PAID)
        ->and($sale->exactOutstandingBalance()->toString())->toBe('0.00')
        ->and($sale->fulfilled_at)->not->toBeNull()
        ->and($sale->fulfilled_by)->toBe($this->cashier->id)
        ->and($sale->cash_register_shift_id)->toBe($this->shift->id)
        ->and($allocation->batch_id)->toBe($this->batch->id)
        ->and($allocation->quantity)->toBe(1)
        ->and($this->batch->refresh()->remaining_quantity)->toBe(9)
        ->and($this->batch->sold_quantity)->toBe(1)
        ->and($payments->pluck('amount')->all())->toBe(['30.00', '60.00'])
        ->and($payments->pluck('received_amount')->all())->toBe(['30.00', '60.00'])
        ->and($payments->pluck('tendered_amount')->all())->toBe(['40.00', null])
        ->and($payments->pluck('change_amount')->all())->toBe(['10.00', '0.00']);

    expect($receipts->map(fn ($receipt) => $receipt->payment_method->value)->all())->toBe(['cash', 'qr'])
        ->and($receipts->pluck('sales_order_payment_id')->all())->toBe($payments->modelKeys())
        ->and($receipts->pluck('received_amount')->all())->toBe(['30.00', '60.00'])
        ->and($receipts->pluck('reference')->all())->toBe(['CASH-30', 'QR-60'])
        ->and($receipts->last()?->confirmed_at)->not->toBeNull();

    foreach ([$receipts, $payments] as $components) {
        expect($components->pluck('sales_order_id')->all())->toBe([$sale->id, $sale->id])
            ->and($components->pluck('user_id')->all())->toBe([$this->cashier->id, $this->cashier->id])
            ->and($components->pluck('cash_register_shift_id')->all())->toBe([$this->shift->id, $this->shift->id])
            ->and($components->pluck('receiving_store_id')->all())->toBe([$sale->store_id, $sale->store_id]);
    }

    foreach (['cash' => $cashProof, 'qr' => $qrProof] as $method => $upload) {
        $receipt = $receipts->sole(fn ($receipt) => $receipt->payment_method->value === $method);
        $proof = $receipt->proof();
        expect($proof)->not->toBeNull()
            ->and($proof?->name)->toBe($upload->getClientOriginalName())
            ->and(Storage::disk('local')->get((string) $proof?->getPathRelativeToRoot()))->toBe($upload->get());
    }
    expect(Storage::disk('local')->allFiles())->toHaveCount(2)
        ->and(Storage::disk('public')->allFiles())->toBeEmpty();
});

it('records the true QR excess without applying it or making cash change', function (): void {
    $sale = $this->sale;
    $this->post(route('pos.sales.complete', $sale), [
        'handover_token' => $this->handoverToken, 'payment_mode' => 'qr', 'qr_amount' => '100.00', 'qr_confirmed' => true,
    ])->assertRedirect(route('pos.sales.completed'))->assertSessionHasNoErrors();

    $payment = $sale->payments()->sole();
    expect([$payment->received_amount, $payment->amount, $payment->excess_amount, $payment->change_amount])
        ->toBe(['100.00', '90.00', '10.00', '0.00']);
    $receipt = $sale->receipts()->sole();
    expect([$receipt->received_amount, $receipt->payment()->sole()->amount, $receipt->excess_amount, $receipt->change_amount])
        ->toBe(['100.00', '90.00', '10.00', null])
        ->and($receipt->sales_order_payment_id)->toBe($payment->id)
        ->and($sale->refresh()->status)->toBe(SalesOrderStatus::COMPLETED)
        ->and($sale->payment_status)->toBe(SalesOrderPaymentStatus::PAID)
        ->and($sale->exactOutstandingBalance()->toString())->toBe('0.00');
});

it('rejects an unfunded or unproven POS checkout without posting, delivering or creating credit', function (array $payment, string $error, ?string $badProof = null): void {
    $sale = $this->sale;
    if ($badProof !== null) {
        $content = UploadedFile::fake()->createWithContent('receipt.png', 'Not an image.');
        $payment[$badProof] = new UploadedFile($content->getPathname(), 'receipt.png', 'image/png', UPLOAD_ERR_OK, true);
        $otherProof = $badProof === 'cash_proof' ? 'qr_proof' : 'cash_proof';
        $payment[$otherProof] = UploadedFile::fake()->image('valid-proof.png', 2, 2);
    }
    $before = t4CheckoutState($sale, $this->batch, $this->shift);
    $paymentPage = route('pos.sales.payment', $sale);
    $response = $this->from($paymentPage)->post(route('pos.sales.complete', $sale), ['handover_token' => $this->handoverToken] + $payment);
    $errors = session('errors');
    $after = t4CheckoutState($sale, $this->batch, $this->shift);

    expect([
        'status' => $response->getStatusCode(),
        'redirect' => $response->headers->get('Location'),
        'expected_error' => $errors instanceof ViewErrorBag && $errors->getBag('default')->has($error),
        'changed_effects' => array_keys(array_filter($after, fn ($value, string $key) => $value !== $before[$key], ARRAY_FILTER_USE_BOTH)),
    ])->toBe(['status' => 302, 'redirect' => $paymentPage, 'expected_error' => true, 'changed_effects' => []]);
})->with([
    'underfunded split' => [['payment_mode' => 'split', 'cash_amount' => '30.00', 'qr_amount' => '59.99', 'qr_confirmed' => true], 'payment'],
    'QR amount missing' => [['payment_mode' => 'qr', 'qr_confirmed' => true], 'qr_amount'],
    'QR not confirmed' => [['payment_mode' => 'qr', 'qr_amount' => '90.00', 'qr_confirmed' => false], 'qr_confirmed'],
    'invalid cash proof' => [['payment_mode' => 'split', 'cash_amount' => '30.00', 'qr_amount' => '60.00', 'qr_confirmed' => true], 'cash_proof', 'cash_proof'],
    'invalid QR proof' => [['payment_mode' => 'split', 'cash_amount' => '30.00', 'qr_amount' => '60.00', 'qr_confirmed' => true], 'qr_proof', 'qr_proof'],
]);

it('rolls back an entire mixed checkout when the second supplied proof cannot be retained', function (): void {
    $sale = $this->sale;
    $cashProof = UploadedFile::fake()->image('first-proof.png', 2, 2);
    $qrProof = UploadedFile::fake()->image('second-proof.png', 3, 2);
    $written = [];
    Event::listen(MediaHasBeenAddedEvent::class, function (MediaHasBeenAddedEvent $event) use (&$written, $qrProof): void {
        $media = $event->media;
        if ($media->collection_name !== SalesReceipt::PROOF_COLLECTION) {
            return;
        }
        $written[] = Storage::disk($media->disk)->get($media->getPathRelativeToRoot());
        if ($media->name === $qrProof->getClientOriginalName()) {
            throw new RuntimeException('Synthetic second proof failure after bytes were written.');
        }
    });
    $before = t4CheckoutState($sale, $this->batch, $this->shift);
    $paymentPage = route('pos.sales.payment', $sale);
    $response = $this->from($paymentPage)->post(route('pos.sales.complete', $sale), [
        'handover_token' => $this->handoverToken, 'payment_mode' => 'split',
        'cash_amount' => '30.00', 'qr_amount' => '60.00', 'qr_confirmed' => true,
        'cash_proof' => $cashProof, 'qr_proof' => $qrProof,
    ]);

    $response->assertRedirect($paymentPage)->assertSessionHasErrors('qr_proof');
    expect($written)->toBe([$cashProof->get(), $qrProof->get()])
        ->and(t4CheckoutState($sale, $this->batch, $this->shift))->toBe($before);
});

it('recovers a lost POS completion response by scoped read only after its preview is consumed and shift is closed', function (): void {
    $sale = $this->sale;
    $upload = UploadedFile::fake()->image('recovered-qr.png', 2, 3);
    $previewKey = "sales-order-handover-preview:{$this->handoverToken}";
    expect(Cache::has($previewKey))->toBeTrue();

    // The cashier never receives this response; no second checkout POST is sent.
    $this->post(route('pos.sales.complete', $sale), [
        'handover_token' => $this->handoverToken, 'payment_mode' => 'qr',
        'qr_amount' => '90.00', 'qr_confirmed' => true, 'qr_proof' => $upload,
    ]);
    expect(Cache::has($previewKey))->toBeFalse();
    $this->shift->update(['status' => CashRegisterShiftStatus::CLOSED, 'closed_at' => now()]);
    expect($this->cashier->can(Grant::SALES_VIEW->value))->toBeFalse();

    $before = t4CheckoutState($sale, $this->batch, $this->shift);
    $detailUrl = route('pos.sales.show', $sale);
    $receipt = $sale->receipts()->first();
    // Reach the literal HTTP route on the pre-T4 baseline, where this checkout produces only an application.
    $receiptId = $receipt?->id ?? $sale->payments()->sole()->id;
    $proofUrl = "{$detailUrl}/receipts/{$receiptId}/proof";
    $detail = $this->get($detailUrl);
    $proof = $this->get($proofUrl);

    $unrelated = User::factory()->create()->givePermissionTo(Grant::POS_ACCESS);
    $unrelated->stores()->attach($sale->store_id);
    $this->actingAs($unrelated)->getJson($detailUrl)->assertNotFound()->assertJsonMissingPath('props.order');
    $this->getJson($proofUrl)->assertNotFound();
    expect(t4CheckoutState($sale, $this->batch, $this->shift))->toBe($before);

    $detail->assertOk();
    $proof->assertOk()->assertDownload('recovered-qr.png');
    expect($proof->streamedContent())->toBe($upload->get())
        ->and(route('pos.sales.receipts.proof', [$sale, $receiptId]))->toBe($proofUrl);
    $detail->assertInertia(fn (Assert $page) => $page
        ->component('Pos/Sales/Show/Index')
        ->where('order.id', $sale->id)
        ->where('order.status', SalesOrderStatus::COMPLETED->value)
        ->where('order.payment_status', SalesOrderPaymentStatus::PAID->value)
        ->where('order.exact.outstanding_balance', '0.00')
        ->has('order.receipts', 1)
        ->where('order.receipts.0.id', $receiptId)
        ->where('order.receipts.0.received_amount', '90.00')
        ->where('order.receipts.0.applied_amount', '90.00')
        ->where('order.receipts.0.proof_url', $proofUrl));
});
