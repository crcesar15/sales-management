<?php

declare(strict_types=1);

use App\Enums\AdjustmentReason;
use App\Enums\CashRegisterShiftStatus;
use App\Enums\PermissionsEnum;
use App\Enums\PurchaseOrderStatus;
use App\Enums\RolesEnum;
use App\Enums\SalesOrderStatus;
use App\Http\Middleware\Authenticate;
use App\Http\Middleware\EnsureAccountAccess;
use App\Http\Middleware\HandleInertiaRequests;
use App\Models\Batch;
use App\Models\CashRegister;
use App\Models\CashRegisterShift;
use App\Models\Catalog;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\ProductVariantUnit;
use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderProduct;
use App\Models\ReceptionOrder;
use App\Models\SalesOrder;
use App\Models\StockAdjustment;
use App\Models\Store;
use App\Models\User;
use App\Models\Vendor;
use App\Services\AccountAccessService;
use App\Services\ReceptionOrderService;
use App\Services\RoleService;
use App\Services\SalesOrderService;
use App\Services\UserService;
use Illuminate\Routing\Route as RoutingRoute;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Inertia\Testing\AssertableInertia;
use PHPUnit\Framework\Assert;
use Spatie\Permission\Models\Role;

function requireCurrentAuthorityPipeline(string $name): void
{
    Assert::assertTrue(class_exists(EnsureAccountAccess::class), 'Missing account access middleware prerequisite.');
    Assert::assertTrue(class_exists(AccountAccessService::class), 'Missing account access service prerequisite.');
    Assert::assertTrue(Schema::hasColumn('users', 'admin_password_generation'), 'Missing administrative generation schema prerequisite.');

    $router = app('router');
    Assert::assertSame(EnsureAccountAccess::class, $router->getMiddleware()['account.access'] ?? null, 'Missing account.access alias prerequisite.');
    $route = Route::getRoutes()->getByName($name);
    Assert::assertInstanceOf(RoutingRoute::class, $route, 'Missing protected route prerequisite: ' . $name);
    $middleware = $router->gatherRouteMiddleware($route);
    $auth = array_search(Authenticate::class, $middleware, true);
    if ($auth === false) {
        $auth = array_search(Authenticate::class . ':sanctum', $middleware, true);
    }
    $account = array_search(EnsureAccountAccess::class, $middleware, true);

    Assert::assertNotFalse($auth, 'Missing identity middleware prerequisite.');
    Assert::assertNotFalse($account, 'Missing account access route prerequisite: ' . $name);
    Assert::assertLessThan($account, $auth, 'Identity must resolve before account access.');
    if ($auth === array_search(Authenticate::class, $middleware, true)) {
        $inertia = array_search(HandleInertiaRequests::class, $middleware, true);
        Assert::assertNotFalse($inertia, 'Missing web Inertia middleware prerequisite.');
        Assert::assertLessThan($inertia, $account, 'Account access must precede protected Inertia data.');
    }
}

it('applies role membership gains and losses without a new login while retaining an unrelated grant', function () {
    requireCurrentAuthorityPipeline('api.v1.users');
    requireCurrentAuthorityPipeline('api.v1.roles');

    $actor = User::factory()->create();
    $retainedRole = Role::create(['name' => 'synthetic-role-reader', 'guard_name' => 'web']);
    $retainedRole->givePermissionTo(PermissionsEnum::ROLES_VIEW);
    $actor->assignRole($retainedRole);
    $role = Role::create(['name' => 'synthetic-user-reader', 'guard_name' => 'web']);
    $role->givePermissionTo(PermissionsEnum::USERS_VIEW);
    $this->actingAs($actor);

    $this->getJson(route('api.v1.users'))->assertForbidden();
    $this->getJson(route('api.v1.roles'))->assertSuccessful();

    app(UserService::class)->update(User::findOrFail($actor->id), ['roles' => [$retainedRole->id, $role->id]]);

    $this->getJson(route('api.v1.users'))->assertSuccessful();
    $this->getJson(route('api.v1.roles'))->assertSuccessful();

    app(UserService::class)->update(User::findOrFail($actor->id), ['roles' => [$retainedRole->id]]);

    $this->getJson(route('api.v1.users'))->assertForbidden();
    $this->getJson(route('api.v1.roles'))->assertSuccessful();
});

