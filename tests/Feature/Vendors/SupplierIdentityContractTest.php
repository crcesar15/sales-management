<?php

declare(strict_types=1);

use App\Enums\PermissionsEnum;
use App\Enums\RolesEnum;
use App\Models\Catalog;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\ReplacementCostEvent;
use App\Models\User;
use App\Models\Vendor;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Activitylog\Models\Activity;

beforeEach(function () {
    $admin = User::factory()->create();
    $admin->assignRole(RolesEnum::ADMIN);
    $this->actingAs($admin);
});

/** @return array{vendors: array<array<string, mixed>>, audit: array<array<string, mixed>>} */
function supplierIdentityWriteState(): array
{
    // Compare all rows as well as their counts, including attributes not exposed by the UI.
    return [
        'vendors' => Vendor::query()->orderBy('id')->get()->map->getRawOriginal()->all(),
        'audit' => Activity::query()->orderBy('id')->get()->map->getRawOriginal()->all(),
    ];
}

dataset('supplier identity reservation statuses', ['active', 'inactive', 'archived']);

it('rejects creating a normalized duplicate of an existing :dataset supplier', function (string $status) {
    Vendor::factory()->create(['fullname' => 'Distribuidora Álvarez', 'status' => $status]);
    $before = supplierIdentityWriteState();
    $form = route('vendors.create');

    $this->from($form)->post(route('vendors.store'), [
        'fullname' => ' DISTRIBUIDORA  ALVAREZ ',
        'status' => 'active',
    ], ['X-Inertia' => 'true'])
        ->assertStatus(302)
        ->assertRedirect($form)
        ->assertSessionHasErrors('fullname');

    expect(supplierIdentityWriteState())->toBe($before);
})->with('supplier identity reservation statuses');

it('rejects renaming another supplier to the normalized name of a :dataset supplier', function (string $status) {
    Vendor::factory()->create(['fullname' => 'Distribuidora Álvarez', 'status' => $status]);
    $target = Vendor::factory()->create(['fullname' => 'Comercial del Valle', 'status' => 'active']);
    $before = supplierIdentityWriteState();
    $form = route('vendors.edit', $target);

    $this->from($form)->put(route('vendors.update', $target), [
        'fullname' => ' DISTRIBUIDORA  ALVAREZ ',
        'status' => 'active',
    ], ['X-Inertia' => 'true'])
        ->assertStatus(303)
        ->assertRedirect($form)
        ->assertSessionHasErrors('fullname');

    expect(supplierIdentityWriteState())->toBe($before);
})->with('supplier identity reservation statuses');

it('creates through Inertia without email and allows a supplier to correct its own display spelling', function () {
    $this->get(route('vendors.create'))->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('Vendors/Create/Index'));

    $this->post(route('vendors.store'), [
        'fullname' => 'DISTRIBUIDORA ALVAREZ',
        'status' => 'active',
    ], ['X-Inertia' => 'true'])->assertStatus(302)->assertSessionHasNoErrors();
    $create = $this->post(route('vendors.store'), [
        'fullname' => 'Comercial del Valle',
        'status' => 'inactive',
    ], ['X-Inertia' => 'true'])->assertStatus(302)->assertSessionHasNoErrors();

    $list = $this->getJson('/api/v1/vendors?order_by=fullname')->assertOk()->assertJsonPath('meta.total', 2);
    /** @var list<array{id: int, fullname: string, email: ?string}> $data */
    $data = $list->json('data');
    $suppliers = collect($data);
    $original = $suppliers->sole('fullname', 'DISTRIBUIDORA ALVAREZ');
    $other = $suppliers->sole('fullname', 'Comercial del Valle');
    expect($original['email'])->toBeNull()->and($other['email'])->toBeNull();
    $create->assertRedirect(route('vendors.catalog', $other['id']));
    $id = $original['id'];

    $this->get(route('vendors.edit', $id))->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('Vendors/Edit/Index')
        ->where('vendor.id', $id)
        ->where('vendor.fullname', 'DISTRIBUIDORA ALVAREZ'));

    $displayName = 'Distribuidora  Álvarez';
    $this->put(route('vendors.update', $id), [
        'fullname' => $displayName,
        'status' => 'active',
    ], ['X-Inertia' => 'true'])->assertStatus(303)->assertRedirect(route('vendors'))->assertSessionHasNoErrors();

    $this->getJson("/api/v1/vendors/{$id}")->assertOk()
        ->assertJsonPath('id', $id)->assertJsonPath('fullname', $displayName)->assertJsonPath('email', null);
    $this->getJson('/api/v1/vendors?order_by=fullname')->assertOk()->assertJsonPath('meta.total', 2);
});

