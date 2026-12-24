<?php

declare(strict_types=1);

use App\Enums\PermissionsEnum as Grant;
use App\Enums\RolesEnum;
use App\Enums\SalesOrderStatus;
use App\Models\Batch;
use App\Models\Customer;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\SalesOrder;
use App\Models\SalesOrderItem;
use App\Models\Store;
use App\Models\User;
use Illuminate\Support\Facades\Route;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function (): void {
    $this->withoutVite();
});

it('scopes Administration search rows, totals and store choices before pagination', function (): void {
    $actor = User::factory()->create()->givePermissionTo(Grant::SALES_VIEW);
    [$first, $second, $foreign] = Store::factory()->count(3)->create(['status' => 'active'])->all();
    $customer = Customer::factory()->create(['first_name' => 'SyntheticSaleAccess']);
    $own = SalesOrder::factory()->for($first)->for($actor)->for($customer)->create();
    SalesOrder::factory()->for($second)->for($actor)->for($customer)->create();
    SalesOrder::factory()->for($foreign)->for($actor)->for($customer)->create();
    SalesOrder::factory()->for($first)->for($customer)->create();
    $url = route('sales-orders', ['search' => 'SyntheticSaleAccess', 'per_page' => 1]);

    $this->actingAs($actor)->get($url)->assertOk()->assertInertia(fn (Assert $page) => $page
        ->has('stores', 0)->has('orders.data', 0)->where('orders.meta.total', 0));

    $actor->stores()->attach($first);
    $this->get($url)->assertOk()->assertInertia(fn (Assert $page) => $page
        ->has('stores', 1)->where('stores.0.id', $first->id)
        ->where('orders.data.0.id', $own->id)->where('orders.meta.total', 1));

    $actor->stores()->attach($second);
    $this->get($url)->assertOk()->assertInertia(fn (Assert $page) => $page
        ->has('stores', 2)->has('orders.data', 1)->where('orders.meta.total', 2));

    $actor->givePermissionTo(Grant::SALES_VIEW_ALL);
    $this->get($url)->assertOk()->assertInertia(fn (Assert $page) => $page
        ->has('stores', 2)->has('orders.data', 1)->where('orders.meta.total', 3));
    $this->getJson(route('sales-orders', ['store_id' => $foreign->id, 'search' => 'SyntheticSaleAccess']))
        ->assertForbidden()->assertJsonMissingPath('props.orders');
});

it('separates saved-sale consultation from view-all and management in Administration', function (): void {
    $store = Store::factory()->create(['status' => 'active']);
    $actor = User::factory()->create()->givePermissionTo(Grant::SALES_VIEW_ALL);
    $actor->stores()->attach($store);
    $own = SalesOrder::factory()->for($store)->for($actor)->create(['status' => SalesOrderStatus::COMPLETED]);
    $peer = SalesOrder::factory()->for($store)->create(['status' => SalesOrderStatus::COMPLETED]);
    $draft = SalesOrder::factory()->for($store)->create();

    $this->actingAs($actor)->getJson(route('sales-orders'))->assertForbidden();
    $this->getJson(route('sales-orders.show', $peer))->assertForbidden()->assertJsonMissingPath('props.order');

    $actor->syncPermissions([Grant::SALES_VIEW]);
    $this->get(route('sales-orders.show', $own))->assertOk()->assertInertia(fn (Assert $page) => $page->where('order.id', $own->id));
    $this->getJson(route('sales-orders.show', $peer))->assertForbidden()->assertJsonMissingPath('props.order');

    $actor->givePermissionTo(Grant::SALES_VIEW_ALL);
    $this->get(route('sales-orders.show', $peer))->assertOk()->assertInertia(fn (Assert $page) => $page->where('order.id', $peer->id));
    $this->getJson(route('sales-orders.edit', $draft))->assertForbidden()->assertJsonMissingPath('props.order');
    $this->patchJson(route('sales-orders.cancel', $draft), ['reason' => 'Synthetic request'])->assertForbidden();
    expect($draft->refresh()->status)->toBe(SalesOrderStatus::DRAFT);
});

