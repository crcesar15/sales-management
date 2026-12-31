<?php

declare(strict_types=1);

use App\Enums\PermissionsEnum as Grant;
use App\Enums\SalesOrderOrigin;
use App\Enums\SalesOrderStatus;
use App\Models\CashRegister;
use App\Models\CashRegisterShift;
use App\Models\SalesOrder;
use App\Models\Setting;
use App\Models\Store;
use App\Models\User;
use App\Services\SalesOrderService;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use Database\Seeders\SettingsSeeder;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Symfony\Component\HttpFoundation\Response;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;
use function Pest\Laravel\patchJson;
use function Pest\Laravel\post;

function simplificationOperator(Store $store, bool $canCorrect = false): User
{
    $operator = User::factory()->create()->givePermissionTo(
        Grant::SALES_MANAGE, Grant::SALES_VIEW, Grant::SHIFTS_VIEW, Grant::SHIFTS_OPEN, Grant::SHIFTS_CLOSE,
    );
    if ($canCorrect) {
        $operator->givePermissionTo(Grant::SALES_CORRECT_RECEIPT, Grant::SALES_VIEW_ALL, Grant::SHIFTS_VIEW_ALL);
    }
    $operator->stores()->attach($store);

    return $operator;
}

function simplificationOpenShift(Store $store, User $operator): CashRegisterShift
{
    $register = CashRegister::factory()->for($store)->create();
    actingAs($operator);
    post(route('shifts.open'), ['cash_register_id' => $register->id, 'opening_balance' => '50.00'])
        ->assertRedirect(route('shifts'))->assertSessionHasNoErrors();

    return $register->currentShift()->sole();
}

/** @return array<string, mixed> */
function simplificationCollection(string $amount, string $method = 'cash'): array
{
    return [
        'operation_id' => (string) Str::uuid(),
        'effective_business_date' => '2026-12-22',
        'payment_method' => $method,
        'amount' => $amount,
        ...($method === 'cash' ? ['tendered_amount' => $amount] : ['qr_confirmed' => true]),
    ];
}

/** @return TestResponse<Response> */
function simplificationAnnul(SalesOrder $sale, int $source, string $mode = 'open'): TestResponse
{
    return post(route('sales-orders.payments.annulment.store', [$sale, $source]), [
        'operation_id' => (string) Str::uuid(),
        'mode' => $mode,
        'expected_version' => 0,
        'reason' => 'The amount recorded was not the amount collected.',
    ])->assertRedirect(route('sales-orders.show', $sale));
}

/** @return TestResponse<Response> */
function simplificationSalePage(SalesOrder $sale): TestResponse
{
    return get(route('sales-orders.show', $sale))->assertOk()->assertInertia();
}

/** @return array<string, mixed> */
function simplificationOrder(SalesOrder $sale): array
{
    return simplificationSalePage($sale)->inertiaProps('order');
}

function simplificationAssertAnnulment(SalesOrder $sale, int $source, User $actor): void
{
    $page = simplificationSalePage($sale);
    expect($page->inertiaProps("paymentAnnulments.{$source}.can_annul"))->toBeFalse()
        ->and($page->inertiaProps("paymentAnnulments.{$source}.annulment"))->toMatchArray([
            'actor_id' => $actor->id,
            'reason' => 'The amount recorded was not the amount collected.',
        ]);
}

/** @return array<string, mixed> */
function simplificationSummary(CashRegisterShift $shift, string $count = '50.00'): array
{
    $summary = reviewShiftCount($shift, $count)->json('data');
    unset($summary['review_token']);

    return $summary;
}

function simplificationClose(CashRegisterShift $shift, string $count): void
{
    $review = reviewShiftCount($shift, $count);
    patchJson(route('shifts.close', $shift), [
        'closing_balance' => $count,
        'review_token' => $review->json('data.review_token'),
    ], ['Prefer' => 'return=representation'])->assertOk()->assertJsonPath('data.status', 'closed');
}

