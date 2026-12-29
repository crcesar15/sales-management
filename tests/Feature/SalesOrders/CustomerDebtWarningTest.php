<?php

declare(strict_types=1);

use App\Enums\CashRegisterShiftStatus;
use App\Enums\PermissionsEnum as Grant;
use App\Enums\SalesOrderOrigin;
use App\Enums\SalesOrderPaymentStatus;
use App\Enums\SalesOrderStatus;
use App\Models\Batch;
use App\Models\CashRegister;
use App\Models\CashRegisterShift;
use App\Models\Customer;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\ReceiptReassignment;
use App\Models\SalesOrder;
use App\Models\SalesOrderPayment;
use App\Models\Store;
use App\Models\User;
use Carbon\CarbonImmutable;
use Inertia\Testing\AssertableInertia as Assert;

/** @pest-property Store $sellingStore
 * @pest-property Store $foreignStore
 * @pest-property Customer $buyer
 * @pest-property User $seller
 * @pest-property CashRegisterShift $sellingShift
 * @pest-property ProductVariant $variant
 */
beforeEach(function (): void {
    $this->withoutVite();
    $this->travelTo(CarbonImmutable::parse('2026-06-16T12:30:00Z'));
    $this->sellingStore = Store::factory()->create(['status' => 'active']);
    $this->foreignStore = Store::factory()->create(['status' => 'active']);
    $this->buyer = Customer::factory()->create(['status' => 'active']);
    $this->seller = User::factory()->create()->givePermissionTo(Grant::SALES_CREATE, Grant::SALES_VIEW, Grant::SALES_VIEW_ALL,
        Grant::SALES_MANAGE, Grant::POS_ACCESS, Grant::CUSTOMERS_VIEW);
    $this->seller->stores()->attach($this->sellingStore);
    $this->sellingShift = CashRegisterShift::factory()->for(CashRegister::factory()->for($this->sellingStore), 'register')
        ->for($this->seller, 'cashier')->create();
    $this->variant = ProductVariant::factory()->for(Product::factory()->state(['status' => 'active']))->create(['status' => 'active', 'price' => '2.00']);
    Batch::factory()->for($this->sellingStore)->create([
        'product_variant_id' => $this->variant->id, 'expiry_date' => now()->addMonth(), 'status' => 'active',
        'initial_quantity' => 10, 'remaining_quantity' => 10, 'sold_quantity' => 0,
    ]);
    $this->actingAs($this->seller);
});

