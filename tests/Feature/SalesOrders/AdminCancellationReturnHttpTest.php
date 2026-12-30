<?php

declare(strict_types=1);

use App\Enums\PaymentMethod;
use App\Enums\PermissionsEnum as Grant;
use App\Enums\SalesOrderPaymentStatus;
use App\Models\Batch;
use App\Models\CashRegister;
use App\Models\CashRegisterShift;
use App\Models\Customer;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\SalesOrder;
use App\Models\SalesOrderPayment;
use App\Models\Setting;
use App\Models\Store;
use App\Models\User;
use Carbon\CarbonImmutable;
use Database\Seeders\SettingsSeeder;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Foundation\Application;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;
use function Pest\Laravel\patchJson;
use function Pest\Laravel\post;

function cancellationReturnUser(Store $store, Grant ...$permissions): User
{
    $actor = User::factory()->create()->givePermissionTo(...$permissions);
    $actor->stores()->attach($store);

    return $actor;
}

function cancellationReturnOpen(Store $store, User $actor): CashRegisterShift
{
    $register = CashRegister::factory()->for($store)->create();
    actingAs($actor);
    post(route('shifts.open'), ['cash_register_id' => $register->id, 'opening_balance' => '50.00'])
        ->assertRedirect(route('shifts'))->assertSessionHasNoErrors();

    return $register->currentShift()->sole();
}

function cancellationReturnClose(CashRegisterShift $shift, string $count, bool $qr = false): void
{
    $review = reviewShiftCount($shift, $count)->assertJsonPath('data.exact.expected_closing', $count);
    patchJson(route('shifts.close', $shift), [
        'closing_balance' => $count,
        'review_token' => $review->json('data.review_token'),
        ...($qr ? ['qr_review' => ['attested' => true, 'pending' => []]] : []),
    ], ['Prefer' => 'return=representation'])->assertOk()->assertJsonPath('data.status', 'closed');
}

function cancellationReturnCollect(SalesOrder $sale, string $amount, ?UploadedFile $proof = null): void
{
    post(route('sales-orders.pay', $sale), [
        'operation_id' => (string) Str::uuid(),
        'effective_business_date' => '2026-12-22',
        'amount' => $amount,
        ...($proof === null ? ['payment_method' => 'cash', 'tendered_amount' => $amount] : [
            'payment_method' => 'qr', 'qr_confirmed' => true, 'reference' => 'Synthetic QR confirmation', 'proof' => $proof,
        ]),
    ])->assertRedirect(route('sales-orders.edit', $sale))->assertSessionHasNoErrors();
}

/** @return array{operation_id: string, cash_amount: string, qr_amount: string, confirmed: true, cash_register_shift_id?: int} */
function cancellationReturnInput(string $cash = '40.00', string $qr = '60.00', ?int $shiftId = null): array
{
    $refund = [
        'operation_id' => (string) Str::uuid(), 'cash_amount' => $cash, 'qr_amount' => $qr, 'confirmed' => true,
    ];
    if ($shiftId !== null) {
        $refund['cash_register_shift_id'] = $shiftId;
    }

    return $refund;
}

/** @return array<string, mixed> */
function cancellationReturnState(User $reader, SalesOrder $sale, CashRegisterShift ...$shifts): array
{
    actingAs($reader);
    $state = ['order' => get(route('sales-orders.show', $sale))->assertOk()->assertInertia()->inertiaProps('order')];
    foreach ($shifts as $shift) {
        $page = get(route('shifts.show', $shift))->assertOk()->assertInertia();
        $state['shifts'][$shift->id] = [
            'shift' => $page->inertiaProps('shift'),
            'reconciliation' => $page->inertiaProps('reconciliation'),
        ];
    }

    return $state;
}

/**
 * @pest-property Store $store
 * @pest-property User $collector
 * @pest-property User $operator
 * @pest-property User $reader
 * @pest-property SalesOrder $sale
 * @pest-property Batch $batch
 * @pest-property string $testStorage
 */
