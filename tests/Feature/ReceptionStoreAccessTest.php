<?php

declare(strict_types=1);

use App\Enums\PermissionsEnum;
use App\Enums\PurchaseOrderStatus;
use App\Enums\RolesEnum;
use App\Models\Batch;
use App\Models\Catalog;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderProduct;
use App\Models\ReceptionOrder;
use App\Models\ReceptionOrderBatchAllocation;
use App\Models\ReceptionOrderProduct;
use App\Models\Store;
use App\Models\User;
use App\Models\Vendor;
use App\Services\ReceptionOrderService;
use Illuminate\Testing\TestResponse;
use Symfony\Component\HttpFoundation\Response;

/** @return array{owner: User, vendor: Vendor, variant: ProductVariant, purchase: PurchaseOrder, line: PurchaseOrderProduct, a: Store, b: Store} */
function accessFixture(): array
{
    $owner = User::factory()->create();
    $vendor = Vendor::factory()->create();
    $variant = ProductVariant::factory()->for(Product::factory())->create(['has_expiration' => false]);
    $catalog = Catalog::factory()->create(['vendor_id' => $vendor->id, 'product_variant_id' => $variant->id]);
    $purchase = PurchaseOrder::factory()->create(['user_id' => $owner->id, 'vendor_id' => $vendor->id, 'status' => PurchaseOrderStatus::APPROVED]);
    $line = PurchaseOrderProduct::create(['purchase_order_id' => $purchase->id, 'product_variant_id' => $variant->id, 'catalog_id' => $catalog->id, 'quantity' => 10, 'price' => 10, 'total' => 100]);
    $a = Store::factory()->create(['name' => 'Assigned Store Alpha', 'status' => 'active']);
    $b = Store::factory()->create(['name' => 'Other Store Bravo', 'status' => 'active']);
    $owner->stores()->attach([$a->id, $b->id]);
    $owner->givePermissionTo(PermissionsEnum::RECEPTION_ORDERS_CREATE);

    return compact('owner', 'vendor', 'variant', 'purchase', 'line', 'a', 'b');
}

/** @return list<array{purchase_order_item_id: int, batches: list<array{purchase_unit_quantity: int, loose_unit_quantity: int}>}> */
function accessItems(PurchaseOrderProduct $line, int $quantity = 2): array
{
    return [['purchase_order_item_id' => $line->id, 'batches' => [['purchase_unit_quantity' => $quantity, 'loose_unit_quantity' => 0]]]];
}

/** @param array{owner: User, vendor: Vendor, variant: ProductVariant, purchase: PurchaseOrder, line: PurchaseOrderProduct, a: Store, b: Store} $fixture */
function accessPending(array $fixture, Store $store, int $quantity = 2): ReceptionOrder
{
    return app(ReceptionOrderService::class)->create([
        'purchase_order_id' => $fixture['purchase']->id,
        'store_id' => $store->id,
        'items' => accessItems($fixture['line'], $quantity),
    ], $fixture['owner']);
}

/**
 * @param  list<Store>  $stores
 * @param  list<PermissionsEnum>  $permissions
 */
function accessActor(array $stores, array $permissions): User
{
    $user = User::factory()->create();
    $user->stores()->attach(array_map(fn (Store $store) => $store->id, $stores));
    foreach ($permissions as $permission) {
        $user->givePermissionTo($permission);
    }

    return $user;
}

/** @param TestResponse<Response> $response */
function assertAccessDeniedSafely(TestResponse $response): void
{
    expect($response->status())->toBeIn([302, 303, 403, 404, 422]);
    if (in_array($response->status(), [302, 303], true)) {
        expect(session()->has('errors') || session()->has('error'))->toBeTrue();
    }
}

/**
 * @param  array{owner: User, vendor: Vendor, variant: ProductVariant, purchase: PurchaseOrder, line: PurchaseOrderProduct, a: Store, b: Store}  $f
 * @return array{array<int, mixed>, array<int, mixed>, array<int, mixed>, array<int, mixed>, mixed, string, string, string}
 */
