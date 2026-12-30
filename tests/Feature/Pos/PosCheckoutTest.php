<?php

declare(strict_types=1);

/** @pest-property \App\Models\Store $store
 * @pest-property \App\Models\User $cashier
 * @pest-property \App\Models\CashRegister $register
 * @pest-property \App\Models\CashRegisterShift $shift
 * @pest-property \App\Models\ProductVariant $variant
 * @pest-property \App\Models\Batch $batch
 * @pest-property \Closure(): array<string, mixed> $draftPayload
 * @pest-property \Closure(\App\Models\SalesOrder): string $handoverToken
 */

use App\Enums\CashRegisterShiftStatus;
use App\Enums\PermissionsEnum;
use App\Enums\SalesOrderPaymentStatus;
use App\Enums\SalesOrderStatus;
use App\Models\Batch;
use App\Models\CashRegister;
use App\Models\CashRegisterShift;
use App\Models\Customer;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\SalesOrder;
use App\Models\Setting;
use App\Models\Store;
use App\Models\User;
use App\Services\CashRegisterShiftService;
use App\Services\SalesOrderService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\ViewErrorBag;
use Inertia\Testing\AssertableInertia;

beforeEach(function (): void {
    $this->store = Store::factory()->create(['status' => 'active']);
    $this->cashier = User::factory()->create();
    $this->cashier->stores()->attach($this->store);
    $this->cashier->givePermissionTo(PermissionsEnum::POS_ACCESS->value);
    $this->register = CashRegister::factory()->create(['store_id' => $this->store]);
    $this->shift = CashRegisterShift::factory()->create([
        'cash_register_id' => $this->register,
        'user_id' => $this->cashier,
        'status' => CashRegisterShiftStatus::OPEN->value,
    ]);
    $this->variant = ProductVariant::factory()->create([
        'product_id' => Product::factory(),
        'price' => 100,
        'status' => 'active',
    ]);
    $this->batch = Batch::factory()->create([
        'product_variant_id' => $this->variant,
        'store_id' => $this->store,
        'expiry_date' => now()->addMonth()->toDateString(),
        'initial_quantity' => 10,
        'remaining_quantity' => 10,
        'sold_quantity' => 0,
        'status' => 'active',
    ]);
    Setting::factory()->create([
        'key' => 'tax_rate',
        'value' => '0',
        'name' => 'Tax Rate (%)',
        'group' => 'tax',
    ]);
    $this->draftPayload = fn (): array => [
        'intent' => 'payment',
        'customer_id' => null,
        'is_walk_in' => true,
        'discount_type' => 'flat',
        'discount_value' => 0,
        'items' => [[
            'product_variant_id' => $this->variant->id,
            'sale_unit_id' => null,
            'quantity' => 2,
        ]],
    ];
    $this->handoverToken = fn (SalesOrder $order): string => app(SalesOrderService::class)
        ->previewPosFulfillment($order, $this->cashier)['token'];
});

it('creates a durable POS draft from the active shift and server prices', function (): void {
    Setting::set('tax_rate', 10);

    $response = $this->actingAs($this->cashier)->post(route('pos.sales.store'), ($this->draftPayload)());

    $order = SalesOrder::query()->sole();
    $response->assertRedirect(route('pos.sales.payment', $order));
    expect($order->status)->toBe(SalesOrderStatus::DRAFT)
        ->and($order->payment_status)->toBe(SalesOrderPaymentStatus::PENDING)
        ->and($order->store_id)->toBe($this->store->id)
        ->and($order->cash_register_shift_id)->toBe($this->shift->id)
        ->and((float) $order->sub_total)->toBe(200.0)
        ->and((float) $order->tax_amount)->toBe(20.0)
        ->and((float) $order->total)->toBe(220.0)
        ->and((float) $order->items()->firstOrFail()->unit_price)->toBe(100.0);
});

it('persists a selected customer even when a stale walk-in flag is submitted', function (): void {
    $customer = Customer::factory()->create();
    $payload = ($this->draftPayload)();
    $payload['intent'] = 'save';
    $payload['customer_id'] = $customer->id;
    $payload['is_walk_in'] = true;

    $this->actingAs($this->cashier)->post(route('pos.sales.store'), $payload)->assertRedirect(route('pos'));

    expect(SalesOrder::query()->sole()->customer_id)->toBe($customer->id);
});