beforeEach(function (): void {
    $this->withoutVite();
    $this->seed(SettingsSeeder::class);
    Setting::set('decimal_precision', '2');
    Setting::set('timezone', 'America/La_Paz');
    $this->travelTo(CarbonImmutable::parse('2026-12-22T13:05:00Z'));

    $this->testStorage = sys_get_temp_dir() . '/admin-cancellation-return-' . Str::uuid();
    $app = app(Application::class);
    $storage = $app->storagePath();
    $app->useStoragePath($this->testStorage);
    try {
        Storage::fake('local', ['throw' => true]);
    } finally {
        $app->useStoragePath($storage);
    }

    $this->store = Store::factory()->create(['status' => 'active']);
    $this->collector = cancellationReturnUser($this->store, Grant::SALES_VIEW, Grant::SALES_CREATE, Grant::SALES_MANAGE,
        Grant::SHIFTS_VIEW, Grant::SHIFTS_OPEN, Grant::SHIFTS_CLOSE);
    $this->operator = cancellationReturnUser($this->store, Grant::SALES_VIEW, Grant::SALES_VIEW_ALL, Grant::SALES_MANAGE,
        Grant::SHIFTS_VIEW, Grant::SHIFTS_OPEN, Grant::SHIFTS_CLOSE);
    $this->reader = cancellationReturnUser($this->store, Grant::SALES_VIEW, Grant::SALES_VIEW_ALL,
        Grant::SHIFTS_VIEW, Grant::SHIFTS_VIEW_ALL, Grant::BATCHES_VIEW);

    $variant = ProductVariant::factory()->for(Product::factory()->state(['status' => 'active']))->create();
    $this->batch = Batch::factory()->for($variant)->for($this->store)->create([
        'expiry_date' => now()->addMonth(), 'status' => 'active',
        'initial_quantity' => 10, 'remaining_quantity' => 10, 'sold_quantity' => 0,
    ]);
    $this->actingAs($this->collector)->post(route('sales-orders.store'), [
        'store_id' => $this->store->id,
        'items' => [['product_variant_id' => $variant->id, 'quantity' => 1, 'unit_price' => '200.00']],
    ])->assertRedirect()->assertSessionHasNoErrors();
    $this->sale = SalesOrder::query()->sole();
    $this->sale->update(['customer_id' => Customer::factory()->create(['status' => 'active'])->id]);
    $edit = route('sales-orders.edit', $this->sale);
    $this->patch(route('sales-orders.validate', $this->sale))->assertRedirect($edit)->assertSessionHasNoErrors();
});

afterEach(function (): void {
    (new Filesystem)->deleteDirectory($this->testStorage);
});