function simplificationSale(User $cashier, Store $store, string $total, ?int $customerId = null): SalesOrder
{
    $sale = SalesOrder::factory()->for($cashier)->for($store)->create([
        'origin' => SalesOrderOrigin::ADMINISTRATION,
        'status' => SalesOrderStatus::FULFILLED,
        'fulfilled_at' => '2026-12-21 20:00:00',
        'fulfilled_by' => $cashier->id,
        'sub_total' => $total,
        'total' => $total,
        'monetary_precision' => 2,
        ...($customerId === null ? [] : ['customer_id' => $customerId]),
    ]);
    $sale->receivableEntries()->create([
        'customer_id' => $sale->customer_id, 'user_id' => $cashier->id, 'type' => 'charge', 'amount' => $total,
    ]);

    return $sale;
}

/**
 * @pest-property Store $store
 * @pest-property User $collector
 * @pest-property CashRegisterShift $shift
 * @pest-property SalesOrder $sale
 */
beforeEach(function (): void {
    $this->withoutVite();
    $this->seed(SettingsSeeder::class);
    Setting::set('decimal_precision', '2');
    Setting::set('timezone', 'America/La_Paz');
    $this->travelTo(CarbonImmutable::parse('2026-12-22T13:05:00Z'));
    $this->store = Store::factory()->create(['status' => 'active']);
    $this->collector = simplificationOperator($this->store);
    $this->shift = simplificationOpenShift($this->store, $this->collector);
    $this->sale = simplificationSale($this->collector, $this->store, '150.00');
    $this->travel(5)->minutes();
});

it('lets the original cashier register forty in their open shift after an administrator annuls sixty', function (): void {
    $show = route('sales-orders.show', $this->sale);
    $pay = route('sales-orders.pay', $this->sale);
    post($pay, simplificationCollection('60.00'))->assertRedirect($show)->assertSessionHasNoErrors();
    $source = simplificationOrder($this->sale)['payments'][0]['id'];
    $administrator = simplificationOperator($this->store, canCorrect: true);
    actingAs($administrator);
    simplificationAnnul($this->sale, $source)->assertSessionHasNoErrors();
    simplificationAssertAnnulment($this->sale, $source, $administrator);
    expect(simplificationOrder($this->sale)['exact']['outstanding_balance'])->toBe('150.00');

    actingAs($this->collector);
    post($pay, simplificationCollection('40.00'))->assertRedirect($show)->assertSessionHasNoErrors();
    $order = simplificationOrder($this->sale);
    $payments = $order['payments'];
    \PHPUnit\Framework\assertIsArray($payments);
    $original = collect($payments)->firstWhere('id', $source);
    $new = collect($payments)->firstWhere('id', '!=', $source);
    expect($order['payments'])->toHaveCount(2)
        ->and($original['exact']['amount'])->toBe('60.00')
        ->and($new)->toMatchArray(['cash_register_shift_id' => $this->shift->id, 'user_id' => $this->collector->id])
        ->and($new['exact']['amount'])->toBe('40.00')
        ->and($order['exact']['outstanding_balance'])->toBe('110.00');
    reviewShiftCount($this->shift, '90.00')->assertJsonPath('data.cash_sales_count', 1)->assertJsonPath('data.exact.cash_sales', '40.00');
    actingAs($administrator);
    simplificationAssertAnnulment($this->sale, $source, $administrator);
});

it('lets the original cashier put an ordinary payment on the correct same-customer sale after annulment', function (): void {
    $destination = simplificationSale($this->collector, $this->store, '100.00', $this->sale->customer_id);
    post(route('sales-orders.pay', $this->sale), simplificationCollection('60.00'))
        ->assertRedirect(route('sales-orders.show', $this->sale))->assertSessionHasNoErrors();
    $source = simplificationOrder($this->sale)['payments'][0]['id'];
    $administrator = simplificationOperator($this->store, canCorrect: true);
    actingAs($administrator);
    simplificationAnnul($this->sale, $source)->assertSessionHasNoErrors();
    simplificationAssertAnnulment($this->sale, $source, $administrator);

    actingAs($this->collector);
    post(route('sales-orders.pay', $destination), simplificationCollection('60.00'))
        ->assertRedirect(route('sales-orders.show', $destination))->assertSessionHasNoErrors();
    $original = simplificationOrder($this->sale);
    $corrected = simplificationOrder($destination);
    expect($original['payments'])->toHaveCount(1)
        ->and($original['payments'][0]['id'])->toBe($source)
        ->and($original['exact']['outstanding_balance'])->toBe('150.00')
        ->and($corrected['payments'])->toHaveCount(1)
        ->and($corrected['payments'][0])->toMatchArray(['cash_register_shift_id' => $this->shift->id, 'user_id' => $this->collector->id])
        ->and($corrected['payments'][0]['exact']['amount'])->toBe('60.00')
        ->and($corrected['exact']['outstanding_balance'])->toBe('40.00');
    reviewShiftCount($this->shift, '110.00')->assertJsonPath('data.cash_sales_count', 1)->assertJsonPath('data.exact.cash_sales', '60.00');
});