it('rejects direct editor reads and writes before processing an inaccessible sale', function (string $surface, string $scope): void {
    $store = Store::factory()->create(['status' => 'active']);
    $actor = User::factory()->create()->givePermissionTo(Grant::SALES_MANAGE);
    if ($scope !== 'foreign store') {
        $actor->stores()->attach($store);
    }
    if ($scope !== 'no base consultation') {
        $actor->givePermissionTo(Grant::SALES_VIEW);
    }
    if ($scope === 'foreign store') {
        $actor->givePermissionTo(Grant::SALES_VIEW_ALL);
    }

    $draft = SalesOrder::factory()->for($store)
        ->for($scope === 'peer without view-all' ? User::factory() : $actor)
        ->create(['notes' => 'Original draft', 'tax_rate_snapshot' => '0', 'monetary_precision' => 2]);
    $variant = ProductVariant::factory()->for(Product::factory())->create();
    $item = SalesOrderItem::factory()->for($draft)->for($variant)->create(['quantity' => 2]);
    $batch = Batch::factory()->for($variant)->for($store)->create([
        'initial_quantity' => 10, 'remaining_quantity' => 10, 'status' => 'active',
    ]);
    $payload = [
        'is_walk_in' => true,
        'discount_type' => 'flat',
        'discount_value' => '0',
        'notes' => 'Unauthorized update',
        'items' => [['product_variant_id' => $item->product_variant_id, 'quantity' => 3, 'unit_price' => '25.00']],
    ];

    $this->actingAs($actor);
    match ($surface) {
        'edit' => $this->getJson(route('sales-orders.edit', $draft))->assertForbidden()->assertJsonMissingPath('props.order'),
        'update' => $this->putJson(route('sales-orders.update', $draft), $payload)->assertForbidden(),
        'cancel' => $this->patchJson(route('sales-orders.cancel', $draft), ['reason' => 'Unauthorized cancel'])->assertForbidden(),
        'validate' => $this->patchJson(route('sales-orders.validate', $draft))->assertForbidden(),
        default => throw new LogicException('Unknown request surface: ' . $surface),
    };

    expect($draft->refresh()->status)->toBe(SalesOrderStatus::DRAFT)
        ->and($draft->notes)->toBe('Original draft')
        ->and($draft->items()->sole()->quantity)->toBe(2)
        ->and($draft->payments()->count())->toBe(0)
        ->and($draft->items()->sole()->stockAllocations()->count())->toBe(0)
        ->and($batch->refresh()->remaining_quantity)->toBe(10);
})->with([
    'edit without base consultation' => ['edit', 'no base consultation'],
    'edit outside store scope' => ['edit', 'foreign store'],
    'edit peer without view-all' => ['edit', 'peer without view-all'],
    'update outside store scope' => ['update', 'foreign store'],
    'cancel without base consultation' => ['cancel', 'no base consultation'],
    'validate peer without view-all' => ['validate', 'peer without view-all'],
]);

it('requires create independently of management for the Administration form and POST', function (string $path): void {
    $store = Store::factory()->create(['status' => 'active']);
    $actor = User::factory()->create()->givePermissionTo(Grant::SALES_MANAGE);
    $actor->stores()->attach($store);
    $variant = ProductVariant::factory()->for(Product::factory())->create();

    $this->actingAs($actor);
    if ($path === 'form') {
        $this->getJson(route('sales-orders.create'))->assertForbidden()->assertJsonMissingPath('props.stores');
    } else {
        $this->postJson(route('sales-orders.store'), [
            'store_id' => $store->id,
            'items' => [['product_variant_id' => $variant->id, 'quantity' => 1, 'unit_price' => '25.00']],
        ])->assertForbidden();
        $this->assertDatabaseCount('sales_orders', 0);
    }
})->with(['form', 'POST']);

it('shows only eligible stores on the form to a creator or an unassigned superadministrator', function (bool $administrator): void {
    $active = Store::factory()->create(['status' => 'active']);
    $inactive = Store::factory()->create(['status' => 'inactive']);
    $actor = User::factory()->create();
    if ($administrator) {
        $actor->assignRole(RolesEnum::ADMIN);
    } else {
        $actor->givePermissionTo(Grant::SALES_CREATE);
        $actor->stores()->attach([$active->id, $inactive->id]);
    }

    $this->actingAs($actor)->get(route('sales-orders.create'))->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('SalesOrders/Create/Index')->has('stores', 1)->where('stores.0.id', $active->id));
})->with(['create only' => [false], 'unassigned superadministrator' => [true]]);

