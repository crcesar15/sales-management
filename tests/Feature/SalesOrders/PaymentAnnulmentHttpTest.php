<?php

declare(strict_types=1);

use App\Enums\PermissionsEnum as Grant;
use App\Enums\SalesOrderOrigin;
use App\Enums\SalesOrderStatus;
use App\Models\Batch;
use App\Models\CashRegister;
use App\Models\CashRegisterMovement;
use App\Models\CashRegisterShift;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\SalesOrder;
use App\Models\SalesOrderItem;
use App\Models\SalesOrderPayment;
use App\Models\Setting;
use App\Models\Store;
use App\Models\User;
use Carbon\CarbonImmutable;
use Database\Seeders\SettingsSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Spatie\Activitylog\Models\Activity;

use function Pest\Laravel\get;
use function Pest\Laravel\patchJson;
use function Pest\Laravel\post;

function annulmentPaymentUrl(SalesOrder $sale, SalesOrderPayment $payment): string
{
    // No named route on the RED base: exercise the actual HTTP response.
    return "/sales-orders/{$sale->id}/payments/{$payment->id}/annulment";
}

/** @return array{operation_id: string, mode: string, expected_version: int, reason: string} */
function annulmentRequest(string $mode = 'open'): array
{
    return [
        'operation_id' => (string) Str::uuid(), 'mode' => $mode, 'expected_version' => 0,
        'reason' => 'The recorded transfer never took place.',
    ];
}

function annulmentActor(Store $store): User
{
    $actor = User::factory()->create()->givePermissionTo(
        Grant::SALES_MANAGE, Grant::SALES_CORRECT_RECEIPT, Grant::SALES_VIEW, Grant::SALES_VIEW_ALL,
        Grant::SHIFTS_VIEW, Grant::SHIFTS_VIEW_ALL,
    );
    $actor->stores()->attach($store);

    return $actor;
}

/** @return TestResponse<\Illuminate\Http\Response> */
function annulmentSalePage(SalesOrder $sale): TestResponse
{
    return get(route('sales-orders.show', $sale))->assertOk()->assertInertia();
}

/** @return TestResponse<\Illuminate\Http\Response> */
function annulmentShiftPage(CashRegisterShift $shift): TestResponse
{
    return get(route('shifts.show', $shift))->assertOk()->assertInertia();
}

/** @param array<string, mixed> $fields */
function annulmentCollect(SalesOrder $sale, array $fields): void
{
    post(route('sales-orders.pay', $sale), $fields + [
        'operation_id' => (string) Str::uuid(), 'effective_business_date' => '2026-12-22',
        'payment_method' => 'cash', 'amount' => '10.13', 'tendered_amount' => '20.00',
    ])->assertRedirect(route('sales-orders.show', $sale))->assertSessionHasNoErrors();
}

function annulmentClose(CashRegisterShift $shift, string $count, bool $qr = false): void
{
    $review = reviewShiftCount($shift, $count);
    patchJson(route('shifts.close', $shift), [
        'closing_balance' => $count, 'review_token' => $review->json('data.review_token'),
        ...($qr ? ['qr_review' => ['attested' => true, 'pending' => []]] : []),
    ], ['Prefer' => 'return=representation'])->assertOk()->assertJsonPath('data.status', 'closed');
}

/** @return array<string, mixed> */
function annulmentExcludedEffects(CashRegisterShift $shift): array
{
    // These storage effects are not fully exposed in Admin; the shift figures below are the persisted close, not a live projection.
    $effects = ['shift' => ($shift->fresh() ?? throw new LogicException('Expected the seeded shift.'))->getRawOriginal()];
    foreach (['cash_register_movements', 'batches', 'sales_order_items', 'sales_order_stock_allocations', 'stock_adjustments'] as $table) {
        $effects[$table] = DB::table($table)->orderBy('id')->get()->map(fn (object $row) => (array) $row)->all();
    }

    return $effects;
}

/** @return array<string, mixed> */
function annulmentStoredState(SalesOrder $sale, CashRegisterShift $shift): array
{
    return annulmentExcludedEffects($shift) + [
        'sale' => ($sale->fresh() ?? throw new LogicException('Expected the seeded sale.'))->getRawOriginal(),
        'payments' => $sale->payments()->orderBy('id')->get()->toArray(),
        'receipts' => $sale->receipts()->orderBy('id')->get()->toArray(),
        'ledger' => $sale->customer()->firstOrFail()->receivableEntries()->orderBy('id')->get()->toArray(),
        'audit_count' => Activity::query()->count(),
        'proof_files' => Storage::disk('local')->allFiles(),
    ];
}

