<?php

declare(strict_types=1);

use App\Enums\PermissionsEnum as Grant;
use App\Enums\SalesOrderStatus;
use App\Models\CashRegister;
use App\Models\CashRegisterShift;
use App\Models\Customer;
use App\Models\SalesOrder;
use App\Models\Store;
use App\Models\User;
use Carbon\CarbonImmutable;
use Database\Seeders\SettingsSeeder;
use Inertia\Testing\AssertableInertia as Assert;

/** @pest-property User $collector
 * @pest-property User $corrector
 * @pest-property CashRegisterShift $shift
 * @pest-property SalesOrder $source
 * @pest-property SalesOrder $destination
 * @pest-property int $partialReceiptId
 * @pest-property int $settlementReceiptId
 */
beforeEach(function (): void {
    $this->withoutVite();
    $this->travelTo(CarbonImmutable::parse('2026-06-16T03:10:00Z'));
    $this->seed(SettingsSeeder::class);
    $store = Store::factory()->create(['status' => 'active']);
    $register = CashRegister::factory()->for($store)->create();
    $this->collector = User::factory()->create()->givePermissionTo(
        Grant::POS_ACCESS, Grant::SALES_VIEW, Grant::SALES_MANAGE, Grant::SALES_CORRECT_RECEIPT,
        Grant::SHIFTS_VIEW, Grant::SHIFTS_OPEN, Grant::SHIFTS_CLOSE,
    );
    $this->corrector = User::factory()->create()->givePermissionTo(
        Grant::SALES_VIEW, Grant::SALES_VIEW_ALL, Grant::SALES_MANAGE, Grant::SALES_CORRECT_RECEIPT,
        Grant::SHIFTS_VIEW, Grant::SHIFTS_VIEW_ALL,
    );
    $this->collector->stores()->attach($store);
    $this->corrector->stores()->attach($store);
    $sale = SalesOrder::factory()->for($store)->for(Customer::factory()->create())->for($this->collector, 'user')->state([
        'status' => SalesOrderStatus::FULFILLED,
        'fulfilled_at' => '2026-06-16 03:15:00',
    ]);
    $this->source = $sale->create(['sub_total' => '14.125', 'total' => '14.125']);
    $this->destination = $sale->create(['sub_total' => '10.125', 'total' => '10.125']);

    $this->actingAs($this->collector)->post(route('shifts.open'), ['cash_register_id' => $register->id, 'opening_balance' => '100.00'])
        ->assertRedirect(route('shifts'))->assertSessionHasNoErrors();
    $this->shift = $register->currentShift()->firstOrFail();
    $this->travelTo(CarbonImmutable::parse('2026-06-16T03:20:00Z'));
    $this->post(route('sales-orders.pay', $this->source), ['payments' => [['payment_method' => 'cash', 'amount' => '4.00']]])
        ->assertRedirect(route('sales-orders.edit', $this->source))->assertSessionHasNoErrors();
    $this->partialReceiptId = $this->source->payments()->sole()->id;

    $this->travelTo(CarbonImmutable::parse('2026-06-16T03:30:00Z'));
    $this->post(route('sales-orders.pay', $this->source), ['payments' => [['payment_method' => 'cash', 'amount' => '10.13']]])
        ->assertRedirect(route('sales-orders.show', $this->source))->assertSessionHasNoErrors();
    $this->settlementReceiptId = $this->source->payments()->whereKeyNot($this->partialReceiptId)->sole()->id;

    $this->travelTo(CarbonImmutable::parse('2026-06-16T03:40:00Z'));
    $review = reviewShiftCount($this->shift, '114.13');
    $this->patch(route('shifts.close', $this->shift), ['closing_balance' => '114.13', 'review_token' => $review->json('data.review_token')])
        ->assertRedirect(route('shifts'))->assertSessionHasNoErrors();
    $this->travelTo(CarbonImmutable::parse('2026-06-16T04:10:00Z'));
});