it('preserves an explicit POS walk-in change when customer ID is omitted', function (): void {
    $buyer = Customer::factory()->create();
    $payload = array_replace(($this->draftPayload)(), ['intent' => 'save', 'customer_id' => $buyer->id, 'is_walk_in' => false]);
    $this->actingAs($this->cashier)->post(route('pos.sales.store'), $payload)
        ->assertRedirect(route('pos'))->assertSessionHasNoErrors();
    $draft = SalesOrder::query()->sole();
    expect($draft->customer_id)->toBe($buyer->id);

    unset($payload['customer_id']);
    $payload['is_walk_in'] = true;
    $edit = route('pos.sales.edit', $draft);
    $this->from($edit)->put(route('pos.sales.update', $draft), $payload)
        ->assertRedirect(route('pos'))->assertSessionHasNoErrors();
    $this->assertDatabaseCount('sales_orders', 1);
    $this->assertDatabaseCount('sales_order_payments', 0);
    $this->assertDatabaseCount('customer_receivable_entries', 0);
    expect($draft->refresh()->customer_id)->toBeNull();
});

it('rejects a direct POS draft request using an archived buyer from a stale selection', function (): void {
    $buyer = Customer::factory()->create(['status' => 'active']);
    $archiver = User::factory()->create()->givePermissionTo(PermissionsEnum::CUSTOMERS_DELETE);
    $this->actingAs($archiver)->delete(route('customers.destroy', $buyer))
        ->assertRedirect(route('customers'))->assertSessionHasNoErrors();
    $this->assertDatabaseHas('customers', ['id' => $buyer->id]);

    $payload = array_replace(($this->draftPayload)(), ['customer_id' => $buyer->id, 'is_walk_in' => false]);
    $before = $this->batch->refresh()->getRawOriginal();
    $this->actingAs($this->cashier)->from(route('pos'))->post(route('pos.sales.store'), $payload)
        ->assertRedirect(route('pos'))
        ->assertSessionHas('errors', fn (ViewErrorBag $errors) => $errors->has('checkout') || $errors->has('customer_id'));
    $this->assertDatabaseCount('sales_orders', 0);
    $this->assertDatabaseCount('sales_order_items', 0);
    $this->assertDatabaseCount('sales_order_payments', 0);
    $this->assertDatabaseCount('customer_receivable_entries', 0);
    expect($this->batch->refresh()->getRawOriginal())->toBe($before);
});

it('rejects replacing the buyer on a POS draft with an archived buyer without modifying the draft', function (): void {
    $buyer = Customer::factory()->create(['status' => 'active']);
    $replacement = Customer::factory()->create(['status' => 'active']);
    $archiver = User::factory()->create()->givePermissionTo(PermissionsEnum::CUSTOMERS_DELETE);
    $this->actingAs($archiver)->delete(route('customers.destroy', $replacement))
        ->assertRedirect(route('customers'))->assertSessionHasNoErrors();
    $this->assertDatabaseHas('customers', ['id' => $replacement->id]);

    $payload = array_replace(($this->draftPayload)(), ['customer_id' => $buyer->id, 'is_walk_in' => false, 'intent' => 'save']);
    $this->actingAs($this->cashier)->post(route('pos.sales.store'), $payload)
        ->assertRedirect(route('pos'))->assertSessionHasNoErrors();
    $draft = SalesOrder::query()->sole();
    $before = $draft->getRawOriginal();
    $item = $draft->items()->sole()->getRawOriginal();
    $batch = $this->batch->refresh()->getRawOriginal();
    $payload['customer_id'] = $replacement->id;
    $payload['items'][0]['quantity'] = 3;
    $edit = route('pos.sales.edit', $draft);

    $this->from($edit)->put(route('pos.sales.update', $draft), $payload)->assertRedirect($edit)
        ->assertSessionHas('errors', fn (ViewErrorBag $errors) => $errors->has('checkout') || $errors->has('customer_id'));
    expect($draft->refresh()->getRawOriginal())->toBe($before)
        ->and($draft->items()->sole()->getRawOriginal())->toBe($item)
        ->and($this->batch->refresh()->getRawOriginal())->toBe($batch);
    $this->assertDatabaseCount('sales_orders', 1);
    $this->assertDatabaseCount('sales_order_payments', 0);
    $this->assertDatabaseCount('customer_receivable_entries', 0);
});

