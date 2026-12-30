<?php

declare(strict_types=1);

use App\Enums\PermissionsEnum;
use App\Enums\SalesOrderOrigin;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\SalesOrder;
use App\Models\SalesOrderItem;
use App\Models\Store;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function (): void {
    $this->withoutVite();
});

it('registers an active store with only its chosen name and code without assigning the creator', function (): void {
    $actor = User::factory()->create()->givePermissionTo(PermissionsEnum::STORE_CREATE);
    $name = 'Tienda  Álvarez';

    $response = $this->actingAs($actor)->post(route('stores.store'), ['name' => $name, 'code' => 'n01']);
    $response->assertRedirect()->assertSessionHasNoErrors();

    $store = Store::query()->where('code', 'N01')->firstOrFail();
    $response->assertRedirect(route('stores.edit', $store));
    expect($store)->name->toBe($name)->status->toBe('active');
    foreach (['address', 'city', 'state', 'zip_code', 'phone', 'email'] as $field) {
        expect($store->getAttribute($field))->toBeNull();
    }
    expect($actor->stores()->exists())->toBeFalse();
});

it('rejects equivalent names and existing codes reserved by a different store', function (string $status, bool $archived): void {
    $actor = User::factory()->create()->givePermissionTo(PermissionsEnum::STORE_CREATE);
    $owner = Store::factory()->create(['name' => 'Tienda Álvarez', 'code' => 'R01', 'status' => $status]);
    if ($archived) {
        $owner->delete();
    }
    $count = Store::withTrashed()->count();

    $this->actingAs($actor)->from(route('stores.create'))->post(route('stores.store'), [
        'name' => ' TIENDA  ALVAREZ ',
        'code' => 'r01',
        'status' => 'active',
    ])->assertRedirect(route('stores.create'))->assertSessionHasErrors(['name', 'code']);

    expect(Store::withTrashed()->count())->toBe($count)
        ->and($owner->refresh())->name->toBe('Tienda Álvarez')->code->toBe('R01')->status->toBe($status);
})->with([
    'active' => ['active', false],
    'inactive' => ['inactive', false],
    'archived' => ['active', true],
]);

it('keeps the current store identity on edit but rejects another store’s reserved values without saving', function (): void {
    $actor = User::factory()->create()->givePermissionTo(PermissionsEnum::STORE_EDIT);
    $store = Store::factory()->create(['name' => 'Sucursal Norte', 'code' => 'N01', 'status' => 'active']);
    $other = Store::factory()->create(['name' => 'Tienda Álvarez', 'code' => 'R01', 'status' => 'inactive']);
    $other->delete();

    $this->actingAs($actor)->put(route('stores.update', $store), [
        'name' => 'Sucursal Norte',
        'code' => 'N01',
        'status' => 'active',
    ])->assertRedirect(route('stores'))->assertSessionHasNoErrors();

    $this->from(route('stores.edit', $store))->put(route('stores.update', $store), [
        'name' => 'tienda  alvarez',
        'code' => 'r01',
        'status' => 'inactive',
    ])->assertRedirect(route('stores.edit', $store))->assertSessionHasErrors(['name', 'code']);

    $this->get(route('stores.edit', $store))->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('store.id', $store->id)
        ->where('store.name', 'Sucursal Norte')
        ->where('store.code', 'N01')
        ->where('store.status', 'active')
    );
});

it('reflects a corrected store in Administration sale list and detail without changing sale data', function (): void {
    $editor = User::factory()->create()->givePermissionTo(PermissionsEnum::STORE_EDIT);
    $viewer = User::factory()->create()->givePermissionTo(PermissionsEnum::SALES_VIEW, PermissionsEnum::SALES_VIEW_ALL);
    $store = Store::factory()->create(['name' => 'Tienda Norte', 'code' => 'N01', 'status' => 'active']);
    $viewer->stores()->attach($store);
    $sale = SalesOrder::factory()->for($viewer)->for($store)->create([
        'origin' => SalesOrderOrigin::ADMINISTRATION,
        'sub_total' => '31.50',
        'total' => '31.50',
    ]);
    $item = SalesOrderItem::factory()->for($sale)->create([
        'product_variant_id' => ProductVariant::factory()->for(Product::factory()),
        'quantity' => 3,
        'unit_price' => '10.50',
        'line_total' => '31.50',
    ]);
    $originalSale = $sale->refresh()->getRawOriginal();
    $originalItem = $item->refresh()->getRawOriginal();

    $this->actingAs($editor)->put(route('stores.update', $store), [
        'name' => 'Tiénda  Norte',
        'code' => 'north-2',
        'status' => 'active',
    ])->assertRedirect(route('stores'))->assertSessionHasNoErrors();

    $this->actingAs($viewer);
    foreach ([
        [route('sales-orders'), 'SalesOrders/Index', 'orders.data.0'],
        [route('sales-orders.show', $sale), 'SalesOrders/Show/Index', 'order'],
    ] as [$url, $component, $path]) {
        $this->get($url)->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component($component)
            ->where("$path.id", $sale->id)
            ->where("$path.store_id", $store->id)
            ->where("$path.store.id", $store->id)
            ->where("$path.store.name", 'Tiénda  Norte')
            ->where("$path.store.code", 'NORTH-2')
            ->where("$path.items.0.quantity", 3)
        );
    }

    expect($sale->refresh()->getRawOriginal())->toBe($originalSale)
        ->and($item->refresh()->getRawOriginal())->toBe($originalItem);
});