it('offers only scoped same-customer targets that accept each receipt without changing original rounding', function (): void {
    $sale = SalesOrder::factory()->state([
        'customer_id' => $this->source->customer_id,
        'user_id' => $this->collector->id,
        'store_id' => $this->source->store_id,
        'status' => SalesOrderStatus::FULFILLED,
    ]);
    $small = $sale->create(['sub_total' => '4.00', 'total' => '4.00']);
    $larger = $sale->create(['sub_total' => '12.00', 'total' => '12.00']);
    $peer = $sale->create(['user_id' => $this->corrector->id, 'sub_total' => '10.125', 'total' => '10.125']);
    $sale->create(['sub_total' => '3.99', 'total' => '3.99']);
    $sale->create(['customer_id' => Customer::factory()->create()->id, 'sub_total' => '10.125', 'total' => '10.125']);
    $sale->create(['customer_id' => null, 'sub_total' => '10.125', 'total' => '10.125']);
    $sale->create(['store_id' => Store::factory()->create(['status' => 'active'])->id, 'sub_total' => '10.125', 'total' => '10.125']);
    $sale->create(['status' => SalesOrderStatus::CANCELLED, 'sub_total' => '10.125', 'total' => '10.125']);

    $url = route('sales-orders.show', $this->source);
    $this->actingAs($this->corrector)->get($url)->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('SalesOrders/Show/Index')
        ->where('receipt_reassignment_targets', [
            ['receipt_id' => $this->partialReceiptId, 'targets' => [
                ['id' => $this->destination->id, 'exact_outstanding_balance' => '10.125'],
                ['id' => $small->id, 'exact_outstanding_balance' => '4.00'],
                ['id' => $larger->id, 'exact_outstanding_balance' => '12.00'],
                ['id' => $peer->id, 'exact_outstanding_balance' => '10.125'],
            ]],
            ['receipt_id' => $this->settlementReceiptId, 'targets' => [
                ['id' => $this->destination->id, 'exact_outstanding_balance' => '10.125'],
                ['id' => $peer->id, 'exact_outstanding_balance' => '10.125'],
            ]],
        ]));
    $this->actingAs($this->collector)->get($url)->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('receipt_reassignment_targets', [
            ['receipt_id' => $this->partialReceiptId, 'targets' => [
                ['id' => $this->destination->id, 'exact_outstanding_balance' => '10.125'],
                ['id' => $small->id, 'exact_outstanding_balance' => '4.00'],
                ['id' => $larger->id, 'exact_outstanding_balance' => '12.00'],
            ]],
            ['receipt_id' => $this->settlementReceiptId, 'targets' => [
                ['id' => $this->destination->id, 'exact_outstanding_balance' => '10.125'],
            ]],
        ]));
});

it('does not disclose correction options without the correction grant or receipt scope', function (Grant $withheld): void {
    $this->corrector->revokePermissionTo($withheld);

    $this->actingAs($this->corrector)->get(route('sales-orders.show', $this->source))->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('reassignable_receipt_ids', [])
        ->where('receipt_reassignment_targets', []));
})->with([Grant::SALES_CORRECT_RECEIPT, Grant::SHIFTS_VIEW_ALL]);

it('does not return sale or target options to an actor without source access', function (): void {
    $this->corrector->revokePermissionTo(Grant::SALES_VIEW_ALL);
    $this->actingAs($this->corrector);

    $this->getJson(route('sales-orders.show', $this->source))->assertForbidden();
});

it('reports the exact active application total on POS sale detail after reassignment', function (bool $incoming, int $receiptCount, string $outstanding, string $applied): void {
    $sourceDetail = route('sales-orders.show', $this->source);
    $this->actingAs($this->corrector)->from($sourceDetail)->post(route('sales-orders.receipts.reassign', [$this->source, $this->settlementReceiptId]), [
        'target_sales_order_id' => $this->destination->id, 'reason' => 'Applied to the wrong sale.',
    ])->assertRedirect($sourceDetail)->assertSessionHasNoErrors();

    $url = route('pos.sales.show', $incoming ? $this->destination : $this->source);
    $this->actingAs($this->collector)->get($url)->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('Pos/Sales/Show/Index')->has('order.payments', $receiptCount)
        ->where('order.exact.outstanding_balance', $outstanding)->where('order.exact.applied_amount', $applied));
})->with([
    'outgoing' => [false, 2, '10.125', '4.00'],
    'incoming' => [true, 0, '0.00', '10.125'],
]);

it('carries original receipt context in the linked correction history', function (bool $shift): void {
    $sourceDetail = route('sales-orders.show', $this->source);
    $this->actingAs($this->corrector)->from($sourceDetail)->post(route('sales-orders.receipts.reassign', [$this->source, $this->settlementReceiptId]), [
        'target_sales_order_id' => $this->destination->id, 'reason' => 'Applied to the wrong sale.',
    ])->assertRedirect($sourceDetail)->assertSessionHasNoErrors();

    $history = fn (Assert $entry) => $entry
        ->where('receipt_id', $this->settlementReceiptId)
        ->where('actor_id', $this->corrector->id)
        ->where('registered_at', '2026-06-16T04:10:00.000000Z')
        ->where('receipt.collector_id', $this->collector->id)
        ->where('receipt.effective_business_date', '2026-06-15')
        ->where('receipt.registered_at', '2026-06-16T03:30:00.000000Z')
        ->where('receipt.effective_at', '2026-06-16T03:30:00.000000Z')->etc();
    if ($shift) {
        $this->get(route('shifts.show', $this->shift))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('shift.closed_at', '2026-06-16T03:40:00.000000Z')
            ->has('receipt_corrections', 1, $history));
    } else {
        $this->get(route('sales-orders.show', $this->destination))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->has('order.payments', 0)->has('order.receipt_corrections', 1, $history));
    }
})->with(['closed shift' => [true], 'destination sale' => [false]]);
