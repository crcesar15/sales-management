<?php

declare(strict_types=1);

/** @pest-property \App\Models\Store $store
 * @pest-property \App\Models\User $actor
 * @pest-property \App\Models\CashRegisterShift $shift
 * @pest-property \App\Models\ProductVariant $variant
 * @pest-property \App\Models\Batch $batch
 * @pest-property \App\Services\SalesOrderService $service
 * @pest-property \App\Models\SalesOrder $order
 */

use App\Enums\CashRegisterShiftStatus;
use App\Enums\PermissionsEnum;
use App\Models\Batch;
use App\Models\CashRegister;
use App\Models\CashRegisterShift;
use App\Models\Customer;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\Store;
use App\Models\User;
use App\Services\SalesOrderService;

use function Pest\Laravel\actingAs;

beforeEach(function (): void {
    $this->store = Store::factory()->create(['status' => 'active']);
    $this->actor = User::factory()->create();
    $this->actor->stores()->attach($this->store);
    $this->actor->givePermissionTo(PermissionsEnum::SALES_MANAGE, PermissionsEnum::SALES_VIEW);
    $this->shift = CashRegisterShift::factory()->create([
        'cash_register_id' => CashRegister::factory()->create(['store_id' => $this->store])->id,
        'user_id' => $this->actor->id,
        'status' => CashRegisterShiftStatus::OPEN->value,
    ]);
    $this->variant = ProductVariant::factory()->create(['product_id' => Product::factory()]);
    $this->batch = Batch::factory()->create([
        'product_variant_id' => $this->variant,
        'store_id' => $this->store,
        'expiry_date' => now()->addMonth()->toDateString(),
        'remaining_quantity' => 5,
        'status' => 'active',
    ]);
    $this->service = app(SalesOrderService::class);
    $this->order = $this->service->create([
        'customer_id' => Customer::factory()->create()->id,
        'store_id' => $this->store->id,
        'cash_register_shift_id' => $this->shift->id,
        'items' => [[
            'product_variant_id' => $this->variant->id,
            'sale_unit_id' => null,
            'quantity' => 2,
            'unit_price' => 100,
        ]],
    ], $this->actor);
    $this->service->validate($this->order, $this->actor);
});

it('SalesAccess returns a temporary FEFO handover list without persisting allocations', function (): void {
    $response = actingAs($this->actor, 'sanctum')
        ->getJson(route('api.v1.sales-orders.handover-preview', $this->order));

    $response->assertOk()
        ->assertJsonPath('data.allocations.0.batch_id', $this->batch->id)
        ->assertJsonPath('data.allocations.0.quantity', 2)
        ->assertJsonStructure(['data' => ['token', 'allocations' => [['variant', 'brand']]]]);

    expect($this->order->items()->firstOrFail()->stockAllocations)->toBeEmpty()
        ->and($this->batch->refresh()->remaining_quantity)->toBe(5);
});

it('SalesAccess refuses an Administration preview before disclosing allocations after revocation', function (string $revocation): void {
    actingAs($this->actor, 'sanctum');
    $url = route('api.v1.sales-orders.handover-preview', $this->order);
    $this->getJson($url)->assertOk();

    $current = User::query()->findOrFail($this->actor->id);
    match ($revocation) {
        'assignment' => $current->stores()->detach($this->store),
        'consultation' => $current->revokePermissionTo(PermissionsEnum::SALES_VIEW),
        'management' => $current->revokePermissionTo(PermissionsEnum::SALES_MANAGE),
        default => throw new LogicException('Unknown preview revocation: ' . $revocation),
    };

    $this->getJson($url)->assertForbidden()->assertJsonMissingPath('data');
    expect($this->order->items()->sole()->stockAllocations()->exists())->toBeFalse()
        ->and($this->batch->refresh()->remaining_quantity)->toBe(5);
})->with(['assignment', 'consultation', 'management']);

it('requires sales-management permission to generate a handover list', function (): void {
    $unauthorizedUser = User::factory()->create();

    actingAs($unauthorizedUser, 'sanctum')
        ->getJson(route('api.v1.sales-orders.handover-preview', $this->order))
        ->assertForbidden();
});

it('requires authentication to generate a handover list', function (): void {
    $this->getJson(route('api.v1.sales-orders.handover-preview', $this->order))
        ->assertUnauthorized();
});