it('confirms a create-only save without opening or returning the saved sale', function (): void {
    $store = Store::factory()->create(['status' => 'active']);
    $actor = User::factory()->create()->givePermissionTo(Grant::SALES_CREATE);
    $actor->stores()->attach($store);
    $variant = ProductVariant::factory()->for(Product::factory())->create();

    $response = $this->actingAs($actor)->from(route('sales-orders.create'))->post(route('sales-orders.store'), [
        'store_id' => $store->id,
        'items' => [['product_variant_id' => $variant->id, 'quantity' => 1, 'unit_price' => '25.00']],
    ])->assertRedirect()->assertSessionHasNoErrors()->assertSessionHas('success', 'Sales order created successfully.');

    $order = SalesOrder::query()->sole();
    expect($order->user_id)->toBe($actor->id)->and($order->store_id)->toBe($store->id);
    expect($response->headers->get('Location'))->not->toContain(route('sales-orders.show', $order));
    $response->assertDontSee(route('sales-orders.show', $order));
    $this->getJson(route('sales-orders.show', $order))->assertForbidden()->assertJsonMissingPath('props.order');
    $this->getJson(route('sales-orders.edit', $order))->assertForbidden()->assertJsonMissingPath('props.order');
});

it('creates in an eligible store by direct POST as an unassigned superadministrator', function (): void {
    $store = Store::factory()->create(['status' => 'active']);
    $actor = User::factory()->create()->assignRole(RolesEnum::ADMIN);
    $variant = ProductVariant::factory()->for(Product::factory())->create();

    $this->actingAs($actor)->post(route('sales-orders.store'), [
        'store_id' => $store->id,
        'items' => [['product_variant_id' => $variant->id, 'quantity' => 1, 'unit_price' => '25.00']],
    ])->assertRedirect()->assertSessionHasNoErrors()->assertSessionHas('success', 'Sales order created successfully.');

    $order = SalesOrder::query()->sole();
    expect($order->user_id)->toBe($actor->id)
        ->and($order->store_id)->toBe($store->id)
        ->and($order->items()->sole()->product_variant_id)->toBe($variant->id);
});

it('rechecks the chosen store on direct create even if an old form submitted it', function (string $scope): void {
    $store = Store::factory()->create(['status' => 'active']);
    $actor = User::factory()->create()->givePermissionTo(Grant::SALES_CREATE, Grant::SALES_MANAGE);
    $actor->stores()->attach($store);
    $variant = ProductVariant::factory()->for(Product::factory())->create();
    $this->actingAs($actor);
    match ($scope) {
        'revoked' => $actor->stores()->detach($store),
        'inactive' => $store->update(['status' => 'inactive']),
        default => throw new LogicException('Unknown store scope: ' . $scope),
    };

    $response = $this->postJson(route('sales-orders.store'), [
        'store_id' => $store->id,
        'items' => [['product_variant_id' => $variant->id, 'quantity' => 1, 'unit_price' => '25.00']],
    ]);
    expect($response->getStatusCode())->toBeIn([403, 422]);
    $response->assertJsonMissingPath('data');
    $this->assertDatabaseCount('sales_orders', 0);
})->with(['revoked', 'inactive']);

it('applies store and permission revocations and account inactivation on the next request', function (string $revocation, int $status): void {
    $actor = User::factory()->create()->givePermissionTo(Grant::SALES_VIEW, Grant::SALES_MANAGE);
    $store = Store::factory()->create(['status' => 'active']);
    $actor->stores()->attach($store);
    $order = SalesOrder::factory()->for($store)->for($actor)->create(['origin' => 'administration']);
    $this->actingAs($actor)->get(route('sales-orders.edit', $order))->assertOk();

    $current = User::query()->findOrFail($actor->id);
    match ($revocation) {
        'assignment' => $current->stores()->detach($store),
        'permission' => $current->revokePermissionTo(Grant::SALES_VIEW),
        'account' => $current->update(['status' => 'inactive']),
        default => throw new LogicException('Unknown revocation: ' . $revocation),
    };

    $this->patchJson(route('sales-orders.cancel', $order), ['reason' => 'Stale editor'])->assertStatus($status);
    expect($order->refresh()->status)->toBe(SalesOrderStatus::DRAFT)
        ->and($order->cancellation_reason)->toBeNull();
})->with([
    'assignment' => ['assignment', 403],
    'permission' => ['permission', 403],
    'account' => ['account', 401],
]);