it('rejects another supplier using the email of a :dataset supplier', function (string $status) {
    $email = 'representative@example.test';
    Vendor::factory()->create(['email' => $email, 'status' => $status]);
    $target = Vendor::factory()->create(['fullname' => 'Comercial del Valle', 'email' => 'original@example.test']);
    $before = supplierIdentityWriteState();
    $payload = ['fullname' => 'New Display Name', 'email' => $email, 'status' => 'active'];
    $create = route('vendors.create');
    $edit = route('vendors.edit', $target);

    $this->from($create)->post(route('vendors.store'), $payload, ['X-Inertia' => 'true'])
        ->assertStatus(302)->assertRedirect($create)->assertSessionHasErrors('email');
    expect(supplierIdentityWriteState())->toBe($before);

    $this->from($edit)->put(route('vendors.update', $target), $payload, ['X-Inertia' => 'true'])
        ->assertStatus(303)->assertRedirect($edit)->assertSessionHasErrors('email');
    expect(supplierIdentityWriteState())->toBe($before);
})->with('supplier identity reservation statuses');

it('forbids a supplier rename without edit permission and leaves the supplier and its audit unchanged', function () {
    $vendor = Vendor::factory()->create(['fullname' => 'Distribuidora Álvarez', 'status' => 'active']);
    $viewer = User::factory()->create();
    $viewer->givePermissionTo(PermissionsEnum::VENDORS_VIEW);
    $before = supplierIdentityWriteState();

    $this->actingAs($viewer)->put(route('vendors.update', $vendor), [
        'fullname' => 'Comercial Álvarez',
        'status' => 'active',
    ], ['X-Inertia' => 'true'])->assertForbidden();

    expect(supplierIdentityWriteState())->toBe($before);
    $this->getJson("/api/v1/vendors/{$vendor->id}")->assertOk()->assertJsonPath('fullname', 'Distribuidora Álvarez');
});

