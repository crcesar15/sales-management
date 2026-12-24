<?php

declare(strict_types=1);

/** @pest-property \App\Models\Store $store
 * @pest-property \App\Models\User $cashier
 * @pest-property \App\Models\CashRegisterShift $shift
 * @pest-property \App\Models\ProductVariant $variant
 * @pest-property \App\Models\Batch $batch
 */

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
use App\Models\SalesOrderItem;
use App\Models\Store;
use App\Models\User;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function (): void {
    $this->withoutVite();
    $this->store = Store::factory()->create(['status' => 'active']);
    $this->cashier = User::factory()->create()->givePermissionTo(Grant::POS_ACCESS);
    $this->cashier->stores()->attach($this->store);
    $this->shift = CashRegisterShift::factory()->for($this->cashier, 'cashier')->create([
        'cash_register_id' => CashRegister::factory()->for($this->store), 'opening_balance' => '0.00',
    ]);
    $this->variant = ProductVariant::factory()->for(Product::factory())->create(['price' => '25.00']);
    $this->batch = Batch::factory()->for($this->variant)->for($this->store)->create([
        'expiry_date' => null, 'initial_quantity' => 10, 'remaining_quantity' => 10, 'sold_quantity' => 0, 'status' => 'active',
    ]);
});

it('records POS origin from the original checkout and preserves it through a paid handover or own discard', function (bool $complete): void {
    $foreignStore = Store::factory()->create(['status' => 'active']);
    $foreignShift = CashRegisterShift::factory()->create(['cash_register_id' => CashRegister::factory()->for($foreignStore)]);
    $payload = posOriginPayload($this->variant) + [
        'origin' => 'administration', 'cash_register_shift_id' => $foreignShift->id, 'store_id' => $foreignStore->id,
    ];
    $this->actingAs($this->cashier)->post(route('pos.sales.store'), $payload)
        ->assertRedirect(route('pos'))->assertSessionHasNoErrors();
    $order = SalesOrder::query()->sole();
    $savedOrigin = $order->getRawOriginal('origin');
    $edit = route('pos.sales.edit', $order);
    $this->get($edit)->assertOk()->assertInertia(fn (Assert $page) => $page->where('draft.id', $order->id));
    $this->put(route('pos.sales.update', $order), $payload)->assertRedirect(route('pos'))->assertSessionHasNoErrors();
    $editedOrigin = $order->refresh()->getRawOriginal('origin');

    if ($complete) {
        $this->get(route('pos.sales.payment', $order))->assertOk()->assertInertia(fn (Assert $page) => $page->where('order.id', $order->id));
        $preview = $this->postJson(route('api.v1.pos.sales.handover-preview', $order))->assertOk()
            ->assertJsonPath('data.allocations.0.batch_id', $this->batch->id)->assertJsonPath('data.allocations.0.quantity', 2);
        $payment = ['handover_token' => $preview->json('data.token'), 'payment_mode' => 'cash'];
        $this->from(route('pos.sales.payment', $order))->post(route('pos.sales.complete', $order), $payment + ['cash_received' => '49.00'])
            ->assertRedirect(route('pos.sales.payment', $order))->assertSessionHasErrors(['payment' => 'Cash received must cover the sale total.']);
        expect($order->refresh()->status)->toBe(SalesOrderStatus::DRAFT)
            ->and($order->payments()->count())->toBe(0)
            ->and($order->items()->sole()->stockAllocations()->count())->toBe(0)
            ->and($this->batch->refresh()->remaining_quantity)->toBe(10);

        $this->post(route('pos.sales.complete', $order), $payment + ['cash_received' => '50.00'])
            ->assertRedirect(route('pos.sales.completed'))->assertSessionHas('success', 'Sale completed successfully.');
        $receipt = $order->payments()->sole();
        expect($order->refresh()->status)->toBe(SalesOrderStatus::COMPLETED)
            ->and($order->payment_status)->toBe(SalesOrderPaymentStatus::PAID)
            ->and($order->fulfilled_by)->toBe($this->cashier->id)
            ->and($receipt->user_id)->toBe($this->cashier->id)
            ->and($receipt->cash_register_shift_id)->toBe($this->shift->id)
            ->and($receipt->amount)->toBe('50.00')
            ->and($order->items()->sole()->stockAllocations()->sole()->quantity)->toBe(2)
            ->and($this->batch->refresh()->remaining_quantity)->toBe(8);
    } else {
        $this->delete(route('pos.sales.discard', $order))->assertRedirect(route('pos'))
            ->assertSessionHas('success', 'Sale draft discarded.');
        expect($order->refresh()->status)->toBe(SalesOrderStatus::CANCELLED)
            ->and($order->cancellation_reason)->toBe('Discarded at POS checkout.')
            ->and($order->payments()->count())->toBe(0)
            ->and($order->items()->sole()->stockAllocations()->count())->toBe(0)
            ->and($this->batch->refresh()->remaining_quantity)->toBe(10);
    }

    expect($order->receivableEntries()->count())->toBe(0)
        ->and($order->user_id)->toBe($this->cashier->id)
        ->and($order->store_id)->toBe($this->store->id)
        ->and($order->cash_register_shift_id)->toBe($this->shift->id)
        ->and([$savedOrigin, $editedOrigin, $order->getRawOriginal('origin')])->toBe(['pos', 'pos', 'pos']);
})->with(['full payment and handover' => [true], 'own draft discard' => [false]]);