it('applies changed role permissions on the next request without removing retained authority', function () {
    requireCurrentAuthorityPipeline('api.v1.users');
    requireCurrentAuthorityPipeline('api.v1.roles');

    $actor = User::factory()->create();
    $role = Role::create(['name' => 'synthetic-role-reader', 'guard_name' => 'web']);
    Assert::assertInstanceOf(Role::class, $role);
    $role->givePermissionTo(PermissionsEnum::ROLES_VIEW);
    $actor->assignRole($role);
    $this->actingAs($actor);

    $this->getJson(route('api.v1.users'))->assertForbidden();
    $this->getJson(route('api.v1.roles'))->assertSuccessful();

    app(RoleService::class)->update($role, [
        'name' => $role->name,
        'permissions' => [PermissionsEnum::ROLES_VIEW->value, PermissionsEnum::USERS_VIEW->value],
    ]);

    $this->getJson(route('api.v1.users'))->assertSuccessful();
    $this->getJson(route('api.v1.roles'))->assertSuccessful();

    app(RoleService::class)->update($role, [
        'name' => $role->name,
        'permissions' => [PermissionsEnum::ROLES_VIEW->value],
    ]);

    $this->getJson(route('api.v1.users'))->assertForbidden();
    $this->getJson(route('api.v1.roles'))->assertSuccessful();
});

it('rejects a stock adjustment submitted from a form opened before the permission was removed', function () {
    requireCurrentAuthorityPipeline('stock-adjustments.create');
    requireCurrentAuthorityPipeline('stock-adjustments.store');

    $actor = User::factory()->create();
    $role = Role::create(['name' => 'synthetic-stock-adjuster', 'guard_name' => 'web']);
    Assert::assertInstanceOf(Role::class, $role);
    $role->givePermissionTo([PermissionsEnum::STOCK_ADJUST, PermissionsEnum::SALES_VIEW]);
    $actor->assignRole($role);
    $store = Store::factory()->create(['status' => 'active']);
    $actor->stores()->attach($store);
    $variant = ProductVariant::factory()->create(['product_id' => Product::factory()]);
    $batch = Batch::factory()->create([
        'product_variant_id' => $variant->id,
        'store_id' => $store->id,
        'status' => 'active',
        'initial_quantity' => 10,
        'remaining_quantity' => 10,
    ]);
    $payload = [
        'product_variant_id' => $variant->id,
        'store_id' => $store->id,
        'batch_id' => $batch->id,
        'quantity_change' => 1,
        'reason' => AdjustmentReason::PHYSICAL_AUDIT->value,
    ];

    $this->actingAs($actor)->get(route('stock-adjustments.create'))
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page->component('StockAdjustments/Create/Index'));
    $this->post(route('stock-adjustments.store'), $payload)->assertRedirect()->assertSessionHasNoErrors();
    $adjustments = StockAdjustment::query()->where('batch_id', $batch->id);
    $beforeAdjustment = $adjustments->sole()->getRawOriginal();
    $beforeBatch = $batch->refresh()->getRawOriginal();
    expect($batch->remaining_quantity)->toBe(11);

    app(RoleService::class)->update($role, [
        'name' => $role->name,
        'permissions' => [PermissionsEnum::SALES_VIEW->value],
    ]);

    $this->postJson(route('stock-adjustments.store'), $payload)->assertForbidden();

    expect($adjustments->sole()->getRawOriginal())->toBe($beforeAdjustment)
        ->and(Batch::query()->findOrFail($batch->id)->getRawOriginal())->toBe($beforeBatch);
});

it('applies store assignment gains and losses to scoped sales reads without relogin', function () {
    requireCurrentAuthorityPipeline('sales-orders.show');

    $actor = User::factory()->create();
    $role = Role::create(['name' => 'synthetic-scoped-sales-reader', 'guard_name' => 'web']);
    $role->givePermissionTo(PermissionsEnum::SALES_VIEW);
    $actor->assignRole($role);
    $storeA = Store::factory()->create(['status' => 'active']);
    $storeB = Store::factory()->create(['status' => 'active']);
    $actor->stores()->attach($storeA);
    $orderA = SalesOrder::factory()->create(['user_id' => $actor->id, 'store_id' => $storeA->id, 'status' => SalesOrderStatus::COMPLETED->value]);
    $orderB = SalesOrder::factory()->create(['user_id' => $actor->id, 'store_id' => $storeB->id, 'status' => SalesOrderStatus::COMPLETED->value]);
    $this->actingAs($actor);

    $this->getJson(route('sales-orders.show', $orderA))->assertSuccessful();
    $this->getJson(route('sales-orders.show', $orderB))->assertForbidden();

    app(UserService::class)->assignStore(User::findOrFail($actor->id), $storeB);

    $this->getJson(route('sales-orders.show', $orderB))->assertSuccessful();
    $this->getJson(route('sales-orders.show', $orderA))->assertSuccessful();

    app(UserService::class)->removeStore(User::findOrFail($actor->id), $storeB);

    $this->getJson(route('sales-orders.show', $orderB))->assertForbidden();
    $this->getJson(route('sales-orders.show', $orderA))->assertSuccessful();
});