it('rejects an explicit historical annulment after the original shift closes without rewriting sale or close history', function (): void {
    $show = route('sales-orders.show', $this->sale);
    post(route('sales-orders.pay', $this->sale), simplificationCollection('60.00'))->assertRedirect($show)->assertSessionHasNoErrors();
    $source = simplificationOrder($this->sale)['payments'][0]['id'];
    $this->travel(10)->minutes();
    simplificationClose($this->shift, '110.00');
    actingAs(simplificationOperator($this->store, canCorrect: true));
    $before = simplificationOrder($this->sale);
    $shift = route('shifts.show', $this->shift);
    $snapshot = get($shift)->assertOk()->assertInertia()->inertiaProps('reconciliation');

    simplificationAnnul($this->sale, $source, 'historical')->assertSessionHasErrors('annulment');
    expect(simplificationOrder($this->sale))->toBe($before)
        ->and(get($shift)->assertOk()->assertInertia()->inertiaProps('reconciliation'))->toBe($snapshot);
});

it('does not write an ordinary payment after close when the original cashier has no own open shift', function (): void {
    $show = route('sales-orders.show', $this->sale);
    $pay = route('sales-orders.pay', $this->sale);
    post($pay, simplificationCollection('60.00'))->assertRedirect($show)->assertSessionHasNoErrors();
    $source = simplificationOrder($this->sale)['payments'][0]['id'];
    $administrator = simplificationOperator($this->store, canCorrect: true);
    actingAs($administrator);
    simplificationAnnul($this->sale, $source)->assertSessionHasNoErrors();
    $this->travel(10)->minutes();
    actingAs($this->collector);
    simplificationClose($this->shift, '50.00');
    $before = simplificationOrder($this->sale);
    $shift = route('shifts.show', $this->shift);
    $snapshot = get($shift)->assertOk()->assertInertia()->inertiaProps('reconciliation');
    expect($before['payments'])->toHaveCount(1)
        ->and($before['payments'][0]['id'])->toBe($source)
        ->and($before['exact']['outstanding_balance'])->toBe('150.00');

    $this->from($show)->post($pay, simplificationCollection('40.00'))->assertRedirect($show)
        ->assertSessionHasErrors(['payments' => __('An eligible open receiving shift is required.')])->assertSessionMissing('success');
    expect(simplificationOrder($this->sale))->toBe($before)
        ->and(get($shift)->assertOk()->assertInertia()->inertiaProps('reconciliation'))->toBe($snapshot);
    actingAs($administrator);
    simplificationAssertAnnulment($this->sale, $source, $administrator);
});

it('keeps ordinary pay blocked for a POS-originated sale with a regularly annulled payment', function (): void {
    $this->sale->forceFill(['origin' => SalesOrderOrigin::POS, 'cash_register_shift_id' => $this->shift->id])->save();
    $show = route('sales-orders.show', $this->sale);
    $pay = route('sales-orders.pay', $this->sale);
    post($pay, simplificationCollection('60.00'))->assertRedirect($show)->assertSessionHasNoErrors();
    $source = simplificationOrder($this->sale)['payments'][0]['id'];
    $administrator = simplificationOperator($this->store, canCorrect: true);
    actingAs($administrator);
    simplificationAnnul($this->sale, $source)->assertSessionHasNoErrors();

    actingAs($this->collector);
    $before = simplificationOrder($this->sale);
    $review = simplificationSummary($this->shift);
    $this->from($show)->post($pay, simplificationCollection('40.00'))->assertRedirect($show)
        ->assertSessionHasErrors(['payments' => 'An annulled POS payment cannot be collected again.'])->assertSessionMissing('success');
    expect(simplificationOrder($this->sale))->toBe($before)
        ->and(simplificationSummary($this->shift))->toBe($review);
});