it('returns a closed mixed advance from the responsible drawer once without rewriting history', function (): void {
    $original = cancellationReturnOpen($this->store, $this->collector);
    $this->travel(5)->minutes();
    $proof = UploadedFile::fake()->image('synthetic-qr.png', 2, 2);
    cancellationReturnCollect($this->sale, '70.00');
    cancellationReturnCollect($this->sale, '30.00', $proof);
    cancellationReturnClose($original, '120.00', qr: true);

    $this->travel(1)->day();
    $current = cancellationReturnOpen($this->store, $this->operator);
    reviewShiftCount($current, '50.00')->assertJsonPath('data.exact.expected_closing', '50.00');
    $before = cancellationReturnState($this->reader, $this->sale, $original, $current);
    $order = $before['order'];
    $frozen = $before['shifts'][$original->id];
    expect($order['status'])->toBe('validated')
        ->and($order['exact']['outstanding_balance'])->toBe('100.00')
        ->and($order['payments'])->toHaveCount(2)
        ->and(array_column($order['receipts'], 'payment_method'))->toBe(['cash', 'qr'])
        ->and(array_column($order['receipts'], 'received_amount'))->toBe(['70.00', '30.00'])
        ->and(array_column($order['receipts'], 'cash_register_shift_id'))->toBe([$original->id, $original->id])
        ->and($frozen['reconciliation']['has_frozen_breakdown'])->toBeTrue()
        ->and($frozen['reconciliation']['exact']['expected_closing'])->toBe('120.00');
    $proofUrl = route('sales-orders.receipts.proof', [$this->sale, $order['receipts'][1]['id']]);
    expect($order['receipts'][1]['proof_url'])->toBe($proofUrl)
        ->and(get($proofUrl)->assertOk()->streamedContent())->toBe($proof->get());
    $batchUrl = route('batches.show', $this->batch);
    $stock = get($batchUrl)->assertOk()->assertInertia()->inertiaProps('batch');

    $this->travel(5)->minutes();
    $recordedAt = now()->toISOString();
    $show = route('sales-orders.show', $this->sale);
    $cancel = route('sales-orders.cancel', $this->sale);
    $input = [
        'reason' => 'Customer received the full advance back.',
        'refund' => cancellationReturnInput(shiftId: $before['shifts'][$current->id]['shift']['id']),
    ];
    $this->actingAs($this->operator)->from(route('sales-orders.edit', $this->sale))->patch($cancel, $input)
        ->assertRedirect($show)->assertSessionHasNoErrors();
    reviewShiftCount($current, '10.00')->assertJsonPath('data.exact.expected_closing', '10.00')
        ->assertJsonPath('data.exact.cash_sales', '0.00');

    $after = cancellationReturnState($this->reader, $this->sale, $original, $current);
    expect($after['order'])->toMatchArray([
        'status' => 'cancelled', 'payment_status' => 'voided', 'fulfilled_at' => null, 'completed_at' => null,
        'cancellation_reason' => $input['reason'], 'cancelled_at' => $recordedAt,
    ])->and($after['order']['exact']['outstanding_balance'])->toBe('0.00')
        ->and($after['order']['receipts'])->toBe($order['receipts'])
        ->and($after['order']['payments'])->toBe($order['payments'])
        ->and($after['order']['cancellation_return']['cash_amount'])->toBe('40.00')
        ->and($after['order']['cancellation_return']['qr_amount'])->toBe('60.00')
        ->and($after['order']['cancellation_return'])->toMatchArray([
            'cash_register_shift_id' => $current->id,
            'user_id' => $this->operator->id, 'reason' => $input['reason'], 'recorded_at' => $recordedAt,
        ])->and($after['shifts'][$original->id])->toBe($frozen)
        ->and(get($proofUrl)->assertOk()->streamedContent())->toBe($proof->get())
        ->and(get($batchUrl)->assertOk()->assertInertia()->inertiaProps('batch'))->toBe($stock);
    $this->actingAs($this->collector)->getJson(route('api.v1.sales-orders.customer-debt', [
        'channel' => 'administration', 'customer_id' => $this->sale->customer_id, 'store_id' => $this->store->id,
    ]))->assertOk()->assertJsonPath('data.outstanding_balance', '0.00');

    $this->travel(5)->minutes();
    $this->actingAs($this->operator);
    cancellationReturnClose($current, '10.00');
    $closed = cancellationReturnState($this->reader, $this->sale, $original, $current);
    expect($closed['shifts'][$current->id]['reconciliation']['exact']['expected_closing'])->toBe('10.00');
    $this->travel(5)->minutes();
    $this->actingAs($this->operator)->from($show)->patch($cancel, $input)->assertRedirect($show)->assertSessionHasNoErrors();
    expect(cancellationReturnState($this->reader, $this->sale, $original, $current))->toBe($closed);

    foreach ([['cash_amount' => '41.00', 'qr_amount' => '59.00'], ['operation_id' => (string) Str::uuid()]] as $change) {
        $this->actingAs($this->operator)->from($show)->patch($cancel, [
            ...$input, 'refund' => array_replace($input['refund'], $change),
        ])->assertRedirect($show)->assertSessionHasErrors('refund');
        expect(cancellationReturnState($this->reader, $this->sale, $original, $current))->toBe($closed);
    }
    $this->patchJson($cancel, $input)->assertForbidden();
    expect(cancellationReturnState($this->reader, $this->sale, $original, $current))->toBe($closed);
});

it('records a QR-only return without the operator holding an open shift', function (bool $includeNullTurn): void {
    $drawer = cancellationReturnOpen($this->store, $this->collector);
    cancellationReturnCollect($this->sale, '100.00');
    $before = cancellationReturnState($this->reader, $this->sale, $drawer);
    $show = route('sales-orders.show', $this->sale);
    $input = [
        'reason' => 'Full advance returned by QR.',
        'refund' => cancellationReturnInput('0.00', '100.00') + ($includeNullTurn ? ['cash_register_shift_id' => null] : []),
    ];
    $this->actingAs($this->operator)->from(route('sales-orders.edit', $this->sale))->patch(route('sales-orders.cancel', $this->sale), $input)
        ->assertRedirect($show)->assertSessionHasNoErrors();

    $after = cancellationReturnState($this->reader, $this->sale, $drawer);
    expect($after['order'])->toMatchArray([
        'status' => 'cancelled', 'payment_status' => 'voided', 'fulfilled_at' => null,
    ])->and($after['order']['receipts'])->toBe($before['order']['receipts'])
        ->and($after['order']['payments'])->toBe($before['order']['payments'])
        ->and($after['order']['cancellation_return']['cash_amount'])->toBe('0.00')
        ->and($after['order']['cancellation_return']['qr_amount'])->toBe('100.00')
        ->and($after['order']['cancellation_return'])->toMatchArray([
            'cash_register_shift_id' => null, 'user_id' => $this->operator->id,
            'reason' => $input['reason'], 'recorded_at' => now()->toISOString(),
        ])->and($after['order']['exact']['outstanding_balance'])->toBe('0.00')
        ->and($after['shifts'])->toBe($before['shifts']);
})->with(['omitted turn' => [false], 'explicitly null turn' => [true]]);