/**
 * @pest-property Store $store
 * @pest-property User $collector
 * @pest-property CashRegisterShift $shift
 * @pest-property SalesOrder $sale
 * @pest-property User $corrector
 */
beforeEach(function (): void {
    config(['app.key' => 'base64:'.base64_encode(str_repeat('t', 32))]);
    $this->withoutVite();
    $this->seed(SettingsSeeder::class);
    Storage::fake('local');
    Setting::set('decimal_precision', '2');
    Setting::set('timezone', 'America/La_Paz');
    $this->travelTo(CarbonImmutable::parse('2026-12-22T13:05:00Z'));
    $this->store = Store::factory()->create(['status' => 'active']);
    $this->collector = User::factory()->create()->givePermissionTo(
        Grant::SALES_VIEW, Grant::SALES_MANAGE, Grant::SHIFTS_VIEW, Grant::SHIFTS_OPEN, Grant::SHIFTS_CLOSE, Grant::SHIFTS_MANAGE,
    );
    $this->collector->stores()->attach($this->store);
    $register = CashRegister::factory()->for($this->store)->create();
    $this->actingAs($this->collector)->post(route('shifts.open'), [
        'cash_register_id' => $register->id, 'opening_balance' => '50.00',
    ])->assertRedirect(route('shifts'))->assertSessionHasNoErrors();
    $this->shift = $register->currentShift()->sole();
    $this->sale = SalesOrder::factory()->for($this->collector)->for($this->store)->create([
        'origin' => SalesOrderOrigin::ADMINISTRATION, 'status' => SalesOrderStatus::FULFILLED,
        'fulfilled_at' => '2026-12-21 20:00:00', 'fulfilled_by' => $this->collector->id,
        'sub_total' => '10.125', 'total' => '10.125', 'monetary_precision' => 3,
    ]);
    $item = SalesOrderItem::factory()->for($this->sale)->for(ProductVariant::factory()->for(Product::factory()))->create([
        'quantity' => 1, 'conversion_factor' => 1, 'unit_price' => '10.125', 'line_total' => '10.125',
    ]);
    $batch = Batch::factory()->for($this->store)->for($item->productVariant()->firstOrFail())->create([
        'initial_quantity' => 10, 'remaining_quantity' => 9, 'sold_quantity' => 1,
    ]);
    $item->stockAllocations()->create(['batch_id' => $batch->id, 'quantity' => 1, 'unit_cost' => '2.00']);
    $this->sale->receivableEntries()->create([
        'customer_id' => $this->sale->customer_id, 'user_id' => $this->collector->id, 'type' => 'charge', 'amount' => '10.125',
    ]);
    $this->corrector = annulmentActor($this->store);
});