it('preserves the POS draft action boundary across cashiers and stores without mutation', function () {
    requireCurrentAuthorityPipeline('pos.sales.update');

    $role = Role::create(['name' => 'synthetic-pos-scope', 'guard_name' => 'web']);
    $role->givePermissionTo(PermissionsEnum::POS_ACCESS);
    $cashier = User::factory()->create(['status' => 'active']);
    $colleague = User::factory()->create(['status' => 'active']);
    $cashier->assignRole($role);
    $colleague->assignRole($role);
    $ownStore = Store::factory()->create(['status' => 'active']);
    $otherStore = Store::factory()->create(['status' => 'active']);
    $cashier->stores()->attach($ownStore);
    $colleague->stores()->attach($otherStore);
    $ownRegister = CashRegister::factory()->create(['store_id' => $ownStore->id]);
    $otherRegister = CashRegister::factory()->create(['store_id' => $otherStore->id]);
    $ownShift = CashRegisterShift::factory()->create([
        'cash_register_id' => $ownRegister->id, 'user_id' => $cashier->id,
        'status' => CashRegisterShiftStatus::OPEN->value, 'closed_at' => null,
    ]);
    $otherShift = CashRegisterShift::factory()->create([
        'cash_register_id' => $otherRegister->id, 'user_id' => $colleague->id,
        'status' => CashRegisterShiftStatus::OPEN->value, 'closed_at' => null,
    ]);
    $variant = ProductVariant::factory()->create([
        'product_id' => Product::factory()->create(['status' => 'active'])->id,
        'status' => 'active', 'price' => 10,
    ]);
    $data = [
        'discount_type' => 'flat',
        'discount_value' => 0,
        'items' => [['product_variant_id' => $variant->id, 'quantity' => 1]],
    ];
    $service = app(SalesOrderService::class);
    $own = $service->createPosDraft($data, $cashier);
    $other = $service->createPosDraft($data, $colleague);
    $updated = $service->updatePosDraft($own, [
        ...$data,
        'items' => [['product_variant_id' => $variant->id, 'quantity' => 2]],
    ], $cashier);
    expect($updated->items()->sole()->quantity)->toBe(2)
        ->and($own->cash_register_shift_id)->toBe($ownShift->id)
        ->and($other->cash_register_shift_id)->toBe($otherShift->id);

    $before = SalesOrder::query()->findOrFail($other->id)->getRawOriginal();
    $beforeItems = $other->items()->orderBy('id')->get()->map(fn ($row) => $row->getRawOriginal())->all();
    $beforeShift = CashRegisterShift::query()->findOrFail($otherShift->id)->getRawOriginal();
    expect(fn () => $service->updatePosDraft($other, $data, $cashier))
        ->toThrow(InvalidArgumentException::class, 'This POS draft is not available for the current shift.');
    expect(SalesOrder::query()->findOrFail($other->id)->getRawOriginal())->toBe($before)
        ->and($other->items()->orderBy('id')->get()->map(fn ($row) => $row->getRawOriginal())->all())->toBe($beforeItems)
        ->and(CashRegisterShift::query()->findOrFail($otherShift->id)->getRawOriginal())->toBe($beforeShift);
});

it('preserves the eligible superadministrator global-store exception for scoped sales reads', function () {
    requireCurrentAuthorityPipeline('sales-orders.show');

    $actor = User::factory()->create();
    $actor->assignRole(RolesEnum::ADMIN);
    $order = SalesOrder::factory()->create(['status' => SalesOrderStatus::COMPLETED->value]);

    $this->actingAs($actor)->getJson(route('sales-orders.show', $order))->assertSuccessful();
});

