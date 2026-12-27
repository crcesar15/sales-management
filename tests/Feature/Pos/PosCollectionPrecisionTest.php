<?php

declare(strict_types=1);

use App\Enums\CashRegisterShiftStatus;
use App\Enums\PermissionsEnum;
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
use App\Services\SalesOrderService;

it('collects the rounded quote without changing the POS sale or confusing change with rounding', function (array $payment, bool $valid, ?int $precisionAfterPreview = null): void {
    $store = Store::factory()->create(['status' => 'active']);
    $actor = User::factory()->create();
    $actor->stores()->attach($store);
    $actor->givePermissionTo(PermissionsEnum::POS_ACCESS, PermissionsEnum::SHIFTS_CLOSE);
    $shift = CashRegisterShift::factory()->create([
        'cash_register_id' => CashRegister::factory()->create(['store_id' => $store])->id,
        'user_id' => $actor, 'status' => CashRegisterShiftStatus::OPEN, 'opening_balance' => '100.00',
    ]);
    $variant = ProductVariant::factory()->create(['product_id' => Product::factory(), 'status' => 'active']);
    $batch = Batch::factory()->create([
        'product_variant_id' => $variant, 'store_id' => $store, 'expiry_date' => now()->addMonth(),
        'initial_quantity' => 10, 'remaining_quantity' => 10, 'sold_quantity' => 0, 'status' => 'active',
    ]);
    Setting::factory()->create(['key' => 'decimal_precision', 'value' => '3', 'group' => 'finance']);
    Setting::factory()->create(['key' => 'tax_rate', 'value' => '0', 'group' => 'tax']);
    $this->actingAs($actor)->post(route('pos.sales.store'), [
        'intent' => 'payment', 'is_walk_in' => true, 'discount_type' => 'flat', 'discount_value' => 0,
        'items' => [['product_variant_id' => $variant->id, 'quantity' => 1, 'unit_price' => '10.125']],
    ])->assertSessionHasNoErrors();
    $order = SalesOrder::query()->sole();
    expect($order->total)->toBe('10.125');
    Setting::set('decimal_precision', '2');
    $token = app(SalesOrderService::class)->previewPosFulfillment($order, $actor)['token'];
    if ($precisionAfterPreview !== null) {
        Setting::set('decimal_precision', (string) $precisionAfterPreview);
    }
    $response = $this->post(route('pos.sales.complete', $order), ['handover_token' => $token] + $payment);
    expect($order->refresh()->total)->toBe('10.125');
    if (! $valid) {
        $response->assertSessionHasErrors();
        expect($order->status)->toBe(SalesOrderStatus::DRAFT)
            ->and($order->payments()->count())->toBe(0)
            ->and($batch->refresh()->remaining_quantity)->toBe(10)
            ->and($batch->sold_quantity)->toBe(0);

        return;
    }
    $response->assertRedirect(route('pos.sales.completed'));
    $payments = $order->payments()->orderBy('id')->get();
    $split = $payment['payment_mode'] === 'split';
    expect($order->status)->toBe(SalesOrderStatus::COMPLETED)
        ->and($order->cash_register_shift_id)->toBe($shift->id)
        ->and($batch->refresh()->remaining_quantity)->toBe(9)
        ->and($batch->sold_quantity)->toBe(1)
        ->and($payments->pluck('user_id')->unique()->values()->all())->toBe([$actor->id])
        ->and($payments->pluck('cash_register_shift_id')->unique()->values()->all())->toBe([$shift->id])
        ->and($payments->pluck('receiving_store_id')->unique()->values()->all())->toBe([$store->id])
        ->and($payments->pluck('amount')->all())->toBe($split ? ['5.00', '5.125'] : ['10.125'])
        ->and($payments->pluck('received_amount')->all())->toBe($split ? ['5.00', '5.13'] : ['10.13'])
        ->and($payments->pluck('settlement_rounding')->all())->toBe($split ? ['0.00', '0.005'] : ['0.005'])
        ->and($payments->pluck('excess_amount')->all())->toBe($split ? ['0.00', '0.00'] : ['0.00'])
        ->and($payments->sole(fn ($p) => $p->settlement_rounding === '0.005')->change_amount)
        ->toBe($payment['payment_mode'] === 'cash' ? '9.87' : '0.00');
    [$counted, $cash] = match ($payment['payment_mode']) {
        'cash' => ['110.13', '10.13'],
        'split' => ['105.00', '5.00'],
        default => ['100.00', '0.00'],
    };
    reviewShiftCount($shift, $counted, pos: true)->assertJsonPath('data.exact.expected_closing', $counted)
        ->assertJsonPath('data.exact.cash_sales', $cash);
})->with([
    [['payment_mode' => 'cash', 'cash_received' => 20], true],
    [['payment_mode' => 'qr', 'qr_amount' => '10.13', 'qr_confirmed' => true], true],
    [['payment_mode' => 'split', 'cash_amount' => 5, 'qr_amount' => '5.13', 'qr_confirmed' => true], true],
    [['payment_mode' => 'qr', 'qr_amount' => '11', 'qr_confirmed' => true], false, 0],
    [['payment_mode' => 'split', 'cash_amount' => '5', 'qr_amount' => '6', 'qr_confirmed' => true], false, 0],
    [['payment_mode' => 'cash', 'cash_received' => '20'], false, 0],
    [['payment_mode' => 'qr', 'qr_amount' => '10.13', 'qr_confirmed' => true, 'collection_precision' => 3], false],
    [['payment_mode' => 'cash', 'cash_received' => '10.126'], false],
    [['payment_mode' => 'cash', 'cash_received' => '10.12'], false],
    [['payment_mode' => 'split', 'cash_amount' => '5.001', 'qr_amount' => '5.13', 'qr_confirmed' => true], false],
]);