it('keeps the original archived buyer on a POS draft and completes it under the normal handover guard', function (): void {
    $buyer = Customer::factory()->create(['status' => 'active']);
    $payload = array_replace(($this->draftPayload)(), ['customer_id' => $buyer->id, 'is_walk_in' => false]);
    $this->actingAs($this->cashier)->post(route('pos.sales.store'), $payload)->assertRedirect()->assertSessionHasNoErrors();
    $draft = SalesOrder::query()->sole();
    $before = $draft->getRawOriginal();

    $archiver = User::factory()->create()->givePermissionTo(PermissionsEnum::CUSTOMERS_DELETE);
    $this->actingAs($archiver)->from(route('customers'))->delete(route('customers.destroy', $buyer))
        ->assertRedirect(route('customers'))->assertSessionHasNoErrors();
    $archived = DB::table('customers')->where('id', $buyer->id)->sole();
    expect($draft->refresh()->getRawOriginal())->toBe($before);
    $this->assertDatabaseCount('sales_order_payments', 0);

    $payload['items'][0]['quantity'] = 3;
    $payment = route('pos.sales.payment', $draft);
    $this->actingAs($this->cashier)->put(route('pos.sales.update', $draft), $payload)
        ->assertRedirect($payment)->assertSessionHasNoErrors();
    expect($draft->refresh()->customer_id)->toBe($buyer->id)
        ->and($draft->items()->sole()->quantity)->toBe(3)
        ->and($draft->total)->toBe('300.00');

    $complete = route('pos.sales.complete', $draft);
    $cash = ['payment_mode' => 'cash', 'cash_received' => '300.00'];
    $this->from($payment)->post($complete, $cash)->assertRedirect($payment)->assertSessionHasErrors('handover_token');
    expect($draft->refresh()->status)->toBe(SalesOrderStatus::DRAFT)
        ->and($this->batch->refresh()->remaining_quantity)->toBe(10);
    $this->assertDatabaseCount('sales_order_payments', 0);

    $token = $this->postJson(route('api.v1.pos.sales.handover-preview', $draft))->assertOk()->json('data.token');
    $this->post($complete, $cash + ['handover_token' => $token])
        ->assertRedirect(route('pos.sales.completed'))->assertSessionHasNoErrors();
    expect($draft->refresh()->customer_id)->toBe($buyer->id)
        ->and($draft->status)->toBe(SalesOrderStatus::COMPLETED)
        ->and($draft->payments()->sole()->amount)->toBe('300.00')
        ->and($draft->payments()->sole()->cash_register_shift_id)->toBe($this->shift->id)
        ->and($this->batch->refresh()->remaining_quantity)->toBe(7)
        ->and(DB::table('customers')->where('id', $buyer->id)->sole())->toEqual($archived);
});

it('uses a manually overridden unit price for POS drafts', function (): void {
    $payload = ($this->draftPayload)();
    $payload['items'][0]['unit_price'] = 90;

    $this->actingAs($this->cashier)->post(route('pos.sales.store'), $payload);

    $order = SalesOrder::query()->sole();
    expect((float) $order->sub_total)->toBe(180.0)
        ->and((float) $order->total)->toBe(180.0)
        ->and((float) $order->items()->sole()->unit_price)->toBe(90.0);
});

it('applies a fixed line discount once before the order discount and tax and restores it in a draft', function (): void {
    Setting::set('tax_rate', 10);
    $payload = ($this->draftPayload)();
    $payload['intent'] = 'save';
    $payload['discount_type'] = 'percentage';
    $payload['discount_value'] = 10;
    $payload['items'][0]['quantity'] = 3;
    $payload['items'][0]['line_discount'] = 5;

    $this->actingAs($this->cashier)->post(route('pos.sales.store'), $payload)->assertRedirect(route('pos'));
    $order = SalesOrder::query()->sole();
    expect((float) $order->items()->sole()->line_discount)->toBe(5.0)
        ->and((float) $order->items()->sole()->line_total)->toBe(295.0)
        ->and((float) $order->sub_total)->toBe(295.0)
        ->and((float) $order->discount)->toBe(29.5)
        ->and((float) $order->tax_amount)->toBe(26.55)
        ->and((float) $order->total)->toBe(292.05);

    $this->actingAs($this->cashier)->get(route('pos.sales.edit', $order))->assertInertia(
        fn (AssertableInertia $page) => $page->where('draft.items.0.line_discount', 5)->etc()
    );
});