function accessState(array $f): array
{
    return [
        ReceptionOrder::query()->orderBy('id')->get()->toArray(),
        ReceptionOrderProduct::query()->orderBy('id')->get()->toArray(),
        ReceptionOrderBatchAllocation::query()->orderBy('id')->get()->toArray(),
        Batch::query()->orderBy('id')->get()->toArray(),
        $f['variant']->refresh()->stock,
        $f['purchase']->refresh()->status->value,
        $f['line']->refresh()->received_quantity,
        $f['line']->refresh()->remaining_quantity,
    ];
}

it('scopes reception lists and filters before pagination for current assignments', function () {
    $f = accessFixture();
    $first = accessPending($f, $f['a']);
    $other = accessPending($f, $f['b']);
    $viewer = accessActor([], [PermissionsEnum::RECEPTION_ORDERS_VIEW]);

    $this->actingAs($viewer)->get(route('reception-orders'))->assertOk()->assertInertia(fn ($page) => $page
        ->component('ReceptionOrders/Index')->has('filters')->has('receptionOrders.meta.current_page')
        ->has('receptionOrders.meta.last_page')->has('receptionOrders.meta.per_page')
        ->where('receptionOrders.meta.total', 0)->has('receptionOrders.data', 0)->has('stores', 0));

    $viewer->stores()->attach($f['a']->id);
    $this->actingAs($viewer)->get(route('reception-orders', ['per_page' => 1]))->assertOk()->assertInertia(fn ($page) => $page
        ->where('receptionOrders.meta.total', 1)->where('receptionOrders.data.0.id', $first->id)
        ->has('stores', 1)->where('stores.0.id', $f['a']->id));
    $response = $this->get(route('reception-orders', ['store_id' => $f['b']->id]));
    $response->assertOk()->assertInertia(fn ($page) => $page->where('receptionOrders.meta.total', 0)->has('receptionOrders.data', 0));
    $response->assertDontSee('Other Store Bravo');
    $viewer->stores()->attach($f['b']->id);
    $this->get(route('reception-orders'))->assertOk()->assertInertia(fn ($page) => $page->where('receptionOrders.meta.total', 2));
    $this->get(route('reception-orders.show', $other))->assertOk();
    $viewer->stores()->detach($f['b']->id);
    $response = $this->getJson(route('reception-orders.show', $other));
    assertAccessDeniedSafely($response);
    $response->assertDontSee('Other Store Bravo');
    $this->get(route('reception-orders'))->assertInertia(fn ($page) => $page->where('receptionOrders.meta.total', 1));
});

it('ignores an invalid web list order direction and keeps the default newest-first order', function () {
    $f = accessFixture();
    $older = accessPending($f, $f['a']);
    $newer = accessPending($f, $f['a']);
    $older->forceFill(['created_at' => '2025-01-01 12:00:00'])->save();
    $newer->forceFill(['created_at' => '2025-01-02 12:00:00'])->save();
    $this->actingAs(accessActor([$f['a']], [PermissionsEnum::RECEPTION_ORDERS_VIEW]));
    $state = accessState($f);

    foreach ([[], ['order_direction' => 'invalid']] as $query) {
        $this->get(route('reception-orders', $query))->assertOk()->assertInertia(fn ($page) => $page
            ->component('ReceptionOrders/Index')
            ->where('receptionOrders.meta.total', 2)
            ->has('receptionOrders.data', 2)
            ->where('receptionOrders.data.0.id', $newer->id)
            ->where('receptionOrders.data.1.id', $older->id));
        expect(accessState($f))->toEqual($state);
    }
});