it('keeps completed reception history immutable for a superadministrator with global store access', function () {
    requireCurrentAuthorityPipeline('reception-orders.show');
    requireCurrentAuthorityPipeline('reception-orders.cancel');

    $actor = User::factory()->create(['status' => 'active']);
    $actor->assignRole(RolesEnum::ADMIN);
    $store = Store::factory()->create(['status' => 'active']);
    $vendor = Vendor::factory()->create();
    $variant = ProductVariant::factory()->create(['product_id' => Product::factory()]);
    $unit = ProductVariantUnit::query()->create([
        'product_variant_id' => $variant->id, 'type' => 'purchase', 'name' => 'Box',
        'conversion_factor' => 10, 'status' => 'active', 'sort_order' => 1,
    ]);
    $catalog = Catalog::factory()->create([
        'vendor_id' => $vendor->id, 'product_variant_id' => $variant->id, 'unit_id' => $unit->id,
    ]);
    $purchase = PurchaseOrder::factory()->create([
        'user_id' => $actor->id, 'vendor_id' => $vendor->id, 'status' => PurchaseOrderStatus::APPROVED,
    ]);
    $item = PurchaseOrderProduct::query()->create([
        'purchase_order_id' => $purchase->id, 'product_variant_id' => $variant->id,
        'catalog_id' => $catalog->id, 'unit_id' => $unit->id,
        'quantity' => 1, 'price' => 10, 'total' => 10,
    ]);
    $service = app(ReceptionOrderService::class);
    $reception = $service->create([
        'purchase_order_id' => $purchase->id,
        'store_id' => $store->id,
        'items' => [[
            'purchase_order_item_id' => $item->id,
            'batches' => [['purchase_unit_quantity' => 1, 'loose_unit_quantity' => 0]],
        ]],
    ], $actor);
    $reception = $service->complete($reception, $actor);
    $batch = Batch::query()->where('reception_order_id', $reception->id)->sole();
    $beforeLines = $reception->lineItems()->orderBy('id')->get()->map(fn ($row) => $row->getRawOriginal())->all();
    $beforeAllocations = $reception->lineItems->flatMap(
        fn ($line) => $line->batchAllocations->map(fn ($row) => $row->getRawOriginal()),
    )->all();
    $beforePurchase = PurchaseOrder::query()->findOrFail($purchase->id)->getRawOriginal();
    $beforeReception = $reception->getRawOriginal();
    $beforeBatch = $batch->getRawOriginal();
    $beforeVariant = ProductVariant::query()->findOrFail($variant->id)->getRawOriginal();
    $beforeBatches = Batch::query()->where('reception_order_id', $reception->id)->count();
    expect($beforeBatches)->toBe(1)
        ->and($beforeLines)->toHaveCount(1)
        ->and($beforeAllocations)->toHaveCount(1);

    expect($actor->stores()->exists())->toBeFalse()
        ->and($actor->hasRole(RolesEnum::ADMIN))->toBeTrue()
        ->and($reception->status)->toBe('completed');
    $this->actingAs($actor)->getJson(route('reception-orders.show', $reception))->assertSuccessful();
    $this->from(route('reception-orders.show', $reception))
        ->patch(route('reception-orders.cancel', $reception))
        ->assertRedirect(route('reception-orders.show', $reception))
        ->assertSessionHasErrors('status');

    expect(ReceptionOrder::query()->findOrFail($reception->id)->getRawOriginal())->toBe($beforeReception)
        ->and(PurchaseOrder::query()->findOrFail($purchase->id)->getRawOriginal())->toBe($beforePurchase)
        ->and(Batch::query()->findOrFail($batch->id)->getRawOriginal())->toBe($beforeBatch)
        ->and(ProductVariant::query()->findOrFail($variant->id)->getRawOriginal())->toBe($beforeVariant)
        ->and(Batch::query()->where('reception_order_id', $reception->id)->count())->toBe($beforeBatches)
        ->and($reception->lineItems()->orderBy('id')->get()->map(fn ($row) => $row->getRawOriginal())->all())->toBe($beforeLines)
        ->and($reception->lineItems()->with('batchAllocations')->get()->flatMap(
            fn ($line) => $line->batchAllocations->map(fn ($row) => $row->getRawOriginal()),
        )->all())->toBe($beforeAllocations);
});

it('does not let global user administration expose a reception in an unassigned store', function () {
    requireCurrentAuthorityPipeline('reception-orders.show');
    requireCurrentAuthorityPipeline('api.v1.users');

    $actor = User::factory()->create();
    $role = Role::create(['name' => 'synthetic-reception-reader', 'guard_name' => 'web']);
    $role->givePermissionTo(PermissionsEnum::USERS_VIEW, PermissionsEnum::USERS_EDIT, PermissionsEnum::RECEPTION_ORDERS_VIEW);
    $actor->assignRole($role);
    $assigned = Store::factory()->create(['status' => 'active']);
    $other = Store::factory()->create(['status' => 'active']);
    $actor->stores()->attach($assigned);
    $reception = ReceptionOrder::factory()->create(['store_id' => $other->id, 'status' => 'pending']);
    $before = ReceptionOrder::query()->whereKey($reception->getKey())->firstOrFail()->getRawOriginal();

    $this->actingAs($actor)->getJson(route('api.v1.users'))->assertSuccessful();
    $response = $this->getJson(route('reception-orders.show', $reception));

    expect($response->status())->toBeIn([403, 404])
        ->and(ReceptionOrder::query()->findOrFail($reception->id)->getRawOriginal())->toBe($before);
});