it('annuls a nonexistent final payment once without replacement or commercial reopening', function (): void {
    CashRegisterMovement::factory()->for($this->shift, 'shift')->for($this->collector)->create(['type' => 'cash_out', 'amount' => '5.00']);
    $proof = UploadedFile::fake()->image('recorded-qr.png', 2, 2);
    $this->post(route('sales-orders.pay', $this->sale), [
        'operation_id' => (string) Str::uuid(), 'effective_business_date' => '2026-12-22',
        'payment_method' => 'cash', 'amount' => '4.00', 'tendered_amount' => '4.00',
    ])->assertRedirect(route('sales-orders.show', $this->sale))->assertSessionHasNoErrors();
    annulmentCollect($this->sale, [
        'payment_method' => 'qr', 'amount' => '6.13', 'qr_confirmed' => true, 'tendered_amount' => null,
        'reference' => 'Recorded QR', 'proof' => $proof,
    ]);
    $payment = $this->sale->payments()->where('payment_method', 'qr')->sole();
    $receipt = $this->sale->receipts()->where('sales_order_payment_id', $payment->id)->sole();
    $show = route('sales-orders.show', $this->sale);
    $url = annulmentPaymentUrl($this->sale, $payment);
    $input = annulmentRequest();
    $path = "paymentAnnulments.{$payment->id}";
    $this->travel(10)->minutes();
    $this->actingAs($this->corrector);
    expect($this->corrector->shifts()->exists())->toBeFalse();
    $showBefore = annulmentSalePage($this->sale);
    $order = $showBefore->inertiaProps('order');
    expect($order['payment_status'])->toBe('paid')->and($order['exact']['outstanding_balance'])->toBe('0.00');
    $before = annulmentStoredState($this->sale, $this->shift);
    $excluded = annulmentExcludedEffects($this->shift);
    $movement = annulmentShiftPage($this->shift)->inertiaProps('shift.movements');

    $this->from($show)->post($url, $input)->assertRedirect($show)->assertSessionHasNoErrors();
    $offer = $showBefore->inertiaProps($path);
    expect($offer)->toMatchArray(['can_annul' => true, 'mode' => 'open', 'version' => 0]);
    $page = annulmentSalePage($this->sale);
    $after = $page->inertiaProps('order');
    expect($after['exact']['outstanding_balance'])->toBe('6.125')
        ->and($after['exact']['applied_amount'])->toBe('4.00')->and($after['payment_status'])->toBe('partially_paid')
        ->and(Arr::only($after, ['status', 'fulfilled_at', 'fulfilled_by', 'completed_at', 'customer_id', 'items']))
        ->toBe(Arr::only($order, ['status', 'fulfilled_at', 'fulfilled_by', 'completed_at', 'customer_id', 'items']))
        ->and($after['exact']['total'])->toBe($order['exact']['total'])
        ->and(array_column($after['payments'], 'id'))->toBe(array_column($order['payments'], 'id'))
        ->and($after['receipts'])->toBe($order['receipts'])
        ->and($page->inertiaProps("{$path}.can_annul"))->toBeFalse()
        ->and($page->inertiaProps("{$path}.annulment"))->toMatchArray([
            'operation_id' => $input['operation_id'], 'reason' => $input['reason'], 'actor_id' => $this->corrector->id,
            'registered_at' => now()->toISOString(),
        ]);
    $download = $this->get(route('sales-orders.receipts.proof', [$this->sale, $receipt]))->assertOk();
    expect($download->streamedContent())->toBe($proof->get());
    $settled = annulmentStoredState($this->sale, $this->shift);
    $restoration = $this->sale->customer()->firstOrFail()->receivableEntries()->orderByDesc('id')->firstOrFail();
    expect($restoration->amount)->toBe('6.125')->and($restoration->type)->toBe('charge')
        ->and($restoration->sales_order_id)->toBe($this->sale->id)
        ->and(array_slice($settled['ledger'], 0, -1))->toBe($before['ledger'])
        ->and($settled['receipts'])->toBe($before['receipts'])
        ->and(annulmentExcludedEffects($this->shift))->toBe($excluded)
        ->and(annulmentShiftPage($this->shift)->inertiaProps('shift.movements'))->toBe($movement);

    $this->post($url, $input)->assertRedirect($show)->assertSessionHasNoErrors();
    expect(annulmentSalePage($this->sale)->inertiaProps($path))->toBe($page->inertiaProps($path));
    $this->post($url, array_replace($input, ['reason' => 'Changed payload']))
        ->assertRedirect($show)->assertSessionHasErrors('annulment');
    $this->post($url, array_replace($input, ['operation_id' => (string) Str::uuid()]))
        ->assertRedirect($show)->assertSessionHasErrors('annulment');
    expect(annulmentStoredState($this->sale, $this->shift))->toBe($settled)
        ->and(annulmentSalePage($this->sale)->inertiaProps($path))->toBe($page->inertiaProps($path));
});

it('rejects the open request when closure wins without silently switching to historical mode', function (): void {
    annulmentCollect($this->sale, []);
    $payment = $this->sale->payments()->sole();
    $show = route('sales-orders.show', $this->sale);
    $this->actingAs($this->corrector);
    $openPage = annulmentSalePage($this->sale);
    $input = annulmentRequest();
    // Sequential cutoff regression; SQLite cannot prove the InnoDB lock order.
    $this->travel(10)->minutes();
    $this->actingAs($this->collector);
    annulmentClose($this->shift, '60.13');
    $this->actingAs($this->corrector);
    $before = annulmentStoredState($this->sale, $this->shift);
    $this->from($show)->post(annulmentPaymentUrl($this->sale, $payment), $input)
        ->assertRedirect($show)->assertSessionHasErrors('annulment');
    expect($openPage->inertiaProps("paymentAnnulments.{$payment->id}.mode"))->toBe('open');
    expect(annulmentStoredState($this->sale, $this->shift))->toBe($before);
    expect(annulmentSalePage($this->sale)->inertiaProps("paymentAnnulments.{$payment->id}.mode"))->toBe('historical');
});