it('rejects invalid line discount values and discounts above the server price', function (): void {
    $payload = ($this->draftPayload)();
    $payload['items'][0]['line_discount'] = -1;
    $this->actingAs($this->cashier)->postJson(route('pos.sales.store'), $payload)->assertInvalid('items.0.line_discount');
    $payload['items'][0]['line_discount'] = 1.234;
    $this->actingAs($this->cashier)->postJson(route('pos.sales.store'), $payload)->assertInvalid('items.0.line_discount');
    $payload['items'][0]['line_discount'] = 201;
    $this->actingAs($this->cashier)->post(route('pos.sales.store'), $payload)->assertSessionHasErrors('checkout');
    expect(SalesOrder::query()->count())->toBe(0);
});

it('preserves a discount when a draft update omits the line discount', function (): void {
    $payload = ($this->draftPayload)();
    $payload['intent'] = 'save';
    $payload['items'][0]['line_discount'] = 5;
    $this->actingAs($this->cashier)->post(route('pos.sales.store'), $payload);
    $order = SalesOrder::query()->sole();
    unset($payload['items'][0]['line_discount']);
    $this->actingAs($this->cashier)->put(route('pos.sales.update', $order), $payload)->assertSessionHasNoErrors();
    expect((float) $order->refresh()->items()->sole()->line_discount)->toBe(5.0)
        ->and((float) $order->refresh()->total)->toBe(195.0);
});

it('collects the discounted total when completing a sale', function (): void {
    $payload = ($this->draftPayload)();
    $payload['items'][0]['line_discount'] = 5;
    $payload['discount_type'] = 'flat';
    $payload['discount_value'] = 10;
    $this->actingAs($this->cashier)->post(route('pos.sales.store'), $payload);
    $order = SalesOrder::query()->sole();

    $this->actingAs($this->cashier)->post(route('pos.sales.complete', $order), [
        'handover_token' => ($this->handoverToken)($order),
        'payment_mode' => 'cash',
        'cash_received' => 200,
    ])->assertRedirect(route('pos.sales.completed'));

    expect((float) $order->refresh()->total)->toBe(185.0)
        ->and((float) $order->payments()->sole()->amount)->toBe(185.0)
        ->and((float) $order->payments()->sole()->change_amount)->toBe(15.0);
});

it('preserves line and percentage order discounts when an admin updates a POS draft', function (): void {
    $payload = ($this->draftPayload)();
    $payload['intent'] = 'save';
    $payload['items'][0]['line_discount'] = 5;
    $payload['discount_type'] = 'percentage';
    $payload['discount_value'] = 10;
    $this->actingAs($this->cashier)->post(route('pos.sales.store'), $payload);
    $order = SalesOrder::query()->sole();
    $this->cashier->givePermissionTo(PermissionsEnum::SALES_MANAGE->value, PermissionsEnum::SALES_VIEW->value);

    $this->actingAs($this->cashier)->put(route('sales-orders.update', $order), [
        'customer_id' => null,
        'is_walk_in' => true,
        'discount_type' => 'percentage',
        'discount_value' => 10,
        'items' => [[
            'product_variant_id' => $this->variant->id,
            'quantity' => 2,
            'unit_price' => 100,
            'line_discount' => 5,
        ]],
    ])->assertSessionHasNoErrors();

    expect((float) $order->refresh()->items()->sole()->line_discount)->toBe(5.0)
        ->and((float) $order->refresh()->total)->toBe(175.5)
        ->and($order->refresh()->discount_type->value)->toBe('percentage');
});

it('rejects a negative manual unit price', function (): void {
    $payload = ($this->draftPayload)();
    $payload['items'][0]['unit_price'] = -1;

    $this->actingAs($this->cashier)->postJson(route('pos.sales.store'), $payload)->assertInvalid('items.0.unit_price');
});

it('renders the payment page and rehydrates an editable draft', function (): void {
    $this->actingAs($this->cashier)->post(route('pos.sales.store'), ($this->draftPayload)());
    $order = SalesOrder::query()->sole();

    $this->actingAs($this->cashier)
        ->get(route('pos.sales.payment', $order))
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->component('Pos/Payment/Index')
            ->where('order.id', $order->id)
            ->where('order.total', 200));

    $this->actingAs($this->cashier)
        ->get(route('pos.sales.edit', $order))
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->component('Pos/Index')
            ->where('draft.id', $order->id)
            ->has('draft.items', 1));
});