it('keeps two distinct confirmed QR receipts of the same amount and does not repeat a retried registration', function (): void {
    $show = route('sales-orders.show', $this->sale);
    $pay = route('sales-orders.pay', $this->sale);
    $first = simplificationCollection('20.00', 'qr');
    $second = simplificationCollection('20.00', 'qr');
    post($pay, $first)->assertRedirect($show)->assertSessionHasNoErrors();
    post($pay, $second)->assertRedirect($show)->assertSessionHasNoErrors();
    $before = simplificationOrder($this->sale);
    $receiptIds = array_column($before['receipts'], 'id');
    $beforeReview = simplificationSummary($this->shift);
    $entries = array_map(static fn (int $id): array => ['receipt_id' => $id, 'received_amount' => '20.00'], $receiptIds);
    expect($before['payments'])->toHaveCount(2)
        ->and(array_unique($receiptIds))->toHaveCount(2)
        ->and($before['exact']['outstanding_balance'])->toBe('110.00')
        ->and($beforeReview['qr_receipts'])->toEqualCanonicalizing($entries)
        ->and($beforeReview['exact']['cash_sales'])->toBe('0.00');

    post($pay, $second)->assertRedirect($show)->assertSessionHasNoErrors();
    expect(simplificationOrder($this->sale))->toBe($before)
        ->and(simplificationSummary($this->shift))->toBe($beforeReview);
});

/**
 * @param  list<array{receipt_id: int, received_amount: string}>  $receipts
 * @return array{receipts: array<int, list<string>>, total: string}
 */
function simplificationReviewedQr(array $receipts): array
{
    $sum = BigDecimal::zero();
    $amounts = [];
    foreach ($receipts as $receipt) {
        $amounts[$receipt['receipt_id']][] = $receipt['received_amount'];
        $sum = $sum->plus($receipt['received_amount']);
    }
    ksort($amounts);

    return ['receipts' => $amounts, 'total' => (string) $sum->toScale(2)];
}

it('excludes only the regularly annulled QR from active review and counts the ordinary new QR once', function (): void {
    $show = route('sales-orders.show', $this->sale);
    $pay = route('sales-orders.pay', $this->sale);
    post($pay, simplificationCollection('60.00', 'qr'))->assertRedirect($show)->assertSessionHasNoErrors();
    $otherSale = simplificationSale($this->collector, $this->store, '15.00');
    // Seed one pre-change QR that settles the sale, then a separate excess-only receipt.
    $receipts = app(SalesOrderService::class);
    foreach (['20.00', '25.00'] as $amount) {
        $receipts->recordReceipt($otherSale, $this->shift, $this->collector, [
            'operation_id' => (string) Str::uuid(),
            'effective_business_date' => '2026-12-22',
            'payment_method' => 'qr',
            'received_amount' => $amount,
            'qr_confirmed' => true,
        ]);
    }
    $otherBefore = simplificationOrder($otherSale);
    $otherReceipts = $otherBefore['receipts'];
    \PHPUnit\Framework\assertIsArray($otherReceipts);
    $linked = collect($otherReceipts)->firstWhere('received_amount', '20.00');
    $unlinked = collect($otherReceipts)->firstWhere('received_amount', '25.00');
    expect($linked['sales_order_payment_id'])->toBeInt()
        ->and($linked['applied_amount'])->toBe('15.00')
        ->and($linked['excess_amount'])->toBe('5.00')
        ->and($unlinked['sales_order_payment_id'])->toBeNull()
        ->and($unlinked['excess_amount'])->toBe('25.00');
    $before = simplificationOrder($this->sale);
    $original = $before['receipts'][0];
    $source = $original['sales_order_payment_id'];
    $stale = reviewShiftCount($this->shift, '50.00')->assertJsonCount(3, 'data.qr_receipts');
    $administrator = simplificationOperator($this->store, canCorrect: true);
    actingAs($administrator);
    simplificationAnnul($this->sale, $source)->assertSessionHasNoErrors();
    simplificationAssertAnnulment($this->sale, $source, $administrator);
    $after = simplificationOrder($this->sale);
    expect($after['receipts'])->toEqual($before['receipts'])
        ->and($after['payments'][0]['exact']['amount'])->toBe('60.00')
        ->and($after['exact']['outstanding_balance'])->toBe('150.00');

    actingAs($this->collector);
    $afterAnnulment = reviewShiftCount($this->shift, '50.00')->assertJsonPath('data.exact.cash_sales', '0.00');
    $replacement = simplificationCollection('40.00', 'qr');
    post($pay, $replacement)->assertRedirect($show)->assertSessionHasNoErrors();
    post($pay, $replacement)->assertRedirect($show)->assertSessionHasNoErrors();
    $final = simplificationOrder($this->sale);
    $receipts = $final['receipts'];
    \PHPUnit\Framework\assertIsArray($receipts);
    $newQr = collect($receipts)->firstWhere('received_amount', '40.00');
    expect($final['receipts'])->toHaveCount(2)
        ->and(collect($receipts)->firstWhere('id', $original['id']))->toEqual($original)
        ->and($newQr)->toMatchArray(['cash_register_shift_id' => $this->shift->id, 'user_id' => $this->collector->id])
        ->and($final['exact']['outstanding_balance'])->toBe('110.00')
        ->and(simplificationOrder($otherSale))->toBe($otherBefore);
    $fresh = reviewShiftCount($this->shift, '50.00')
        ->assertJsonPath('data.exact.cash_sales', '0.00')->assertJsonPath('data.exact.expected_closing', '50.00');
    $independent = [$linked['id'] => ['20.00'], $unlinked['id'] => ['25.00']];
    $expected = $independent + [$newQr['id'] => ['40.00']];
    ksort($independent);
    ksort($expected);
    expect([
        'after annulment' => simplificationReviewedQr($afterAnnulment->json('data.qr_receipts') ?? []),
        'after registration and replay' => simplificationReviewedQr($fresh->json('data.qr_receipts') ?? []),
        'pre-annulment token invalidated' => $stale->json('data.review_token') !== $afterAnnulment->json('data.review_token'),
        'post-annulment token invalidated' => $afterAnnulment->json('data.review_token') !== $fresh->json('data.review_token'),
    ])->toBe([
        'after annulment' => ['receipts' => $independent, 'total' => '45.00'],
        'after registration and replay' => ['receipts' => $expected, 'total' => '85.00'],
        'pre-annulment token invalidated' => true,
        'post-annulment token invalidated' => true,
    ]);
});