it('accepts explicit historical annulment at recorded precision and links it without changing the frozen close or making POS credit', function (): void {
    $this->sale->forceFill(['origin' => SalesOrderOrigin::POS, 'cash_register_shift_id' => $this->shift->id])->save();
    expect($this->sale->refresh()->origin)->toBe(SalesOrderOrigin::POS);
    annulmentCollect($this->sale, []);
    $payment = $this->sale->payments()->sole();
    $this->travel(10)->minutes();
    annulmentClose($this->shift, '60.13');
    Setting::set('decimal_precision', '4');
    $this->actingAs($this->corrector);
    $saleBefore = annulmentSalePage($this->sale)->inertiaProps('order');
    $shiftBefore = annulmentShiftPage($this->shift);
    $excluded = annulmentExcludedEffects($this->shift);
    expect($saleBefore['receipts'][0])->toMatchArray([
        'received_amount' => '10.13', 'applied_amount' => '10.125', 'settlement_rounding' => '0.005',
        'monetary_precision' => 2, 'change_amount' => '9.87', 'excess_amount' => '0.00',
    ])->and($shiftBefore->inertiaProps('reconciliation.has_frozen_breakdown'))->toBeTrue();
    $show = route('sales-orders.show', $this->sale);
    $input = annulmentRequest('historical');
    $this->from($show)->post(annulmentPaymentUrl($this->sale, $payment), $input)
        ->assertRedirect($show)->assertSessionHasNoErrors();
    $after = annulmentSalePage($this->sale);
    expect($after->inertiaProps('order.exact.outstanding_balance'))->toBe('10.125')
        ->and($after->inertiaProps('order.payment_status'))->toBe('pending')
        ->and($after->inertiaProps('order.status'))->toBe('completed')
        ->and($after->inertiaProps('order.completed_at'))->toBe($saleBefore['completed_at'])
        ->and($after->inertiaProps('order.fulfilled_at'))->toBe($saleBefore['fulfilled_at'])
        ->and($after->inertiaProps('order.receipts'))->toBe($saleBefore['receipts'])
        ->and(array_column($after->inertiaProps('order.payments'), 'id'))->toBe([$payment->id])
        ->and($this->sale->refresh()->origin)->toBe(SalesOrderOrigin::POS)
        ->and($this->sale->customer()->firstOrFail()->receivableEntries()->orderByDesc('id')->firstOrFail()->amount)->toBe('10.125')
        ->and(annulmentExcludedEffects($this->shift))->toBe($excluded);
    $shiftAfter = annulmentShiftPage($this->shift);
    $corrections = $shiftAfter->inertiaProps('receipt_corrections');
    if (! is_array($corrections)) {
        throw new LogicException('Expected a list of shift corrections.');
    }
    expect($shiftAfter->inertiaProps('shift.exact'))->toBe($shiftBefore->inertiaProps('shift.exact'))
        ->and($shiftAfter->inertiaProps('reconciliation'))->toBe($shiftBefore->inertiaProps('reconciliation'))
        ->and(collect($corrections)->firstWhere('operation_id', $input['operation_id']))
        ->toMatchArray(['reason' => $input['reason'], 'actor_id' => $this->corrector->id]);
});

it('rejects a blank reason without touching the recorded payment or its effects', function (): void {
    annulmentCollect($this->sale, []);
    $show = route('sales-orders.show', $this->sale);
    $before = annulmentStoredState($this->sale, $this->shift);
    $this->actingAs($this->corrector)->from($show)->post(annulmentPaymentUrl($this->sale, $this->sale->payments()->sole()),
        array_replace(annulmentRequest(), ['reason' => " \t "]))
        ->assertRedirect($show)->assertSessionHasErrors(['reason' => __('validation.required', ['attribute' => 'reason'])]);
    expect(annulmentStoredState($this->sale, $this->shift))->toBe($before);
});