it('does not let a colleague or the original cashier on a closed or replacement shift continue a POS draft', function (string $mode): void {
    $payload = posOriginPayload($this->variant);
    $this->actingAs($this->cashier)->post(route('pos.sales.store'), $payload)->assertRedirect(route('pos'));
    $order = SalesOrder::query()->sole();
    $actor = $this->cashier;
    if ($mode === 'peer') {
        $actor = User::factory()->create()->givePermissionTo(Grant::POS_ACCESS, Grant::SALES_VIEW_ALL);
        $actor->stores()->attach($this->store);
    } else {
        $this->shift->update(['status' => CashRegisterShiftStatus::CLOSED, 'closed_at' => now()]);
    }
    if ($mode !== 'closed') {
        CashRegisterShift::factory()->for($actor, 'cashier')->create(['cash_register_id' => CashRegister::factory()->for($this->store)]);
    }
    $actor->givePermissionTo(Grant::SALES_VIEW, Grant::SALES_MANAGE);
    $before = $order->refresh()->getRawOriginal();
    $line = $order->items()->sole();
    $stock = $this->batch->refresh()->getRawOriginal();
    $shift = $this->shift->refresh()->getRawOriginal();
    $message = $mode === 'closed' ? 'No open POS shift was found for this cashier.' : 'This POS draft is not available for the current shift.';

    $this->actingAs($actor)->get(route('pos.sales.show', $order))->assertOk()->assertInertia(fn (Assert $page) => $page->where('order.id', $order->id));
    $this->get(route('pos.sales.edit', $order))->assertRedirect(route('pos'))->assertSessionHas('error', $message);
    $this->get(route('pos.sales.payment', $order))->assertRedirect(route('pos'))->assertSessionHas('error', $message);
    $changed = $payload;
    $changed['items'][0]['quantity'] = 3;
    $this->putJson(route('pos.sales.update', $order), $changed)->assertUnprocessable()->assertJsonValidationErrors(['checkout' => $message]);
    $this->postJson(route('pos.sales.complete', $order), ['handover_token' => (string) Str::uuid(), 'payment_mode' => 'cash', 'cash_received' => '50.00'])
        ->assertUnprocessable()->assertJsonValidationErrors(['payment' => $message]);
    $this->deleteJson(route('pos.sales.discard', $order))->assertUnprocessable()->assertJsonValidationErrors(['checkout' => $message]);
    $this->postJson(route('api.v1.pos.sales.handover-preview', $order))->assertUnprocessable()->assertExactJson(['message' => $message]);
    $this->get(route('sales-orders.show', $order))->assertOk()->assertInertia(fn (Assert $page) => $page->where('order.id', $order->id));
    $this->getJson(route('sales-orders.edit', $order))->assertForbidden()->assertJsonMissingPath('props.order');
    $this->putJson(route('sales-orders.update', $order), $changed)->assertForbidden();
    $this->patchJson(route('sales-orders.validate', $order))->assertForbidden();
    $this->patchJson(route('sales-orders.cancel', $order), ['reason' => 'Synthetic takeover attempt'])->assertForbidden();
    $this->getJson(route('api.v1.sales-orders.handover-preview', $order))->assertForbidden()->assertJsonMissingPath('data');

    expect($order->refresh()->getRawOriginal())->toBe($before)
        ->and($order->items()->sole()->getRawOriginal())->toBe($line->getRawOriginal())
        ->and($order->payments()->count())->toBe(0)
        ->and($order->receivableEntries()->count())->toBe(0)
        ->and($line->stockAllocations()->count())->toBe(0)
        ->and($this->batch->refresh()->getRawOriginal())->toBe($stock)
        ->and($this->shift->refresh()->getRawOriginal())->toBe($shift);
})->with(['peer', 'closed', 'replacement']);

it('does not convert its own named POS draft into Administration credit', function (): void {
    $buyer = Customer::factory()->create();
    $this->cashier->givePermissionTo(Grant::SALES_VIEW, Grant::SALES_MANAGE);
    $this->actingAs($this->cashier)->post(route('pos.sales.store'), posOriginPayload($this->variant, $buyer))
        ->assertRedirect(route('pos'));
    $order = SalesOrder::query()->sole();
    $before = $order->getRawOriginal();
    $preview = $this->postJson(route('api.v1.pos.sales.handover-preview', $order))->assertOk();

    $this->patchJson(route('sales-orders.validate', $order))->assertForbidden();
    $paymentPage = route('pos.sales.payment', $order);
    $this->from($paymentPage)->patch(route('sales-orders.fulfill', $order), ['handover_token' => $preview->json('data.token')])
        ->assertRedirect($paymentPage)->assertSessionHasErrors(['fulfillment' => 'The handover list is no longer available. Generate a new list.']);
    expect($order->refresh()->getRawOriginal())->toBe($before)
        ->and($order->payments()->count())->toBe(0)
        ->and($order->receivableEntries()->count())->toBe(0)
        ->and($order->items()->sole()->stockAllocations()->count())->toBe(0)
        ->and($this->batch->refresh()->remaining_quantity)->toBe(10);
});