it('rejects the pre-annulment QR review token through the close endpoint even with the same cash count', function (bool $pos): void {
    $this->collector->givePermissionTo(Grant::POS_ACCESS);
    $show = route('sales-orders.show', $this->sale);
    post(route('sales-orders.pay', $this->sale), simplificationCollection('60.00', 'qr'))
        ->assertRedirect($show)->assertSessionHasNoErrors();
    $source = simplificationOrder($this->sale)['payments'][0]['id'];
    $stale = reviewShiftCount($this->shift, '50.00', pos: $pos)->assertJsonCount(1, 'data.qr_receipts');
    $administrator = simplificationOperator($this->store, canCorrect: true);
    actingAs($administrator);
    simplificationAnnul($this->sale, $source)->assertSessionHasNoErrors();
    actingAs($this->collector);
    $before = simplificationOrder($this->sale);
    $close = $pos ? route('api.v1.pos.session.shift.close') : route('shifts.close', $this->shift);
    $payload = ['closing_balance' => '50.00', 'review_token' => $stale->json('data.review_token')];
    $headers = ['Prefer' => 'return=representation'];

    patchJson($close, $payload + ['qr_review' => ['attested' => true, 'pending' => []]], $headers)
        ->assertUnprocessable()->assertExactJson([
            'message' => 'The cash breakdown changed or has not been reviewed. Refresh it and confirm the close again.',
        ]);
    expect(simplificationOrder($this->sale))->toBe($before)
        ->and($this->shift->refresh()->closing_snapshot)->toBeNull();
    $fresh = reviewShiftCount($this->shift, '50.00', pos: $pos)->assertJsonPath('data.exact.expected_closing', '50.00');
    expect($fresh->json('data.qr_receipts') ?? [])->toBeArray()->toBeEmpty();
    $closed = patchJson($close, array_replace($payload, ['review_token' => $fresh->json('data.review_token')]), $headers)->assertOk();
    $closed->assertJsonPath($pos ? 'shift.status' : 'data.status', 'closed');
    $snapshot = $this->shift->refresh()->closing_snapshot;
    expect(data_get($snapshot, 'confirmed_qr_receipts'))->toBeArray()->toBeEmpty();
})->with(['Admin' => [false], 'POS' => [true]]);