it('shows an audited supplier correction in operational pricing history without changing original purchase or offer evidence', function () {
    $originalName = 'Distribuidora Álvarez';
    $correctedName = 'Comercial Álvarez';
    $adminId = auth()->id();
    $vendor = Vendor::factory()->create(['fullname' => $originalName, 'status' => 'active']);
    $variant = ProductVariant::factory()->for(Product::factory()->create(['status' => 'active']))->create();
    $offer = Catalog::factory()->create([
        'vendor_id' => $vendor->id, 'product_variant_id' => $variant->id,
        'price' => '10.50', 'payment_terms' => 'credit', 'status' => 'active',
    ]);
    $order = $this->postJson(route('api.v1.purchase-orders.store'), [
        'vendor_id' => $vendor->id,
        'order_date' => today()->toDateString(),
        'discount' => '1.50',
        'items' => [[
            'product_variant_id' => $variant->id, 'catalog_id' => $offer->id, 'quantity' => 2, 'price' => '13.25',
        ]],
    ])->assertCreated()->json('data');
    $orderId = $order['id'];
    $orderUrl = route('api.v1.purchase-orders.show', $orderId);
    $historyUrl = route('api.v1.variants.purchase-price-history', $variant);
    $reviewUrl = route('inventory.variants.show', ['variant' => $variant, 'tab' => 'pricing']);
    $offersUrl = route('api.v1.vendors.variants', $vendor);
    $orderPage = route('purchase-orders.show', $orderId);

    $this->from($orderPage)->patch(route('purchase-orders.approve', $orderId))
        ->assertRedirect($orderPage)->assertSessionHasNoErrors();

    $beforeOrder = $this->getJson($orderUrl)->assertOk()->assertJsonPath('data.status', 'approved')
        ->assertJsonPath('data.vendor_id', $vendor->id)
        ->assertJsonPath('data.line_items.0.catalog_id', $offer->id)
        ->assertJsonPath('data.line_items.0.price', 13.25)->json('data');
    $beforeOffer = $this->getJson($offersUrl)->assertOk()->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.id', $offer->id)->assertJsonPath('data.0.payment_terms', 'credit')
        ->assertJsonPath('data.0.price', 10.5)->json('data.0');
    $beforeHistory = $this->getJson($historyUrl)->assertOk()->assertJsonCount(1, 'data.history')
        ->assertJsonPath('data.latest_vendor_name', $originalName)
        ->assertJsonPath('data.history.0.vendor_name', $originalName)
        ->assertJsonPath('data.history.0.po_id', $orderId)
        ->assertJsonPath('data.history.0.source', 'purchase_order')
        ->assertJsonPath('data.history.0.price', 13.25)->json('data');
    $beforeReview = $this->get($reviewUrl)->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('Inventory/Show/Index')
        ->where('variant.pricing.supplier_name', $originalName)
        ->where('variant.pricing.history.0.supplier_name', $originalName)
        ->where('variant.pricing.history.0.purchase_order_id', $orderId)
        ->where('variant.pricing.replacement_cost', 13.25))->inertiaProps('variant.pricing');

    // Operational output will intentionally stop exposing the event-time label for a live supplier.
    $event = ReplacementCostEvent::query()->whereKey($beforeReview['history'][0]['id'])->firstOrFail();
    $originalEvent = $event->getRawOriginal();
    $eventAudit = Activity::query()->forSubject($event)->where('event', 'created')->sole();
    $originalEventAudit = $eventAudit->getRawOriginal();
    expect($event->supplier_name)->toBe($originalName)
        ->and(data_get($eventAudit->properties, 'attributes.supplier_name'))->toBe($originalName);

    $this->put(route('vendors.update', $vendor), ['fullname' => $correctedName, 'status' => 'active'])
        ->assertRedirect(route('vendors'))->assertSessionHasNoErrors();

    $this->getJson("/api/v1/vendors/{$vendor->id}")->assertOk()
        ->assertJsonPath('id', $vendor->id)->assertJsonPath('fullname', $correctedName);
    $beforeOrder['vendor']['fullname'] = $correctedName;
    expect($this->getJson($orderUrl)->assertOk()->json('data'))->toBe($beforeOrder)
        ->and($this->getJson($offersUrl)->assertOk()->json('data.0'))->toBe($beforeOffer)
        ->and($event->refresh()->getRawOriginal())->toBe($originalEvent)
        ->and($eventAudit->refresh()->getRawOriginal())->toBe($originalEventAudit);

    // Check event attribution publicly; raw name values remain in the retained audit evidence.
    $this->get(route('activity-logs', ['filter' => 'vendor', 'event' => 'updated']))
        ->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('ActivityLogs/Index')
        ->where('activityLogs.meta.total', 1)
        ->where('activityLogs.data.0.subject_type', 'Vendor')
        ->where('activityLogs.data.0.subject_id', $vendor->id)
        ->where('activityLogs.data.0.causer.id', $adminId));
    $rename = Activity::query()->forSubject($vendor)->where('event', 'updated')->sole();
    expect(data_get($rename->properties, 'old.fullname'))->toBe($originalName)
        ->and(data_get($rename->properties, 'attributes.fullname'))->toBe($correctedName);

    $afterHistory = $this->getJson($historyUrl)->assertOk()->json('data');
    $afterReview = $this->get($reviewUrl)->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('Inventory/Show/Index'))->inertiaProps('variant.pricing');
    $beforeHistory['latest_vendor_name'] = $correctedName;
    $beforeHistory['history'][0]['vendor_name'] = $correctedName;
    $beforeReview['supplier_name'] = $correctedName;
    $beforeReview['history'][0]['supplier_name'] = $correctedName;
    $beforeReview['offers'][0]['supplier_name'] = $correctedName;

    expect(['API history' => $afterHistory, 'Inertia price review' => $afterReview])
        ->toBe(['API history' => $beforeHistory, 'Inertia price review' => $beforeReview]);
});