it('renders the payment completion confirmation', function (): void {
    $this->actingAs($this->cashier)
        ->get(route('pos.sales.completed'))
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page->component('Pos/Completed/Index'));
});

it('starts a new POS sale when reopening after a draft was saved', function (): void {
    $this->actingAs($this->cashier)->post(route('pos.sales.store'), ($this->draftPayload)());

    $this->actingAs($this->cashier)
        ->get(route('pos'))
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->component('Pos/Index')
            ->where('draft', null));
});

it('creates a separate draft for each new POS sale', function (): void {
    $savePayload = ($this->draftPayload)();
    $savePayload['intent'] = 'save';
    $this->actingAs($this->cashier)->post(route('pos.sales.store'), $savePayload)->assertRedirect(route('pos'));
    $payload = ($this->draftPayload)();
    $payload['items'][0]['quantity'] = 3;

    $this->actingAs($this->cashier)->post(route('pos.sales.store'), $payload);

    expect(SalesOrder::query()->count())->toBe(2)
        ->and(SalesOrder::query()->where('total', 200)->exists())->toBeTrue()
        ->and(SalesOrder::query()->where('total', 300)->exists())->toBeTrue();
});

it('updates the selected POS draft when saving it again', function (): void {
    $savePayload = ($this->draftPayload)();
    $savePayload['intent'] = 'save';
    $this->actingAs($this->cashier)->post(route('pos.sales.store'), $savePayload);
    $order = SalesOrder::query()->sole();
    $savePayload['items'][0]['quantity'] = 3;

    $this->actingAs($this->cashier)->put(route('pos.sales.update', $order), $savePayload)->assertRedirect(route('pos'));

    expect(SalesOrder::query()->count())->toBe(1)
        ->and($order->refresh()->items()->sole()->quantity)->toBe(3)
        ->and((float) $order->total)->toBe(300.0);
});

it('completes a cash sale and records tendered cash and change', function (): void {
    $this->actingAs($this->cashier)->post(route('pos.sales.store'), ($this->draftPayload)());
    $order = SalesOrder::query()->sole();

    $this->actingAs($this->cashier)
        ->post(route('pos.sales.complete', $order), [
            'handover_token' => ($this->handoverToken)($order),
            'payment_mode' => 'cash',
            'cash_received' => 250,
            'cash_amount' => null,
            'qr_reference' => null,
            'qr_confirmed' => false,
        ])
        ->assertRedirect(route('pos.sales.completed'));

    $payment = $order->payments()->sole();
    $allocation = $order->items()->sole()->stockAllocations()->sole();
    expect($order->refresh()->status)->toBe(SalesOrderStatus::COMPLETED)
        ->and($order->payment_status)->toBe(SalesOrderPaymentStatus::PAID)
        ->and((float) $payment->amount)->toBe(200.0)
        ->and((float) $payment->tendered_amount)->toBe(250.0)
        ->and((float) $payment->change_amount)->toBe(50.0)
        ->and($payment->cash_register_shift_id)->toBe($this->shift->id)
        ->and($allocation->batch_id)->toBe($this->batch->id)
        ->and($allocation->quantity)->toBe(2)
        ->and($this->batch->refresh()->remaining_quantity)->toBe(8);
});

it('completes a manually confirmed QR sale without requiring a reference', function (): void {
    $this->actingAs($this->cashier)->post(route('pos.sales.store'), ($this->draftPayload)());
    $order = SalesOrder::query()->sole();

    $this->actingAs($this->cashier)
        ->post(route('pos.sales.complete', $order), [
            'handover_token' => ($this->handoverToken)($order),
            'payment_mode' => 'qr',
            'qr_amount' => '200.00',
            'qr_confirmed' => true,
        ])
        ->assertRedirect(route('pos.sales.completed'));

    $payment = $order->payments()->sole();
    expect($payment->payment_method->value)->toBe('qr')
        ->and((float) $payment->amount)->toBe(200.0)
        ->and($payment->reference)->toBeNull()
        ->and($payment->cash_register_shift_id)->toBe($this->shift->id);
});