it('rejects incomplete or inexact returns without changing the sale, receipts or drawer', function (string $case, string $error): void {
    $drawer = cancellationReturnOpen($this->store, $this->collector);
    cancellationReturnCollect($this->sale, '100.00');
    $before = cancellationReturnState($this->reader, $this->sale, $drawer);
    $refund = cancellationReturnInput(shiftId: $drawer->id);
    $input = match ($case) {
        'missing return' => [],
        'missing confirmation' => ['refund' => array_diff_key($refund, ['confirmed' => true])],
        'declined confirmation' => ['refund' => array_replace($refund, ['confirmed' => false])],
        'partial return' => ['refund' => array_replace($refund, ['qr_amount' => '59.99'])],
        'excess return' => ['refund' => array_replace($refund, ['qr_amount' => '60.01'])],
        'missing reason' => ['refund' => $refund, 'reason' => ''],
        default => throw new LogicException('Unknown return fixture: ' . $case),
    };
    $edit = route('sales-orders.edit', $this->sale);
    $this->actingAs($this->collector)->from($edit)->patch(route('sales-orders.cancel', $this->sale), $input + ['reason' => 'Requested return.'])
        ->assertRedirect($edit)->assertSessionHasErrors($error);
    expect(cancellationReturnState($this->reader, $this->sale, $drawer))->toBe($before);
})->with([
    'missing return' => ['missing return', 'refund'],
    'missing confirmation' => ['missing confirmation', 'refund.confirmed'],
    'declined confirmation' => ['declined confirmation', 'refund.confirmed'],
    'partial return' => ['partial return', 'refund'],
    'excess return' => ['excess return', 'refund'],
    'missing reason' => ['missing reason', 'reason'],
]);

it('rejects cash against an absent or ineligible selected turn without falling back to an open drawer', function (string $case): void {
    $otherDrawer = cancellationReturnOpen($this->store, $this->collector);
    cancellationReturnCollect($this->sale, '100.00');
    $operatorDrawer = cancellationReturnOpen($this->store, $this->operator);
    $drawers = [$otherDrawer, $operatorDrawer];
    if (in_array($case, ['closed', 'replaced'], true)) {
        $this->travel(5)->minutes();
        cancellationReturnClose($operatorDrawer, '50.00');
    }
    if ($case === 'replaced') {
        $drawers[] = cancellationReturnOpen($this->store, $this->operator);
    }
    $before = cancellationReturnState($this->reader, $this->sale, ...$drawers);
    $operatorShiftId = $before['shifts'][$operatorDrawer->id]['shift']['id'];
    $otherShiftId = $before['shifts'][$otherDrawer->id]['shift']['id'];
    if (! is_int($operatorShiftId) || ! is_int($otherShiftId)) {
        throw new LogicException('Expected integer fixture shift IDs from the shift detail response.');
    }
    $selectedId = match ($case) {
        'missing' => null,
        'closed', 'replaced' => $operatorShiftId,
        'other actor' => $otherShiftId,
        'unknown' => max($operatorShiftId, $otherShiftId) + 1,
        default => throw new LogicException('Unknown selected turn fixture: ' . $case),
    };
    $edit = route('sales-orders.edit', $this->sale);
    $response = $this->actingAs($this->operator)->from($edit)->patch(route('sales-orders.cancel', $this->sale), [
        'reason' => 'Requested cash and QR return.', 'refund' => cancellationReturnInput(shiftId: $selectedId),
    ])->assertRedirect($edit);
    if (in_array($case, ['missing', 'unknown'], true)) {
        $errors = session('errors')?->getBag('default');
        expect(($errors?->has('refund.cash_register_shift_id') ?? false) || ($errors?->has('refund') ?? false))->toBeTrue();
    } else {
        $response->assertSessionHasErrors('refund');
    }
    expect(cancellationReturnState($this->reader, $this->sale, ...$drawers))->toBe($before);
})->with(['missing', 'closed', 'replaced', 'other actor', 'unknown']);