it('retains the event-time supplier label in operational history when the vendor is missing', function () {
    $variant = ProductVariant::factory()->for(Product::factory()->create(['status' => 'active']))->create();
    $event = ReplacementCostEvent::query()->create([
        'product_variant_id' => $variant->id, 'source' => 'catalog', 'supplier_name' => 'Proveedor Histórico',
        'cost' => '13.25', 'unit_price' => '13.25', 'conversion_factor' => 1,
    ]);
    $variant->update(['replacement_cost_event_id' => $event->id, 'replacement_cost' => '13.25']);

    $this->getJson(route('api.v1.variants.purchase-price-history', $variant))->assertOk()
        ->assertJsonPath('data.latest_vendor_name', 'Proveedor Histórico')
        ->assertJsonPath('data.history.0.vendor_name', 'Proveedor Histórico')
        ->assertJsonPath('data.history.0.price', 13.25);
    $this->get(route('inventory.variants.show', ['variant' => $variant, 'tab' => 'pricing']))
        ->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('Inventory/Show/Index')
        ->where('variant.pricing.supplier_name', 'Proveedor Histórico')
        ->where('variant.pricing.history.0.supplier_name', 'Proveedor Histórico')
        ->where('variant.pricing.history.0.cost', 13.25));
});

it('returns 405 for the retired supplier API :dataset without writing', function (string $method) {
    $vendor = Vendor::factory()->create(['fullname' => 'Existing Supplier', 'status' => 'active']);
    $before = supplierIdentityWriteState();
    $url = $method === 'POST' ? '/api/v1/vendors' : "/api/v1/vendors/{$vendor->id}";

    $this->json($method, $url, ['fullname' => 'Valid Supplier Name', 'status' => 'active'])
        ->assertMethodNotAllowed();

    expect(supplierIdentityWriteState())->toBe($before);
})->with(['POST', 'PUT']);

it('preserves the supplier API list, show and delete of an unlinked supplier', function () {
    $vendor = Vendor::factory()->create(['fullname' => 'Existing Supplier', 'status' => 'active']);
    $url = "/api/v1/vendors/{$vendor->id}";

    $this->getJson('/api/v1/vendors?order_by=fullname')->assertOk()
        ->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.id', $vendor->id)
        ->assertJsonPath('data.0.fullname', 'Existing Supplier');
    $this->getJson($url)->assertOk()->assertJsonPath('id', $vendor->id)
        ->assertJsonPath('fullname', 'Existing Supplier');
    $this->deleteJson($url)->assertNoContent();
    $this->getJson($url)->assertNotFound();
    $this->getJson('/api/v1/vendors?order_by=fullname')->assertOk()->assertJsonPath('meta.total', 0);
});

it('preserves both vendor and variant API views of the same supplier offer', function () {
    $vendor = Vendor::factory()->create(['fullname' => 'Existing Supplier', 'status' => 'active']);
    $variant = ProductVariant::factory()->for(Product::factory()->create(['status' => 'active']))->create();
    $offer = Catalog::factory()->create([
        'vendor_id' => $vendor->id, 'product_variant_id' => $variant->id,
        'price' => '10.50', 'payment_terms' => 'credit', 'status' => 'active',
    ]);

    $this->getJson(route('api.v1.vendors.variants', $vendor))->assertOk()->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.id', $offer->id)->assertJsonPath('data.0.vendor_id', $vendor->id)
        ->assertJsonPath('data.0.product_variant_id', $variant->id)
        ->assertJsonPath('data.0.price', 10.5)->assertJsonPath('data.0.payment_terms', 'credit');
    $this->getJson(route('api.v1.variants.vendors', $variant))->assertOk()->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.id', $offer->id)->assertJsonPath('data.0.vendor.id', $vendor->id)
        ->assertJsonPath('data.0.vendor.fullname', 'Existing Supplier')
        ->assertJsonPath('data.0.price', 10.5)->assertJsonPath('data.0.payment_terms', 'credit');
});