it('does not disclose replacement lots when a reception moves after route binding', function () {
    $f = accessFixture();
    $receipt = accessPending($f, $f['a']);
    $viewer = accessActor([$f['a']], [PermissionsEnum::RECEPTION_ORDERS_VIEW]);
    $editor = accessActor([$f['a'], $f['b']], [PermissionsEnum::RECEPTION_ORDERS_EDIT]);
    $this->actingAs($viewer)->get(route('reception-orders.show', $receipt))->assertOk();
    $path = route('reception-orders.show', $receipt);
    $replacement = accessItems($f['line'], 3);
    $replacement[0]['batches'][0]['batch_identifier'] = 'REPLACEMENT-LOT-BRAVO';
    $afterMove = null;
    $moved = false;

    // Simulate an authorized edit at the binding/read boundary without concurrent requests.
    ReceptionOrder::retrieved(function (ReceptionOrder $bound) use ($f, $receipt, $editor, $replacement, &$moved, &$afterMove): void {
        if ($moved || ! $bound->is($receipt)) {
            return;
        }
        $moved = true;
        expect((int) $bound->store_id)->toBe($f['a']->id);
        app(ReceptionOrderService::class)->update($bound, [
            'store_id' => $f['b']->id,
            'items' => $replacement,
        ], $editor);
        $afterMove = accessState($f);
    });

    $response = $this->getJson($path);
    expect($moved)->toBeTrue();
    $response->assertForbidden()->assertDontSee('Other Store Bravo')->assertDontSee('REPLACEMENT-LOT-BRAVO');
    expect((int) $receipt->refresh()->store_id)->toBe($f['b']->id)
        ->and($receipt->lineItems()->sole()->batchAllocations()->sole()->batch_identifier)->toBe('REPLACEMENT-LOT-BRAVO')
        ->and(accessState($f))->toEqual($afterMove);
});

it('requires both current origin and destination assignments for transfers without side effects', function () {
    $f = accessFixture();
    $fromA = accessPending($f, $f['a']);
    $fromB = accessPending($f, $f['b']);
    $actor = accessActor([$f['a']], [PermissionsEnum::RECEPTION_ORDERS_EDIT]);
    $state = accessState($f);
    foreach ([[$fromA, $f['b']], [$fromB, $f['a']]] as [$receipt, $destination]) {
        $response = $this->actingAs($actor)->putJson(route('reception-orders.update', $receipt), [
            'store_id' => $destination->id, 'items' => accessItems($f['line']),
        ]);
        assertAccessDeniedSafely($response);
        expect(accessState($f))->toEqual($state);
    }
    $actor->stores()->attach($f['b']->id);
    $this->actingAs($actor)->put(route('reception-orders.update', $fromB), [
        'store_id' => $f['a']->id, 'items' => accessItems($f['line']),
    ])->assertRedirect()->assertSessionHasNoErrors();
    expect($fromB->refresh()->store_id)->toBe($f['a']->id);
});

it('denies out-of-scope preparation, edit and management after assignment changes', function () {
    $f = accessFixture();
    $receipt = accessPending($f, $f['b']);
    $actor = accessActor([$f['b']], [PermissionsEnum::RECEPTION_ORDERS_CREATE, PermissionsEnum::RECEPTION_ORDERS_EDIT, PermissionsEnum::RECEPTION_ORDERS_MANAGE]);
    $this->actingAs($actor)->get(route('reception-orders.edit', $receipt))->assertOk();
    $actor->stores()->detach($f['b']->id);
    $state = accessState($f);
    foreach ([
        fn () => $this->getJson(route('reception-orders.edit', $receipt)),
        fn () => $this->postJson(route('reception-orders.store'), ['purchase_order_id' => $f['purchase']->id, 'store_id' => $f['b']->id, 'items' => accessItems($f['line'], 1)]),
        fn () => $this->putJson(route('reception-orders.update', $receipt), ['store_id' => $f['b']->id, 'items' => accessItems($f['line'])]),
        fn () => $this->patchJson(route('reception-orders.complete', $receipt)),
        fn () => $this->patchJson(route('reception-orders.cancel', $receipt)),
    ] as $request) {
        $response = $request();
        assertAccessDeniedSafely($response);
        $response->assertDontSee('Other Store Bravo');
        expect(accessState($f))->toEqual($state);
    }
});