it('provides sale-only price and availability for the selected or original store with no inventory or POS grant', function (string $mode, int $stock): void {
    $store = Store::factory()->create(['status' => 'active']);
    $foreign = Store::factory()->create(['status' => 'active']);
    $identifier = 'SALE-ACCESS-VARIANT';
    $variant = ProductVariant::factory()->for(Product::factory())->create(['identifier' => $identifier, 'price' => '25.00', 'stock' => 45]);
    foreach ([[$store, 5], [$foreign, 40]] as [$location, $quantity]) {
        Batch::factory()->for($variant)->for($location)->create([
            'initial_quantity' => $quantity, 'remaining_quantity' => $quantity, 'status' => 'active', 'unit_cost' => '11.17',
        ]);
    }

    $actor = User::factory()->create()->givePermissionTo(...($mode === 'edit'
        ? [Grant::SALES_VIEW, Grant::SALES_MANAGE]
        : [Grant::SALES_CREATE]));
    $location = $mode === 'empty store' ? Store::factory()->create(['status' => 'active']) : $store;
    $actor->stores()->attach($location);
    $context = $mode === 'edit'
        ? ['sales_order_id' => SalesOrder::factory()->for($actor)->for($store)->create(['origin' => 'administration'])->id]
        : ['store_id' => $location->id];

    $query = ['filter' => $identifier, ...$context];
    $response = $this->actingAs($actor, 'sanctum')->getJson(salesAccessAdminSelectorUrl($query));
    $response->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $variant->id)
        ->assertJsonPath('data.0.stock', $stock)->assertJsonMissingPath('data.0.unit_cost')->assertJsonMissingPath('data.0.cost');
    expect((string) $response->json('data.0.price'))->toBeIn(['25', '25.00']);
    expect(route('api.v1.sales-orders.variants.search', $query))->toBe(salesAccessAdminSelectorUrl($query));
    $response->assertDontSee('11.17');
})->with([
    'create' => ['create', 5],
    'edit' => ['edit', 5],
    'empty store' => ['empty store', 0],
]);

it('fails closed for missing selector context, cross-store IDs, and conflicting edit store', function (string $context): void {
    [$store, $otherAssigned, $foreign] = Store::factory()->count(3)->create(['status' => 'active'])->all();
    $actor = User::factory()->create()->givePermissionTo(Grant::SALES_CREATE, Grant::SALES_VIEW, Grant::SALES_MANAGE);
    $actor->stores()->attach([$store->id, $otherAssigned->id]);
    $own = SalesOrder::factory()->for($actor)->for($store)->create(['origin' => 'administration']);
    $inaccessible = SalesOrder::factory()->for($actor)->for($foreign)->create();
    $peer = SalesOrder::factory()->for($store)->create();
    $identifier = 'SALE-ACCESS-VARIANT';
    ProductVariant::factory()->for(Product::factory())->create(['identifier' => $identifier, 'stock' => 45]);
    $query = match ($context) {
        'missing' => [],
        'foreign store' => ['store_id' => $foreign->id],
        'foreign sale' => ['sales_order_id' => $inaccessible->id],
        'peer sale' => ['sales_order_id' => $peer->id],
        'conflicting store' => ['sales_order_id' => $own->id, 'store_id' => $otherAssigned->id],
        default => throw new LogicException('Unknown selector context: ' . $context),
    };

    $response = $this->actingAs($actor, 'sanctum')->getJson(salesAccessAdminSelectorUrl(['filter' => $identifier, ...$query]));
    expect($response->getStatusCode())->toBeIn([400, 403, 404, 422]);
    $response->assertJsonMissingPath('data')->assertDontSee($identifier);
    expect(Route::has('api.v1.sales-orders.variants.search'))->toBeTrue();
})->with(['missing', 'foreign store', 'foreign sale', 'peer sale', 'conflicting store']);

/** @param array<string, int|string> $query */
function salesAccessAdminSelectorUrl(array $query): string
{
    // Let the HTTP request reach the application even before the named route exists.
    return url('/api/v1/sales-orders/variants/search') . '?' . http_build_query($query);
}