it('rechecks permission and current sale and receiving shift scope before annulling', function (string $guard, int $status): void {
    annulmentCollect($this->sale, []);
    $corrector = $this->corrector;
    match ($guard) {
        'missing additional grant' => $corrector = $this->collector,
        'missing management' => $corrector->revokePermissionTo(Grant::SALES_MANAGE),
        'missing consultation' => $corrector->revokePermissionTo(Grant::SALES_VIEW),
        'colleague sale' => $corrector->revokePermissionTo(Grant::SALES_VIEW_ALL),
        'missing shift consultation' => $corrector->revokePermissionTo(Grant::SHIFTS_VIEW),
        'colleague shift' => $corrector->revokePermissionTo(Grant::SHIFTS_VIEW_ALL),
        'store scope revoked' => $corrector->stores()->detach($this->store),
        'inactive account' => $corrector->update(['status' => 'inactive']),
        default => throw new LogicException("Unknown authorization fixture: {$guard}"),
    };
    $payment = $this->sale->payments()->sole();
    $before = annulmentStoredState($this->sale, $this->shift);
    $this->actingAs($corrector)->postJson(annulmentPaymentUrl($this->sale, $payment), annulmentRequest())
        ->assertStatus($status)->assertJsonMissingPath('paymentAnnulments');
    if (in_array($guard, ['missing shift consultation', 'colleague shift'], true)) {
        expect(annulmentSalePage($this->sale)->inertiaProps("paymentAnnulments.{$payment->id}"))->toBeNull();
    }
    expect(annulmentStoredState($this->sale, $this->shift))->toBe($before);
})->with([
    ['missing additional grant', 403], ['missing management', 403], ['missing consultation', 403],
    ['colleague sale', 403], ['missing shift consultation', 403], ['colleague shift', 403],
    ['store scope revoked', 403], ['inactive account', 401],
]);

it('does not bind a payment to another sale or infer missing historical amount or custody evidence', function (string $missing): void {
    $payment = SalesOrderPayment::factory()->for($this->sale)->for($this->collector)->create([
        'payment_method' => 'cash', 'amount' => '10.125', 'monetary_precision' => 2,
        'received_amount' => $missing === 'amount' ? null : '10.13', 'settlement_rounding' => '0.005',
        'cash_register_shift_id' => $missing === 'custody' ? null : $this->shift->id,
        'receiving_store_id' => $missing === 'custody' ? null : $this->store->id,
        'effective_business_date' => '2026-12-22',
    ]);
    $this->travel(10)->minutes();
    annulmentClose($this->shift, $missing === 'amount' ? '60.125' : '50.00');
    $other = SalesOrder::factory()->for($this->collector)->for($this->store)->create();
    $show = route('sales-orders.show', $this->sale);
    $before = annulmentStoredState($this->sale, $this->shift);
    $otherBefore = annulmentStoredState($other, $this->shift);
    $this->actingAs($this->corrector)->postJson(annulmentPaymentUrl($other, $payment), annulmentRequest('historical'))->assertNotFound();
    expect(annulmentStoredState($other, $this->shift))->toBe($otherBefore);
    $this->from($show)->post(annulmentPaymentUrl($this->sale, $payment), annulmentRequest('historical'))
        ->assertRedirect($show)->assertSessionHasErrors('annulment');
    expect(annulmentStoredState($this->sale, $this->shift))->toBe($before);
})->with(['amount', 'custody']);

it('rejects a stale documentary version after an existing correction to the original QR evidence', function (): void {
    annulmentCollect($this->sale, [
        'payment_method' => 'qr', 'qr_confirmed' => true, 'tendered_amount' => null,
        'reference' => 'Original QR', 'proof' => UploadedFile::fake()->image('before.png', 2, 2),
    ]);
    $receipt = $this->sale->receipts()->sole();
    $this->travel(10)->minutes();
    annulmentClose($this->shift, '50.00', qr: true);
    $show = route('sales-orders.show', $this->sale);
    $this->actingAs($this->corrector)->from($show)->post(route('sales-orders.receipts.document-corrections.store', [$this->sale, $receipt]), [
        'operation_id' => (string) Str::uuid(), 'expected_version' => 0,
        'reference' => 'Verified reference', 'reason' => 'Correct the provider reference.',
        'proof' => UploadedFile::fake()->image('after.png', 4, 4),
    ])->assertRedirect($show)->assertSessionHasNoErrors();
    $page = annulmentSalePage($this->sale);
    expect($page->inertiaProps("receiptDocumentation.{$receipt->id}.version"))->toBe(1);
    $before = annulmentStoredState($this->sale, $this->shift);
    $payment = $this->sale->payments()->sole();
    $this->post(annulmentPaymentUrl($this->sale, $payment), annulmentRequest('historical'))
        ->assertRedirect($show)->assertSessionHasErrors('annulment');
    expect(annulmentStoredState($this->sale, $this->shift))->toBe($before)
        ->and($page->inertiaProps("paymentAnnulments.{$payment->id}.version"))->toBe(1);
});