it('warns with exact company-wide delivered debt after receipt corrections without disclosing sale details or blocking a new sale', function (string $channel): void {
    $corrector = User::factory()->create()->givePermissionTo(Grant::SALES_VIEW, Grant::SALES_MANAGE, Grant::SALES_CORRECT_RECEIPT, Grant::SHIFTS_VIEW);
    $corrector->stores()->attach($this->foreignStore);
    $closed = CashRegisterShift::factory()->for(CashRegister::factory()->for($this->foreignStore), 'register')->for($corrector, 'cashier')->create([
        'status' => CashRegisterShiftStatus::CLOSED,
        'opened_at' => now()->subHours(3), 'closed_at' => now()->subHour(),
    ]);
    $foreign = SalesOrder::factory()->for($this->foreignStore)->for($corrector, 'user')->for($this->buyer)->state([
        'origin' => SalesOrderOrigin::ADMINISTRATION,
        'status' => SalesOrderStatus::FULFILLED, 'fulfilled_at' => now()->subHours(4),
    ]);
    $source = $foreign->create(['total' => '10.125', 'status' => SalesOrderStatus::COMPLETED, 'payment_status' => SalesOrderPaymentStatus::PAID]);
    $advanceTarget = $foreign->create(['total' => '10.125', 'status' => SalesOrderStatus::VALIDATED, 'fulfilled_at' => null]);
    $advanceSource = $foreign->create(['total' => '7.00', 'status' => SalesOrderStatus::VALIDATED, 'fulfilled_at' => null, 'payment_status' => SalesOrderPaymentStatus::PARTIALLY_PAID]);
    $deliveredTarget = $foreign->create(['total' => '6.123456', 'notes' => 'Foreign debt detail must not be disclosed']);
    $foreign->create(['total' => '999.00', 'status' => SalesOrderStatus::CANCELLED]);
    $foreign->create(['total' => '999.00', 'fulfilled_at' => null]);
    $foreignDraft = $foreign->create(['total' => '999.00', 'status' => SalesOrderStatus::DRAFT, 'fulfilled_at' => null]);
    $otherBuyer = Customer::factory()->create(['status' => 'active']);
    $foreign->create(['total' => '999.00', 'customer_id' => Customer::factory()->create()->id]);
    SalesOrder::factory()->for($this->sellingStore)->for($this->seller, 'user')->for($this->buyer)->create([
        'total' => '1.000001', 'status' => SalesOrderStatus::FULFILLED, 'fulfilled_at' => now()->subHour(),
    ]);
    $receipts = SalesOrderPayment::factory()->for($corrector, 'user')->for($closed, 'cashRegisterShift')->state([
        'receiving_store_id' => $this->foreignStore->id, 'payment_method' => 'cash', 'monetary_precision' => 2,
        'excess_amount' => '0.00', 'effective_at' => now()->subHours(2), 'effective_business_date' => '2026-06-16',
    ]);
    $settlement = $receipts->for($source)->create(['amount' => '10.125', 'received_amount' => '10.13', 'settlement_rounding' => '0.005']);
    $plain = $receipts->for($advanceSource)->create(['amount' => '4.00', 'received_amount' => '4.00', 'settlement_rounding' => '0.00']);

    $warning = fn (Customer $buyer): string => route('api.v1.sales-orders.customer-debt', [
        'channel' => $channel, 'customer_id' => $buyer->id,
        ...($channel === 'administration' ? ['store_id' => $this->sellingStore->id] : []),
    ]);
    $this->getJson($warning($this->buyer))->assertOk()->assertExactJson(['data' => ['outstanding_balance' => '7.123457']]);
    $this->actingAs($corrector);
    foreach ([[$source, $settlement, $advanceTarget], [$advanceSource, $plain, $deliveredTarget]] as [$from, $receipt, $to]) {
        ReceiptReassignment::query()->create([
            'receipt_id' => $receipt->id, 'source_sales_order_id' => $from->id,
            'target_sales_order_id' => $to->id, 'actor_id' => $corrector->id,
            'reason' => 'Applied to the wrong sale.',
        ]);
    }
    $this->actingAs($this->seller)->getJson($warning($this->buyer))->assertOk()
        ->assertExactJson(['data' => ['outstanding_balance' => '13.248457']]);
    $this->getJson($warning($otherBuyer))->assertOk()->assertExactJson(['data' => ['outstanding_balance' => '0.00']]);
    $this->getJson(route('sales-orders.show', $source))->assertForbidden();
    $this->getJson(route('pos.sales.show', $source))->assertNotFound();
    $this->getJson(route('api.v1.sales-orders.variants.search', [
        'sales_order_id' => $foreignDraft->id, 'filter' => $this->variant->identifier,
    ]))->assertForbidden()->assertJsonMissingPath('data');
    $this->postJson(route('sales-orders.pay', $source), ['payments' => [['payment_method' => 'qr', 'amount' => '1.00']]])->assertForbidden();
    expect($source->payments()->count())->toBe(1);
    $this->seller->givePermissionTo(Grant::ACTIVITY_LOGS_VIEW);
    $this->get(route('activity-logs', ['filter' => 'sales_receipt_correction']))->assertOk()->assertInertia(fn (Assert $page) => $page
        ->has('activityLogs.data', 2)
        ->missing('activityLogs.data.0.properties.source_sales_order_id')
        ->missing('activityLogs.data.0.properties.target_sales_order_id')
        ->missing('activityLogs.data.1.properties.source_sales_order_id')
        ->missing('activityLogs.data.1.properties.target_sales_order_id'));

    $draft = [
        'customer_id' => $this->buyer->id, 'is_walk_in' => false, 'discount_type' => 'flat', 'discount_value' => '0',
        'items' => [['product_variant_id' => $this->variant->id, 'quantity' => 1, 'unit_price' => '2.00']],
    ];
    if ($channel === 'administration') {
        $this->post(route('sales-orders.store'), $draft + ['store_id' => $this->sellingStore->id])
            ->assertRedirect()->assertSessionHasNoErrors();
        $sale = SalesOrder::query()->whereBelongsTo($this->seller, 'user')->where('status', SalesOrderStatus::DRAFT)->sole();
        $this->put(route('sales-orders.update', $sale), $draft)->assertRedirect()->assertSessionHasNoErrors();
        $this->patch(route('sales-orders.validate', $sale))->assertRedirect(route('sales-orders.edit', $sale))->assertSessionHasNoErrors();
        $token = $this->getJson(route('api.v1.sales-orders.handover-preview', $sale))->assertOk()->json('data.token');
        $this->patch(route('sales-orders.fulfill', $sale), ['handover_token' => $token])
            ->assertRedirect(route('sales-orders.show', $sale))->assertSessionHasNoErrors();
        expect($sale->refresh()->status)->toBe(SalesOrderStatus::FULFILLED)
            ->and($sale->payments()->count())->toBe(0);
    } else {
        $this->post(route('pos.sales.store'), $draft + ['intent' => 'payment'])->assertRedirect()->assertSessionHasNoErrors();
        $sale = SalesOrder::query()->whereBelongsTo($this->seller, 'user')->where('status', SalesOrderStatus::DRAFT)->sole();
        $token = $this->postJson(route('api.v1.pos.sales.handover-preview', $sale))->assertOk()->json('data.token');
        $this->post(route('pos.sales.complete', $sale), ['handover_token' => $token, 'payment_mode' => 'qr', 'qr_amount' => '2.00', 'qr_confirmed' => true])
            ->assertRedirect(route('pos.sales.completed'))->assertSessionHasNoErrors();
        expect($sale->refresh()->status)->toBe(SalesOrderStatus::COMPLETED)
            ->and($sale->payments()->sole()->cash_register_shift_id)->toBe($this->sellingShift->id);
    }
    expect($sale->customer_id)->toBe($this->buyer->id);
})->with(['administration', 'pos']);