it('does not let a view or edit grant substitute for other action grants', function () {
    $f = accessFixture();
    $receipt = accessPending($f, $f['a']);
    $viewer = accessActor([$f['a']], [PermissionsEnum::RECEPTION_ORDERS_VIEW]);
    $this->actingAs($viewer)->get(route('reception-orders'))->assertOk()->assertInertia(fn ($page) => $page->where('receptionOrders.meta.total', 1));
    $this->actingAs($viewer)->get(route('reception-orders.show', $receipt))->assertOk();
    $this->getJson(route('reception-orders.create'))->assertForbidden();
    $this->getJson(route('reception-orders.edit', $receipt))->assertForbidden();
    $this->patchJson(route('reception-orders.cancel', $receipt))->assertForbidden();
    $editor = accessActor([$f['a']], [PermissionsEnum::RECEPTION_ORDERS_EDIT]);
    $this->actingAs($editor)->get(route('reception-orders.edit', $receipt))->assertOk();
    $this->put(route('reception-orders.update', $receipt), ['store_id' => $f['a']->id, 'items' => accessItems($f['line'], 3)])
        ->assertRedirect()->assertSessionHasNoErrors();
    expect((float) $receipt->refresh()->lineItems()->sole()->quantity)->toBe(3.0);
    $this->getJson(route('reception-orders.show', $receipt))->assertForbidden();
    $this->postJson(route('reception-orders.store'), ['purchase_order_id' => $f['purchase']->id, 'store_id' => $f['a']->id, 'items' => accessItems($f['line'], 1)])->assertForbidden();
    $this->patchJson(route('reception-orders.complete', $receipt))->assertForbidden();
});

it('denies every other action family for an actor with exactly one reception grant', function (PermissionsEnum $permission, string $allowed) {
    $f = accessFixture();
    $receipt = accessPending($f, $f['a']);
    $actor = accessActor([$f['a']], [$permission]);
    $this->actingAs($actor);
    $state = accessState($f);
    $requests = [
        'view' => [
            fn () => $this->getJson(route('reception-orders')),
            fn () => $this->getJson(route('reception-orders.show', $receipt)),
        ],
        'create' => [
            fn () => $this->getJson(route('reception-orders.create')),
            fn () => $this->postJson(route('reception-orders.store'), ['purchase_order_id' => $f['purchase']->id, 'store_id' => $f['a']->id, 'items' => accessItems($f['line'], 1)]),
        ],
        'edit' => [
            fn () => $this->getJson(route('reception-orders.edit', $receipt)),
            fn () => $this->putJson(route('reception-orders.update', $receipt), ['store_id' => $f['a']->id, 'items' => accessItems($f['line'])]),
        ],
        'manage' => [
            fn () => $this->patchJson(route('reception-orders.complete', $receipt)),
            fn () => $this->patchJson(route('reception-orders.cancel', $receipt)),
        ],
    ];
    foreach ($requests as $family => $familyRequests) {
        if ($family === $allowed) {
            continue;
        }
        foreach ($familyRequests as $request) {
            $request()->assertForbidden();
            expect(accessState($f))->toEqual($state);
        }
    }
})->with([
    'view' => [PermissionsEnum::RECEPTION_ORDERS_VIEW, 'view'],
    'create' => [PermissionsEnum::RECEPTION_ORDERS_CREATE, 'create'],
    'edit' => [PermissionsEnum::RECEPTION_ORDERS_EDIT, 'edit'],
    'manage' => [PermissionsEnum::RECEPTION_ORDERS_MANAGE, 'manage'],
]);