it('splits payment between cash and the confirmed QR amount', function (): void {
    $this->actingAs($this->cashier)->post(route('pos.sales.store'), ($this->draftPayload)());
    $order = SalesOrder::query()->sole();

    $this->actingAs($this->cashier)
        ->post(route('pos.sales.complete', $order), [
            'handover_token' => ($this->handoverToken)($order),
            'payment_mode' => 'split',
            'cash_amount' => 80,
            'qr_amount' => '120.00',
            'qr_reference' => 'QR-123',
            'qr_confirmed' => true,
        ])
        ->assertRedirect(route('pos.sales.completed'));

    $payments = $order->payments()->orderBy('id')->get();
    expect($payments)->toHaveCount(2);
    $cash = $payments->get(0) ?? throw new LogicException('Cash payment was not found.');
    $qr = $payments->get(1) ?? throw new LogicException('QR payment was not found.');
    expect($cash->payment_method->value)->toBe('cash')
        ->and((float) $cash->amount)->toBe(80.0)
        ->and($qr->payment_method->value)->toBe('qr')
        ->and((float) $qr->amount)->toBe(120.0)
        ->and($qr->reference)->toBe('QR-123');
});

it('rolls the full checkout back when stock is no longer available', function (): void {
    $this->actingAs($this->cashier)->post(route('pos.sales.store'), ($this->draftPayload)());
    $order = SalesOrder::query()->sole();
    $handoverToken = ($this->handoverToken)($order);
    $this->batch->update(['remaining_quantity' => 0]);

    $this->actingAs($this->cashier)
        ->from(route('pos.sales.payment', $order))
        ->post(route('pos.sales.complete', $order), [
            'handover_token' => $handoverToken,
            'payment_mode' => 'cash',
            'cash_received' => 200,
        ])
        ->assertRedirect(route('pos.sales.payment', $order))
        ->assertSessionHasErrors('payment');

    expect($order->refresh()->status)->toBe(SalesOrderStatus::DRAFT)
        ->and($order->payment_status)->toBe(SalesOrderPaymentStatus::PENDING)
        ->and($order->payments()->exists())->toBeFalse();
});

it('does not complete a draft when its product becomes inactive', function (): void {
    $this->actingAs($this->cashier)->post(route('pos.sales.store'), ($this->draftPayload)());
    $order = SalesOrder::query()->sole();
    $handoverToken = ($this->handoverToken)($order);
    $this->variant->update(['status' => 'inactive']);

    $this->actingAs($this->cashier)
        ->post(route('pos.sales.complete', $order), [
            'handover_token' => $handoverToken,
            'payment_mode' => 'cash',
            'cash_received' => 200,
        ])
        ->assertSessionHasErrors('payment');

    expect($order->refresh()->status)->toBe(SalesOrderStatus::DRAFT)
        ->and($order->payments()->exists())->toBeFalse();
});

it('prevents closing a shift with an active POS draft', function (): void {
    $this->actingAs($this->cashier)->post(route('pos.sales.store'), ($this->draftPayload)());

    $this->cashier->givePermissionTo(PermissionsEnum::SHIFTS_CLOSE);
    $review = reviewShiftCount($this->shift, '0.00')->assertJsonPath('data.open_drafts_count', 1);
    expect(fn () => app(CashRegisterShiftService::class)->closeShift(
        $this->shift, '0.00', actor: $this->cashier, reviewToken: $review->json('data.review_token'),
    ))
        ->toThrow(InvalidArgumentException::class, 'Complete or discard the active POS sale before closing this shift.');

    expect($this->shift->refresh()->status)->toBe(CashRegisterShiftStatus::OPEN);
});

it('prevents another cashier from accessing a POS draft', function (): void {
    $this->actingAs($this->cashier)->post(route('pos.sales.store'), ($this->draftPayload)());
    $order = SalesOrder::query()->sole();
    $otherCashier = User::factory()->create();
    $otherCashier->stores()->attach($this->store);
    $otherCashier->givePermissionTo(PermissionsEnum::POS_ACCESS->value);
    CashRegisterShift::factory()->create([
        'cash_register_id' => CashRegister::factory()->create(['store_id' => $this->store]),
        'user_id' => $otherCashier,
        'status' => CashRegisterShiftStatus::OPEN->value,
    ]);

    $this->actingAs($otherCashier)
        ->get(route('pos.sales.payment', $order))
        ->assertRedirect(route('pos'));
});