it('enforces current channel grant, store and account authority on the aggregate', function (string $channel, string $revocation): void {
    $query = ['channel' => $channel, 'customer_id' => $this->buyer->id];
    if ($channel === 'administration') {
        $this->getJson(route('api.v1.sales-orders.customer-debt', $query + ['store_id' => $this->foreignStore->id]))->assertForbidden();
        $this->getJson(route('api.v1.sales-orders.customer-debt', $query))->assertUnprocessable()->assertJsonValidationErrors('store_id');
        $query['store_id'] = $this->sellingStore->id;
    }
    $url = route('api.v1.sales-orders.customer-debt', $query);
    $this->getJson($url)->assertOk()->assertExactJson(['data' => ['outstanding_balance' => '0.00']]);
    match ($revocation) {
        'permission' => $this->seller->revokePermissionTo($channel === 'administration' ? Grant::SALES_CREATE : Grant::POS_ACCESS),
        'store' => $this->seller->stores()->detach($this->sellingStore),
        'account' => $this->seller->update(['status' => 'inactive']),
        default => throw new LogicException('Unexpected warning access dataset: ' . $revocation),
    };
    if ($revocation === 'account') {
        $this->getJson($url)->assertUnauthorized();
    } else {
        $this->getJson($url)->assertForbidden();
    }
})->with(['administration', 'pos'])->with(['permission', 'store', 'account']);