it('keeps a historical shift-linked sale consultable but not resumable or discardable', function (string $surface): void {
    $order = SalesOrder::factory()->for($this->cashier)->for($this->store)->create([
        'cash_register_shift_id' => $this->shift->id, 'tax_rate_snapshot' => '0', 'monetary_precision' => 2,
    ]);
    $line = SalesOrderItem::factory()->for($order)->for($this->variant)->create(['quantity' => 2]);
    $before = $order->refresh()->getRawOriginal();
    $lineBefore = $line->refresh()->getRawOriginal();
    $stock = $this->batch->refresh()->getRawOriginal();
    $shift = $this->shift->refresh()->getRawOriginal();
    $this->cashier->givePermissionTo(Grant::SALES_VIEW, Grant::SALES_MANAGE);
    $this->actingAs($this->cashier)->get(route('pos.sales.show', $order))->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('order.id', $order->id));

    $changed = posOriginPayload($this->variant);
    $changed['items'][0]['quantity'] = 3;
    match ($surface) {
        'edit' => $this->get(route('pos.sales.edit', $order))->assertRedirect(route('pos'))->assertSessionHas('error'),
        'payment' => $this->get(route('pos.sales.payment', $order))->assertRedirect(route('pos'))->assertSessionHas('error'),
        'update' => $this->putJson(route('pos.sales.update', $order), $changed)->assertUnprocessable()->assertJsonValidationErrors('checkout'),
        'preview' => $this->postJson(route('api.v1.pos.sales.handover-preview', $order))->assertUnprocessable()->assertJsonMissingPath('data'),
        'discard' => $this->deleteJson(route('pos.sales.discard', $order))->assertUnprocessable()->assertJsonValidationErrors('checkout'),
        'bulk discard' => $this->deleteJson(route('api.v1.pos.session.shift.drafts.discard'))->assertOk()->assertExactJson(['discarded_count' => 0]),
        'Administration' => $this->getJson(route('sales-orders.edit', $order))->assertForbidden()->assertJsonMissingPath('props.order'),
        default => throw new LogicException('Unknown historical POS surface: ' . $surface),
    };
    expect($order->refresh()->getRawOriginal())->toBe($before)
        ->and($order->getRawOriginal('origin'))->toBeNull()
        ->and($order->items()->sole()->getRawOriginal())->toBe($lineBefore)
        ->and($order->payments()->count())->toBe(0)
        ->and($order->receivableEntries()->count())->toBe(0)
        ->and($line->stockAllocations()->count())->toBe(0)
        ->and($this->batch->refresh()->getRawOriginal())->toBe($stock)
        ->and($this->shift->refresh()->getRawOriginal())->toBe($shift);
})->with(['edit', 'payment', 'update', 'preview', 'discard', 'bulk discard', 'Administration']);

it('still blocks shift close on a linked historical draft without classifying or resolving it', function (): void {
    $order = SalesOrder::factory()->for($this->cashier)->for($this->store)->create(['cash_register_shift_id' => $this->shift->id]);
    $before = $order->refresh()->getRawOriginal();
    $shift = $this->shift->refresh()->getRawOriginal();
    $this->cashier->givePermissionTo(Grant::SHIFTS_CLOSE);
    $this->actingAs($this->cashier);
    $review = reviewShiftCount($this->shift, '0.00', pos: true)->assertJsonPath('data.open_drafts_count', 1);

    $this->patchJson(route('api.v1.pos.session.shift.close'), [
        'closing_balance' => '0.00', 'review_token' => $review->json('data.review_token'),
    ])->assertUnprocessable()->assertExactJson(['message' => 'Complete or discard the active POS sale before closing this shift.']);
    expect($this->shift->refresh()->getRawOriginal())->toBe($shift)
        ->and($order->refresh()->getRawOriginal())->toBe($before)
        ->and($order->getRawOriginal('origin'))->toBeNull()
        ->and($order->payments()->count())->toBe(0);
});

/** @return array{intent: string, customer_id: int|null, is_walk_in: bool, discount_type: string, discount_value: string, items: list<array{product_variant_id: int, quantity: int, unit_price: string}>} */
function posOriginPayload(ProductVariant $variant, ?Customer $customer = null): array
{
    return [
        'intent' => 'save', 'customer_id' => $customer?->id, 'is_walk_in' => $customer === null,
        'discount_type' => 'flat', 'discount_value' => '0',
        'items' => [['product_variant_id' => $variant->id, 'quantity' => 2, 'unit_price' => '25.00']],
    ];
}