it('does not allow a read-only actor or cancellation after handover', function (): void {
    $drawer = cancellationReturnOpen($this->store, $this->collector);
    cancellationReturnCollect($this->sale, '100.00');
    $before = cancellationReturnState($this->reader, $this->sale, $drawer);
    $cancel = route('sales-orders.cancel', $this->sale);
    $input = ['reason' => 'Requested return.', 'refund' => cancellationReturnInput(shiftId: $drawer->id)];
    $this->patchJson($cancel, $input)->assertForbidden();
    expect(cancellationReturnState($this->reader, $this->sale, $drawer))->toBe($before);

    $show = route('sales-orders.show', $this->sale);
    $token = $this->actingAs($this->collector)->getJson(route('api.v1.sales-orders.handover-preview', $this->sale))
        ->assertOk()->json('data.token');
    $this->patch(route('sales-orders.fulfill', $this->sale), ['handover_token' => $token])->assertRedirect($show)->assertSessionHasNoErrors();
    $delivered = cancellationReturnState($this->reader, $this->sale, $drawer);
    expect($delivered['order']['status'])->toBe('fulfilled');
    $this->actingAs($this->collector)->from($show)->patch($cancel, $input)->assertRedirect($show)->assertSessionHasErrors('refund');
    expect(cancellationReturnState($this->reader, $this->sale, $drawer))->toBe($delivered);
});

it('rejects a previously complete amount when another collection has since posted', function (): void {
    $drawer = cancellationReturnOpen($this->store, $this->collector);
    cancellationReturnCollect($this->sale, '100.00');
    $input = ['reason' => 'Amount from an older sale view.', 'refund' => cancellationReturnInput(shiftId: $drawer->id)];
    $this->travel(5)->minutes();
    cancellationReturnCollect($this->sale, '20.00');
    $before = cancellationReturnState($this->reader, $this->sale, $drawer);
    expect(array_column($before['order']['receipts'], 'received_amount'))->toBe(['100.00', '20.00']);

    $edit = route('sales-orders.edit', $this->sale);
    $this->actingAs($this->collector)->from($edit)->patch(route('sales-orders.cancel', $this->sale), $input)
        ->assertRedirect($edit)->assertSessionHasErrors('refund');
    expect(cancellationReturnState($this->reader, $this->sale, $drawer))->toBe($before);
});

it('does not infer a return basis for a legacy payment with no receipt or receiving shift', function (): void {
    SalesOrderPayment::factory()->for($this->sale)->for($this->collector)->create([
        'payment_method' => PaymentMethod::CASH, 'amount' => '100.00', 'cash_register_shift_id' => null,
    ]);
    $this->sale->update(['payment_status' => SalesOrderPaymentStatus::PARTIALLY_PAID]);
    $drawer = cancellationReturnOpen($this->store, $this->operator);
    $before = cancellationReturnState($this->reader, $this->sale, $drawer);
    expect($before['order']['exact']['applied_amount'])->toBe('100.00')->and($before['order']['receipts'])->toBe([]);

    $edit = route('sales-orders.edit', $this->sale);
    $this->actingAs($this->operator)->from($edit)->patch(route('sales-orders.cancel', $this->sale), [
        'reason' => 'Historical amount lacks receipt evidence.', 'refund' => cancellationReturnInput('0.00', '100.00'),
    ])->assertRedirect($edit)->assertSessionHasErrors('refund');
    expect(cancellationReturnState($this->reader, $this->sale, $drawer))->toBe($before);
});

it('still cancels an unpaid Admin sale with a reason alone and without a drawer', function (): void {
    $reason = 'Synthetic unpaid cancellation.';
    $show = route('sales-orders.show', $this->sale);
    $this->actingAs($this->operator)->patch(route('sales-orders.cancel', $this->sale), ['reason' => $reason])
        ->assertRedirect($show)->assertSessionHasNoErrors();
    $order = cancellationReturnState($this->reader, $this->sale)['order'];
    expect($order)->toMatchArray([
        'status' => 'cancelled', 'payment_status' => 'voided', 'cancellation_reason' => $reason,
        'cancelled_at' => now()->toISOString(), 'fulfilled_at' => null,
    ])->and($order['payments'])->toBe([])
        ->and($order['receipts'])->toBe([])
        ->and($order['cancellation_return'] ?? null)->toBeNull();
});