it('rejects contradictory cash custody dates without changing financial history', function (string $businessDate, bool $withTimestamp): void {
    annulmentCollect($this->sale, $withTimestamp ? ['effective_at' => '2026-12-22T13:05:00Z'] : []);
    $payment = $this->sale->payments()->sole();
    $payment->forceFill(['effective_business_date' => $businessDate])->save();
    $payment->collectionReceipt()->update(['effective_business_date' => $businessDate]);

    $this->actingAs($this->corrector);
    $before = annulmentStoredState($this->sale, $this->shift);
    $show = route('sales-orders.show', $this->sale);
    $offer = annulmentSalePage($this->sale)->inertiaProps("paymentAnnulments.{$payment->id}");
    $this->from($show)->post(annulmentPaymentUrl($this->sale, $payment), annulmentRequest())
        ->assertRedirect($show)->assertSessionHasErrors('annulment');
    expect($offer)->toBeNull()->and(annulmentStoredState($this->sale, $this->shift))->toBe($before);
})->with([
    'before the shift opening date' => ['2001-01-01', false],
    'does not match the effective timestamp' => ['2026-12-23', true],
]);

it('removes nonexistent cash from the open review and requires a fresh review before closing', function (): void {
    $this->sale->update(['sub_total' => '60.00', 'total' => '60.00', 'monetary_precision' => 2]);
    $this->sale->receivableEntries()->sole()->update(['amount' => '60.00']);
    annulmentCollect($this->sale, ['amount' => '60.00', 'tendered_amount' => '60.00']);
    $payment = $this->sale->payments()->sole();
    $old = reviewShiftCount($this->shift, '110.00')->assertJsonPath('data.exact.expected_closing', '110.00')
        ->assertJsonPath('data.cash_sales_count', 1);
    $excluded = annulmentExcludedEffects($this->shift);
    $show = route('sales-orders.show', $this->sale);
    $this->actingAs($this->corrector)->from($show)->post(annulmentPaymentUrl($this->sale, $payment), annulmentRequest())
        ->assertRedirect($show)->assertSessionHasNoErrors();
    expect(annulmentExcludedEffects($this->shift))->toBe($excluded);
    $this->actingAs($this->collector);
    $this->patchJson(route('shifts.close', $this->shift), [
        'closing_balance' => '110.00', 'review_token' => $old->json('data.review_token'),
    ], ['Prefer' => 'return=representation'])->assertUnprocessable()->assertExactJson([
        'message' => 'The cash breakdown changed or has not been reviewed. Refresh it and confirm the close again.',
    ]);
    expect(annulmentExcludedEffects($this->shift))->toBe($excluded);
    $fresh = reviewShiftCount($this->shift, '50.00')->assertJsonPath('data.exact.expected_closing', '50.00')
        ->assertJsonPath('data.cash_sales_count', 0);
    $this->patchJson(route('shifts.close', $this->shift), [
        'closing_balance' => '50.00', 'review_token' => $fresh->json('data.review_token'),
    ], ['Prefer' => 'return=representation'])->assertOk()->assertJsonPath('data.exact.expected_closing', '50.00');
    expect(annulmentSalePage($this->sale)->inertiaProps('order.exact.outstanding_balance'))->toBe('60.00');
});