it('preserves assigned retired history but allows correction only to eligible destinations', function (string $retirement) {
    $f = accessFixture();
    $receipt = accessPending($f, $f['b']);
    $active = accessPending($f, $f['a']);
    if ($retirement === 'inactive') {
        $f['b']->update(['status' => 'inactive']);
    } else {
        $f['b']->delete();
    }
    $actor = accessActor([$f['a'], $f['b']], [PermissionsEnum::RECEPTION_ORDERS_VIEW, PermissionsEnum::RECEPTION_ORDERS_CREATE, PermissionsEnum::RECEPTION_ORDERS_EDIT, PermissionsEnum::RECEPTION_ORDERS_MANAGE]);
    $this->actingAs($actor)->get(route('reception-orders', ['store_id' => $f['b']->id]))
        ->assertOk()->assertInertia(fn ($page) => $page->where('receptionOrders.meta.total', 1)->where('stores.1.id', $f['b']->id)->where('stores.1.name', 'Other Store Bravo'));
    $this->get(route('reception-orders.show', $receipt))->assertOk()->assertSee('Other Store Bravo');
    $this->get(route('reception-orders.create'))->assertOk()->assertInertia(fn ($page) => $page->has('stores', 1)->where('stores.0.id', $f['a']->id));
    $before = accessState($f);
    assertAccessDeniedSafely($this->patchJson(route('reception-orders.complete', $receipt)));
    expect(accessState($f))->toEqual($before);
    assertAccessDeniedSafely($this->postJson(route('reception-orders.store'), [
        'purchase_order_id' => $f['purchase']->id, 'store_id' => $f['b']->id, 'items' => accessItems($f['line'], 1),
    ]));
    expect(accessState($f))->toEqual($before);
    assertAccessDeniedSafely($this->putJson(route('reception-orders.update', $active), [
        'store_id' => $f['b']->id, 'items' => accessItems($f['line']),
    ]));
    expect(accessState($f))->toEqual($before);
    $this->put(route('reception-orders.update', $receipt), ['store_id' => $f['a']->id, 'items' => accessItems($f['line'])])
        ->assertRedirect()->assertSessionHasNoErrors();
    expect($receipt->refresh()->store_id)->toBe($f['a']->id);
})->with(['inactive', 'archived']);

it('keeps action grants independent and closes a fully received purchase with manage alone', function () {
    $f = accessFixture();
    $creator = accessActor([$f['a']], [PermissionsEnum::RECEPTION_ORDERS_CREATE]);
    $this->actingAs($creator)->get(route('reception-orders.create'))->assertOk();
    $this->post(route('reception-orders.store'), [
        'purchase_order_id' => $f['purchase']->id, 'store_id' => $f['a']->id, 'items' => accessItems($f['line'], 10),
    ])->assertRedirect()->assertSessionHasNoErrors();
    $receipt = ReceptionOrder::query()->sole();
    $state = accessState($f);
    $this->getJson(route('reception-orders.show', $receipt))->assertForbidden();
    $this->getJson(route('reception-orders.edit', $receipt))->assertForbidden();
    $this->patchJson(route('reception-orders.complete', $receipt))->assertForbidden();
    $this->patchJson(route('reception-orders.cancel', $receipt))->assertForbidden();
    expect(accessState($f))->toEqual($state);
    $manager = accessActor([$f['a']], [PermissionsEnum::RECEPTION_ORDERS_MANAGE]);
    $this->actingAs($manager)->getJson(route('reception-orders.show', $receipt))->assertForbidden();
    $this->patch(route('reception-orders.complete', $receipt))->assertRedirect()->assertSessionHasNoErrors();
    expect($receipt->refresh()->status)->toBe('completed')
        ->and($f['purchase']->refresh()->status)->toBe(PurchaseOrderStatus::CLOSED)
        ->and((float) $f['variant']->refresh()->stock)->toBe(10.0)
        ->and(Batch::query()->where('reception_order_id', $receipt->id)->count())->toBe(1);
});

