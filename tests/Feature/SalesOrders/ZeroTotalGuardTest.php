<?php

declare(strict_types=1);

use App\Enums\PermissionsEnum;
use App\Enums\SalesOrderStatus;
use App\Models\Batch;
use App\Models\Customer;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\SalesOrder;
use App\Models\Setting;
use App\Models\Store;
use App\Models\User;

it('preserves an administrative zero-total order without validating or handing it over', function (string $action): void {
    $store = Store::factory()->create(['status' => 'active']);
    $actor = User::factory()->create();
    $actor->stores()->attach($store);
    $actor->givePermissionTo(PermissionsEnum::SALES_CREATE, PermissionsEnum::SALES_VIEW, PermissionsEnum::SALES_MANAGE);
    $variant = ProductVariant::factory()->create(['product_id' => Product::factory()]);
    $batch = Batch::factory()->create([
        'product_variant_id' => $variant, 'store_id' => $store, 'expiry_date' => now()->addMonth(),
        'initial_quantity' => 10, 'remaining_quantity' => 10, 'sold_quantity' => 0, 'status' => 'active',
    ]);
    Setting::factory()->create(['key' => 'decimal_precision', 'value' => '0', 'group' => 'finance']);
    $price = $action === 'fulfill' ? '0.50' : '0.49';
    $this->actingAs($actor)->post(route('sales-orders.store'), [
        'store_id' => $store->id,
        'items' => [['product_variant_id' => $variant->id, 'quantity' => 1, 'unit_price' => $price]],
    ])->assertRedirect()->assertSessionHasNoErrors();
    $order = SalesOrder::query()->sole();
    $edit = route('sales-orders.edit', $order);
    $preview = route('api.v1.sales-orders.handover-preview', $order);
    $validate = route('sales-orders.validate', $order);
    $message = 'El total debe ser mayor que cero';
    expect($order->status)->toBe(SalesOrderStatus::DRAFT)
        ->and($order->total)->toBe($action === 'fulfill' ? '1.00' : '0.00');

    $token = null;
    if ($action === 'validate') {
        $this->from($edit)->patch($validate)->assertRedirect($edit)
            ->assertSessionHasErrors(['validation' => $message]);
    } else {
        $order->update(['customer_id' => Customer::factory()->create()->id]);
        if ($action === 'preview') {
            // Reproduce a zero-total order validated before the guard existed.
            $order->update(['status' => SalesOrderStatus::VALIDATED, 'validated_at' => now()]);
            $this->getJson($preview)->assertUnprocessable()->assertExactJson(['message' => $message]);
        } else {
            $this->patch($validate)->assertRedirect($edit)->assertSessionHasNoErrors();
            $token = $this->getJson($preview)->assertOk()->json('data.token');
            // An already-issued preview must not bypass the locked handover guard.
            $order->update(['total' => '0']);
            $this->from($edit)->patch(route('sales-orders.fulfill', $order), ['handover_token' => $token])
                ->assertRedirect($edit)->assertSessionHasErrors(['fulfillment' => $message]);
        }
    }

    expect($order->refresh()->status)->toBe($action === 'validate' ? SalesOrderStatus::DRAFT : SalesOrderStatus::VALIDATED)
        ->and($order->validated_at === null)->toBe($action === 'validate')
        ->and($order->total)->toBe('0.00')
        ->and($order->fulfilled_at)->toBeNull()
        ->and($order->items()->sole()->unit_price)->toBe($price)
        ->and($order->items()->sole()->stockAllocations)->toBeEmpty()
        ->and($order->payments()->count())->toBe(0)
        ->and($order->receivableEntries()->count())->toBe(0)
        ->and($batch->refresh()->remaining_quantity)->toBe(10)
        ->and($batch->sold_quantity)->toBe(0);

    if ($action === 'fulfill') {
        expect($token)->toBeString()->not->toBeEmpty();
        $order->update(['total' => '1']);
        $this->patch(route('sales-orders.fulfill', $order), ['handover_token' => $token])->assertRedirect(route('sales-orders.show', $order));
        expect($order->refresh()->status)->toBe(SalesOrderStatus::FULFILLED)
            ->and($order->receivableEntries()->sole()->amount)->toBe('1.00')
            ->and($batch->refresh()->remaining_quantity)->toBe(9);
    }
})->with(['validate', 'preview', 'fulfill']);