it('rejects generic annulment of a confirmed QR application with excess', function (string $mode): void {
    $sale = SalesOrder::factory()->for($this->collector)->for($this->store)->create([
        'origin' => SalesOrderOrigin::ADMINISTRATION, 'status' => SalesOrderStatus::FULFILLED,
        'fulfilled_at' => '2026-12-21 20:00:00', 'fulfilled_by' => $this->collector->id,
        'sub_total' => '90.00', 'total' => '90.00', 'monetary_precision' => 2,
    ]);
    $this->travel(5)->minutes();
    annulmentCollect($sale, ['payment_method' => 'qr', 'amount' => '100.00', 'qr_confirmed' => true, 'tendered_amount' => null]);
    $show = route('sales-orders.show', $sale);
    $collected = annulmentSalePage($sale);
    $paymentId = $collected->inertiaProps('order.payments.0.id');
    $receiptId = $collected->inertiaProps('order.receipts.0.id');
    $review = reviewShiftCount($this->shift, '50.00')
        ->assertJsonPath('data.cash_sales_count', 0)
        ->assertJsonPath('data.exact.cash_sales', '0.00')
        ->assertJsonPath('data.exact.expected_closing', '50.00')
        ->assertJsonPath('data.qr_receipts', [['receipt_id' => $receiptId, 'received_amount' => '100.00']]);
    if ($mode === 'historical') {
        annulmentClose($this->shift, '50.00', qr: true);
    }

    $this->actingAs($this->corrector);
    $saleBefore = annulmentSalePage($sale);
    $shiftBefore = annulmentShiftPage($this->shift);
    $annulmentOffer = $saleBefore->inertiaProps("paymentAnnulments.{$paymentId}");
    $this->from($show)->post(route('sales-orders.payments.annulment.store', [$sale, $paymentId]),
        array_replace(annulmentRequest($mode), ['reason' => 'Cancel the application despite its real QR receipt.']),
    )->assertRedirect($show);

    $error = session('errors')?->first('annulment');
    $saleAfter = annulmentSalePage($sale);
    $shiftAfter = annulmentShiftPage($this->shift);
    $sameReview = true;
    if ($mode === 'open') {
        $this->actingAs($this->collector);
        $sameReview = Arr::except(reviewShiftCount($this->shift, '50.00')->json('data'), ['review_token'])
            === Arr::except($review->json('data'), ['review_token']);
    }
    expect([
        'annulment offer' => $annulmentOffer,
        'rejection' => $error,
        'same order' => $saleAfter->inertiaProps('order') === $saleBefore->inertiaProps('order'),
        'same shift' => $shiftAfter->inertiaProps('shift') === $shiftBefore->inertiaProps('shift'),
        'same reconciliation' => $shiftAfter->inertiaProps('reconciliation') === $shiftBefore->inertiaProps('reconciliation'),
        'same live review' => $sameReview,
        'outstanding' => $saleAfter->inertiaProps('order.exact.outstanding_balance'),
        'applied' => $saleAfter->inertiaProps('order.exact.applied_amount'),
        'excess' => $saleAfter->inertiaProps('order.receipts.0.excess_amount'),
        'linked payment' => $saleAfter->inertiaProps('order.receipts.0.sales_order_payment_id'),
    ])->toBe([
        'annulment offer' => null,
        'rejection' => 'A confirmed QR payment with excess cannot be annulled.',
        'same order' => true,
        'same shift' => true,
        'same reconciliation' => true,
        'same live review' => true,
        'outstanding' => '0.00',
        'applied' => '90.00',
        'excess' => '10.00',
        'linked payment' => $paymentId,
    ]);
})->with(['open', 'historical']);

it('keeps a genuine drawer shortage and confirmed real payment separate through the existing count and close flow', function (): void {
    annulmentCollect($this->sale, []);
    $this->travel(10)->minutes();
    $before = annulmentStoredState($this->sale, $this->shift);
    $review = reviewShiftCount($this->shift, '60.03')->assertJsonPath('data.exact.difference', '-0.10');
    $details = route('shifts.show', $this->shift);
    $this->from($details)->patch(route('shifts.close', $this->shift), [
        'closing_balance' => '60.03', 'review_token' => $review->json('data.review_token'),
    ])->assertRedirect($details)->assertSessionHasErrors(['shift' => 'Ordinary closure requires the counted cash to match the expected closing.']);
    $review = reviewShiftCount($this->shift, '60.03', exceptional: true)->assertJsonPath('data.exact.difference', '-0.10');
    $this->patchJson(route('shifts.force-close', $this->shift), [
        'closing_balance' => '60.03', 'review_token' => $review->json('data.review_token'),
        'discrepancy_reason' => 'Real cash shortage confirmed on recount.',
    ], ['Prefer' => 'return=representation'])->assertOk()->assertJsonPath('data.status', 'forced_close');
    expect(annulmentShiftPage($this->shift)->inertiaProps('shift.exact.difference'))->toBe('-0.10')
        ->and(annulmentSalePage($this->sale)->inertiaProps('order.exact.outstanding_balance'))->toBe('0.00');
    $unchanged = ['sale', 'ledger', 'payments', 'receipts', 'cash_register_movements'];
    expect(Arr::only(annulmentStoredState($this->sale, $this->shift), $unchanged))->toBe(Arr::only($before, $unchanged));
});