it('requires a fresh POS confirmation when the buyer changes without changing the commercial lines', function (?int $initial, ?int $replacement): void {
    $store = Store::factory()->create(['status' => 'active']);
    $actor = User::factory()->create();
    $actor->stores()->attach($store);
    $actor->givePermissionTo(PermissionsEnum::POS_ACCESS->value);
    CashRegisterShift::factory()->create([
        'cash_register_id' => CashRegister::factory()->create(['store_id' => $store])->id,
        'user_id' => $actor, 'status' => CashRegisterShiftStatus::OPEN,
    ]);
    $variant = ProductVariant::factory()->create(['product_id' => Product::factory(), 'status' => 'active']);
    $batch = Batch::factory()->create([
        'product_variant_id' => $variant, 'store_id' => $store, 'expiry_date' => now()->addMonth(),
        'initial_quantity' => 10, 'remaining_quantity' => 10, 'sold_quantity' => 0, 'status' => 'active',
    ]);
    $buyerIds = Customer::factory()->count(2)->create()->modelKeys();
    $buyerId = $initial === null ? null : $buyerIds[$initial];
    $replacementId = $replacement === null ? null : $buyerIds[$replacement];
    $payload = [
        'intent' => 'payment', 'customer_id' => $buyerId, 'is_walk_in' => $buyerId === null,
        'discount_type' => 'flat', 'discount_value' => 0,
        'items' => [['product_variant_id' => $variant->id, 'quantity' => 1, 'unit_price' => '10.00']],
    ];
    $this->actingAs($actor)->post(route('pos.sales.store'), $payload)->assertSessionHasNoErrors();
    $order = SalesOrder::query()->sole();
    $lineId = $order->items()->sole()->id;
    $preview = route('api.v1.pos.sales.handover-preview', $order);
    $token = $this->postJson($preview)->assertOk()->json('data.token');
    $paymentPage = route('pos.sales.payment', $order);
    $this->put(route('pos.sales.update', $order), array_replace($payload, [
        'customer_id' => $replacementId, 'is_walk_in' => $replacementId === null,
    ]))->assertRedirect($paymentPage)->assertSessionHasNoErrors();
    expect($order->refresh()->customer_id)->toBe($replacementId)
        ->and($order->items()->sole()->id)->toBe($lineId);

    $complete = route('pos.sales.complete', $order);
    $payment = ['payment_mode' => 'qr', 'qr_amount' => '10.00', 'qr_confirmed' => true];
    $this->from($paymentPage)->post($complete, ['handover_token' => $token] + $payment)
        ->assertRedirect($paymentPage)
        ->assertSessionHasErrors(['payment' => 'The handover list is no longer available. Generate a new list.']);
    expect($order->refresh()->status)->toBe(SalesOrderStatus::DRAFT)
        ->and($order->customer_id)->toBe($replacementId)
        ->and($order->total)->toBe('10.00')
        ->and($order->payments()->count())->toBe(0)
        ->and($order->receivableEntries()->count())->toBe(0)
        ->and($order->items()->sole()->stockAllocations)->toBeEmpty()
        ->and($batch->refresh()->remaining_quantity)->toBe(10)
        ->and($batch->sold_quantity)->toBe(0);

    if ($replacementId !== null) {
        $actor->givePermissionTo(PermissionsEnum::SALES_MANAGE->value, PermissionsEnum::SALES_VIEW->value);
        $this->patchJson(route('sales-orders.validate', $order))->assertForbidden();
        expect($order->refresh()->status)->toBe(SalesOrderStatus::DRAFT)
            ->and($order->validated_at)->toBeNull();

        $this->from($paymentPage)->patch(route('sales-orders.fulfill', $order), ['handover_token' => $token])
            ->assertRedirect($paymentPage)
            ->assertSessionHasErrors(['fulfillment' => 'The handover list is no longer available. Generate a new list.']);
        expect($order->refresh()->status)->toBe(SalesOrderStatus::DRAFT)
            ->and($order->validated_at)->toBeNull()
            ->and($order->customer_id)->toBe($replacementId)
            ->and($order->items()->sole()->id)->toBe($lineId)
            ->and($order->total)->toBe('10.00')
            ->and($order->receivableEntries()->count())->toBe(0)
            ->and($order->payments()->count())->toBe(0)
            ->and($order->items()->sole()->stockAllocations)->toBeEmpty()
            ->and($batch->refresh()->remaining_quantity)->toBe(10)
            ->and($batch->sold_quantity)->toBe(0);
    }
    $newToken = $this->postJson($preview)->assertOk()->assertJsonPath('data.customer_id', $replacementId)->json('data.token');
    $this->post($complete, ['handover_token' => $newToken] + $payment)->assertRedirect(route('pos.sales.completed'));
    expect($order->refresh()->status)->toBe(SalesOrderStatus::COMPLETED)
        ->and($order->customer_id)->toBe($replacementId)
        ->and($order->payments()->sole()->amount)->toBe('10.00')
        ->and($batch->refresh()->remaining_quantity)->toBe(9);
})->with([
    'walk-in to named' => [null, 0],
    'named to walk-in' => [0, null],
    'named to another named' => [0, 1],
]);