it('permits cancellation of assigned retired history without stock entry', function () {
    $f = accessFixture();
    $receipt = accessPending($f, $f['a']);
    $f['a']->update(['status' => 'inactive']);
    $manager = accessActor([$f['a']], [PermissionsEnum::RECEPTION_ORDERS_MANAGE]);
    $this->actingAs($manager)->patch(route('reception-orders.cancel', $receipt))->assertRedirect()->assertSessionHasNoErrors();
    expect($receipt->refresh()->status)->toBe('cancelled')
        ->and(Batch::query()->count())->toBe(0)
        ->and((float) $f['variant']->refresh()->stock)->toBe(0.0)
        ->and((float) $f['line']->refresh()->received_quantity)->toBe(0.0)
        ->and(app(ReceptionOrderService::class)->getClaimedQuantities($f['purchase']))->toBe([]);
});

it('lets an assigned manager cancel at an archived store without receiving stock', function () {
    $f = accessFixture();
    $receipt = accessPending($f, $f['a']);
    $manager = accessActor([$f['a']], [PermissionsEnum::RECEPTION_ORDERS_MANAGE]);
    $f['a']->delete();
    $state = accessState($f);
    expect(app(ReceptionOrderService::class)->getClaimedQuantities($f['purchase']))->not->toBeEmpty();

    $this->actingAs($manager)->patch(route('reception-orders.cancel', $receipt))
        ->assertRedirect()->assertSessionHasNoErrors();

    expect($receipt->refresh()->status)->toBe('cancelled')
        ->and((int) $receipt->store_id)->toBe($f['a']->id)
        ->and(array_slice(accessState($f), 1))->toEqual(array_slice($state, 1))
        ->and(app(ReceptionOrderService::class)->getClaimedQuantities($f['purchase']))->toBe([]);
});

it('lets an unassigned superadministrator consult retired history and operate in an active store', function () {
    $f = accessFixture();
    $active = accessPending($f, $f['a']);
    $retired = accessPending($f, $f['b']);
    $f['b']->update(['status' => 'inactive']);
    $admin = User::factory()->create();
    $admin->assignRole(RolesEnum::ADMIN);
    $this->actingAs($admin)->get(route('reception-orders'))->assertOk()->assertInertia(fn ($page) => $page->where('receptionOrders.meta.total', 2));
    $this->get(route('reception-orders.show', $retired))->assertOk();
    $before = accessState($f);
    assertAccessDeniedSafely($this->patchJson(route('reception-orders.complete', $retired)));
    expect(accessState($f))->toEqual($before);
    assertAccessDeniedSafely($this->postJson(route('reception-orders.store'), [
        'purchase_order_id' => $f['purchase']->id, 'store_id' => $f['b']->id, 'items' => accessItems($f['line'], 1),
    ]));
    expect(accessState($f))->toEqual($before);
    assertAccessDeniedSafely($this->putJson(route('reception-orders.update', $active), [
        'store_id' => $f['b']->id, 'items' => accessItems($f['line']),
    ]));
    expect(accessState($f))->toEqual($before);
    $this->put(route('reception-orders.update', $retired), ['store_id' => $f['a']->id, 'items' => accessItems($f['line'])])
        ->assertRedirect()->assertSessionHasNoErrors();
    expect($retired->refresh()->store_id)->toBe($f['a']->id);
    $this->post(route('reception-orders.store'), [
        'purchase_order_id' => $f['purchase']->id, 'store_id' => $f['a']->id, 'items' => accessItems($f['line'], 1),
    ])->assertRedirect()->assertSessionHasNoErrors();
    expect(ReceptionOrder::query()->where('user_id', $admin->id)->where('store_id', $f['a']->id)->count())->toBe(1);
    $this->patch(route('reception-orders.complete', $active))->assertRedirect()->assertSessionHasNoErrors();
    expect($active->refresh()->status)->toBe('completed');
});