it('requires explicit QR confirmation', function (): void {
    $this->actingAs($this->cashier)->post(route('pos.sales.store'), ($this->draftPayload)());
    $order = SalesOrder::query()->sole();

    $this->actingAs($this->cashier)
        ->post(route('pos.sales.complete', $order), [
            'handover_token' => ($this->handoverToken)($order),
            'payment_mode' => 'qr',
            'qr_amount' => '200.00',
            'qr_confirmed' => false,
        ])
        ->assertSessionHasErrors('qr_confirmed');

    expect($order->refresh()->status)->toBe(SalesOrderStatus::DRAFT)
        ->and($order->payments()->exists())->toBeFalse();
});

it('does not duplicate payments when a completed checkout is submitted again', function (): void {
    $this->actingAs($this->cashier)->post(route('pos.sales.store'), ($this->draftPayload)());
    $order = SalesOrder::query()->sole();
    $payload = [
        'handover_token' => ($this->handoverToken)($order),
        'payment_mode' => 'cash',
        'cash_received' => 200,
    ];

    $this->actingAs($this->cashier)->post(route('pos.sales.complete', $order), $payload);
    $this->actingAs($this->cashier)
        ->from(route('pos.sales.completed'))
        ->post(route('pos.sales.complete', $order), $payload)
        ->assertRedirect(route('pos.sales.completed'))
        ->assertSessionHasErrors('payment');

    expect($order->payments()->count())->toBe(1);
});

it('requires a current handover preview before completing a sale', function (): void {
    $this->actingAs($this->cashier)->post(route('pos.sales.store'), ($this->draftPayload)());
    $order = SalesOrder::query()->sole();

    $this->actingAs($this->cashier)
        ->post(route('pos.sales.complete', $order), [
            'payment_mode' => 'cash',
            'cash_received' => 200,
        ])
        ->assertSessionHasErrors('handover_token');

    expect($order->refresh()->status)->toBe(SalesOrderStatus::DRAFT)
        ->and($order->payments()->exists())->toBeFalse();
});

it('rejects an expired handover preview without recording payment', function (): void {
    $this->actingAs($this->cashier)->post(route('pos.sales.store'), ($this->draftPayload)());
    $order = SalesOrder::query()->sole();
    $handoverToken = ($this->handoverToken)($order);
    $this->travel(11)->minutes();

    $this->actingAs($this->cashier)
        ->post(route('pos.sales.complete', $order), [
            'handover_token' => $handoverToken,
            'payment_mode' => 'cash',
            'cash_received' => 200,
        ])
        ->assertSessionHasErrors('payment');

    expect($order->refresh()->status)->toBe(SalesOrderStatus::DRAFT)
        ->and($order->payments()->exists())->toBeFalse();
});

it('rejects a handover preview generated before the draft was changed', function (): void {
    $this->actingAs($this->cashier)->post(route('pos.sales.store'), ($this->draftPayload)());
    $order = SalesOrder::query()->sole();
    $handoverToken = ($this->handoverToken)($order);
    $updatedPayload = ($this->draftPayload)();
    $updatedPayload['items'][0]['quantity'] = 3;
    $this->actingAs($this->cashier)->put(route('pos.sales.update', $order), $updatedPayload);

    $this->actingAs($this->cashier)
        ->post(route('pos.sales.complete', $order), [
            'handover_token' => $handoverToken,
            'payment_mode' => 'cash',
            'cash_received' => 300,
        ])
        ->assertSessionHasErrors('payment');

    expect($order->refresh()->status)->toBe(SalesOrderStatus::DRAFT)
        ->and($order->payments()->exists())->toBeFalse();
});

it('discards an unpaid POS draft', function (): void {
    $this->actingAs($this->cashier)->post(route('pos.sales.store'), ($this->draftPayload)());
    $order = SalesOrder::query()->sole();

    $this->actingAs($this->cashier)
        ->delete(route('pos.sales.discard', $order))
        ->assertRedirect(route('pos'));

    expect($order->refresh()->status)->toBe(SalesOrderStatus::CANCELLED)
        ->and($order->payment_status)->toBe(SalesOrderPaymentStatus::VOIDED)
        ->and($order->cancellation_reason)->toBe('Discarded at POS checkout.');
});
