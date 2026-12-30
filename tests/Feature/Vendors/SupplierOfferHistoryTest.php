<?php

declare(strict_types=1);

use App\Enums\PermissionsEnum as Grant;
use App\Enums\PurchaseOrderStatus;
use App\Enums\RolesEnum;
use App\Models\Catalog;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\ProductVariantUnit;
use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderProduct;
use App\Models\ReceptionOrder;
use App\Models\User;
use App\Models\Vendor;
use Illuminate\Testing\TestResponse;

function supplierHistoryUnit(ProductVariant $variant, string $type = 'purchase', string $status = 'active'): ProductVariantUnit
{
    return $variant->units()->create([
        'name' => 'Case', 'type' => $type, 'status' => $status, 'conversion_factor' => 12,
    ]);
}

function supplierHistoryOffer(?Vendor $vendor = null, bool $packaged = false): Catalog
{
    $vendor ??= Vendor::factory()->create(['status' => 'active']);
    $variant = ProductVariant::factory()->for(Product::factory())->create(['status' => 'active']);

    return Catalog::factory()->create([
        'vendor_id' => $vendor->id, 'product_variant_id' => $variant->id,
        'unit_id' => $packaged ? supplierHistoryUnit($variant)->id : null,
        'status' => 'active', 'price' => '20.00', 'payment_terms' => 'credit',
        'minimum_order_quantity' => 2, 'lead_time_days' => 3,
    ]);
}

function supplierHistoryLine(Catalog $offer, PurchaseOrderStatus $status): PurchaseOrderProduct
{
    $order = PurchaseOrder::factory()->create(['vendor_id' => $offer->vendor_id, 'status' => $status]);

    return $order->lineItems()->create([
        'catalog_id' => $offer->id, 'product_variant_id' => $offer->product_variant_id,
        'unit_id' => $offer->unit_id, 'quantity' => 2, 'price' => '19.50', 'total' => '39.00',
    ]);
}

/** @param TestResponse<Illuminate\Http\Response> $response */
function assertSupplierApiHistoryRejection(TestResponse $response): void
{
    // There is no existing API history-error representation. A server/constraint error is not a refusal.
    expect($response->getStatusCode())->toBeGreaterThanOrEqual(400)->toBeLessThan(500);
}

it('deletes only suppliers without saved dependencies', function (string $surface, string $dependency) {
    $user = User::factory()->create();
    $user->givePermissionTo(Grant::VENDORS_DELETE);
    $vendor = Vendor::factory()->create();
    $saved = match ($dependency) {
        'offer' => supplierHistoryOffer($vendor),
        'draft purchase', 'cancelled purchase', 'reception' => PurchaseOrder::factory()->create([
            'vendor_id' => $vendor->id,
            'status' => match ($dependency) {
                'draft purchase' => PurchaseOrderStatus::DRAFT,
                'cancelled purchase' => PurchaseOrderStatus::CANCELLED,
                'reception' => PurchaseOrderStatus::APPROVED,
            },
        ]),
        default => null,
    };
    $reception = $dependency === 'reception' ? ReceptionOrder::factory()->create([
        'vendor_id' => $vendor->id,
        'purchase_order_id' => ($saved ?? throw new LogicException('The reception fixture requires a saved purchase.'))->id,
        'status' => 'cancelled',
    ]) : null;
    $original = $vendor->refresh()->getAttributes();
    $dependencyBefore = $saved?->refresh()->getAttributes();
    $receptionBefore = $reception?->refresh()->getAttributes();
    $this->actingAs($user);

    if ($surface === 'web') {
        $url = route('vendors');
        $response = $this->from($url)->delete(route('vendors.destroy', $vendor))->assertRedirect($url);
        $dependency === 'none' ? $response->assertSessionMissing('error') : $response->assertSessionHas('error');
    } else {
        $response = $this->deleteJson(route('api.v1.vendors.destroy', $vendor));
        $dependency === 'none' ? $response->assertNoContent() : assertSupplierApiHistoryRejection($response);
    }

    if ($dependency === 'none') {
        $this->assertModelMissing($vendor);
    } else {
        $saved ??= throw new LogicException('The dependency fixture was not created.');
        expect($vendor->fresh()?->getAttributes())->toBe($original)
            ->and($saved->fresh()?->getAttributes())->toBe($dependencyBefore)
            ->and($reception?->fresh()?->getAttributes())->toBe($receptionBefore);
    }
})->with(['web', 'api'])->with(['none', 'offer', 'draft purchase', 'cancelled purchase', 'reception']);

it('allows deletion of an unused offer but protects a draft or cancelled purchase line', function (string $surface, ?PurchaseOrderStatus $status) {
    $offer = supplierHistoryOffer(packaged: true);
    $line = $status === null ? null : supplierHistoryLine($offer, $status);
    $before = $offer->refresh()->getAttributes();
    $lineBefore = $line?->refresh()->getAttributes();
    $user = User::factory()->create();
    $user->givePermissionTo(Grant::CATALOG_DELETE);
    $this->actingAs($user);

    if ($surface === 'web') {
        $url = route('vendors.catalog', $offer->vendor_id);
        $response = $this->from($url)->delete(route('vendors.catalog.destroy', [$offer->vendor_id, $offer]))->assertRedirect($url);
        $status === null ? $response->assertSessionMissing('error') : $response->assertSessionHas('error');
    } else {
        $response = $this->deleteJson(route('api.v1.vendors.variants.delete', [$offer->vendor_id, $offer->product_variant_id]));
        $status === null ? $response->assertOk() : assertSupplierApiHistoryRejection($response);
    }

    if ($status === null) {
        $this->assertModelMissing($offer);
    } else {
        $line ??= throw new LogicException('The purchase history fixture requires a saved line.');
        expect($offer->fresh()?->getAttributes())->toBe($before)
            ->and($line->fresh()?->getAttributes())->toBe($lineBefore);
    }
})->with(['web', 'api'])->with(['unused' => [null], 'draft' => [PurchaseOrderStatus::DRAFT], 'cancelled' => [PurchaseOrderStatus::CANCELLED]]);

it('keeps the original supplier, variant and purchase unit on used offers', function (PurchaseOrderStatus $status, string $field) {
    // A base-unit offer makes each candidate valid on its own, including a change of variant.
    $offer = supplierHistoryOffer();
    $line = supplierHistoryLine($offer, $status);
    $before = $offer->refresh()->getAttributes();
    $lineBefore = $line->refresh()->getAttributes();
    $user = User::factory()->create();
    $user->givePermissionTo(Grant::CATALOG_EDIT);
    $candidate = match ($field) {
        'vendor_id' => Vendor::factory()->create()->id,
        'product_variant_id' => ProductVariant::factory()->for(Product::factory())->create()->id,
        'unit_id' => supplierHistoryUnit($offer->productVariant()->firstOrFail())->id,
        default => throw new LogicException("Unknown offer identity field: {$field}"),
    };
    $url = route('vendors.catalog.edit', [$offer->vendor_id, $offer]);

    $this->actingAs($user)->from($url)->put(route('vendors.catalog.update', [$offer->vendor_id, $offer]), [
        ...$offer->only(['vendor_id', 'product_variant_id', 'unit_id', 'status', 'price']), $field => $candidate,
    ])->assertRedirect($url);
    expect(session()->has('error') || (session('errors')?->any() ?? false))->toBeTrue();
    expect(Catalog::query()->count())->toBe(1)
        ->and($offer->fresh()?->getAttributes())->toBe($before)
        ->and($line->fresh()?->getAttributes())->toBe($lineBefore);
})->with([PurchaseOrderStatus::DRAFT, PurchaseOrderStatus::CANCELLED])->with(['vendor_id', 'product_variant_id', 'unit_id']);

it('changes future commercial terms without rewriting the saved purchase', function (string $surface) {
    $offer = supplierHistoryOffer(packaged: true);
    $admin = User::factory()->create();
    $admin->assignRole(RolesEnum::ADMIN);
    $this->actingAs($admin)->postJson(route('api.v1.purchase-orders.store'), [
        'vendor_id' => $offer->vendor_id, 'order_date' => '2026-06-01', 'expected_arrival_date' => '2026-06-04',
        'discount_type' => 'flat', 'discount_value' => '1.00',
        'items' => [[
            ...$offer->only(['product_variant_id', 'unit_id']), 'catalog_id' => $offer->id, 'quantity' => 2, 'price' => '19.50',
        ]],
    ])->assertCreated();
    $order = PurchaseOrder::query()->sole();
    $line = $order->lineItems()->sole();
    $orderBefore = $order->getAttributes();
    $lineBefore = $line->getAttributes();
    $terms = ['price' => '35.00', 'payment_terms' => 'immediate', 'minimum_order_quantity' => 5, 'lead_time_days' => 8];

    if ($surface === 'web') {
        $this->put(route('vendors.catalog.update', [$offer->vendor_id, $offer]), [
            ...$offer->only(['vendor_id', 'product_variant_id', 'unit_id', 'status']), ...$terms,
        ])->assertRedirect(route('vendors.catalog', $offer->vendor_id))->assertSessionHasNoErrors();
    } else {
        $this->putJson(route('api.v1.vendors.variants.update', $offer->vendor_id), [
            'variants' => [['id' => $offer->product_variant_id, 'unit_id' => $offer->unit_id, ...$terms]],
        ])->assertOk();
    }

    expect($offer->refresh()->only(array_keys($terms)))->toBe($terms)
        ->and($order->refresh()->getAttributes())->toBe($orderBefore)
        ->and($line->refresh()->getAttributes())->toBe($lineBefore);
    $this->getJson(route('api.v1.purchase-orders.show', $order))->assertOk()
        ->assertJsonPath('data.vendor_id', $offer->vendor_id)
        ->assertJsonPath('data.line_items.0.catalog_id', $offer->id)
        ->assertJsonPath('data.line_items.0.price', 19.5);
})->with(['web', 'api']);

it('keeps an offer under its own supplier route', function () {
    $offer = supplierHistoryOffer();
    $before = $offer->refresh()->getAttributes();
    $other = Vendor::factory()->create();
    $local = Catalog::factory()->create(['vendor_id' => $other->id, 'product_variant_id' => $offer->product_variant_id]);
    $user = User::factory()->create();
    $user->givePermissionTo([Grant::CATALOG_CREATE, Grant::CATALOG_EDIT, Grant::CATALOG_DELETE]);
    $this->actingAs($user);

    $form = route('vendors.catalog.create', $other);
    $newVariant = ProductVariant::factory()->for(Product::factory())->create();
    $this->from($form)->post(route('vendors.catalog.store', $other), [
        'vendor_id' => $offer->vendor_id, 'product_variant_id' => $newVariant->id, 'price' => '30.00', 'status' => 'active',
    ])->assertRedirect($form)->assertSessionHasErrors('vendor_id');
    expect(Catalog::query()->where('product_variant_id', $newVariant->id)->exists())->toBeFalse();
    $this->get(route('vendors.catalog.edit', [$other, $offer]))->assertNotFound();
    $this->put(route('vendors.catalog.update', [$other, $offer]), [
        ...$offer->only(['vendor_id', 'product_variant_id', 'status']), 'price' => '30.00',
    ])->assertNotFound();
    $this->delete(route('vendors.catalog.destroy', [$other, $offer]))->assertNotFound();
    $this->assertModelExists($local);
    $this->deleteJson(route('api.v1.vendors.variants.delete', [$other, $offer->product_variant_id]))->assertOk();
    $this->assertModelMissing($local);
    expect($offer->fresh()?->getAttributes())->toBe($before);
});

it('checks purchase unit ownership, type and activity before saving an offer', function (string $routeKind, string $case) {
    $vendor = Vendor::factory()->create(['status' => 'active']);
    $variant = ProductVariant::factory()->for(Product::factory())->create();
    $user = User::factory()->create();
    $user->givePermissionTo([Grant::CATALOG_CREATE, Grant::CATALOG_EDIT]);
    $owner = $case === 'foreign' ? ProductVariant::factory()->for(Product::factory())->create() : $variant;
    $unit = supplierHistoryUnit($owner, $case === 'sale' ? 'sale' : 'purchase', $case === 'inactive' ? 'inactive' : 'active');
    $terms = ['unit_id' => $unit->id, 'price' => '20.00', 'status' => 'active'];
    $ok = $case === 'local';
    $offer = null;
    $before = null;
    $this->actingAs($user);

    if (str_starts_with($routeKind, 'web')) {
        $offer = $routeKind === 'web update' ? Catalog::factory()->create([
            'vendor_id' => $vendor->id, 'product_variant_id' => $variant->id, 'status' => 'active',
        ]) : null;
        $before = $offer?->refresh()->getAttributes();
        $form = $offer === null ? route('vendors.catalog.create', $vendor) : route('vendors.catalog.edit', [$vendor, $offer]);
        $payload = ['vendor_id' => $vendor->id, 'product_variant_id' => $variant->id, ...$terms];
        $this->from($form);
        $response = $offer === null ? $this->post(route('vendors.catalog.store', $vendor), $payload)
            : $this->put(route('vendors.catalog.update', [$vendor, $offer]), $payload);
        $ok ? $response->assertRedirect(route('vendors.catalog', $vendor))->assertSessionHasNoErrors()
            : $response->assertRedirect($form)->assertSessionHasErrors('unit_id');
    } else {
        $response = $routeKind === 'api upsert'
            ? $this->postJson(route('api.v1.vendors.variants.store', [$vendor, $variant]), ['record' => $terms])
            : $this->putJson(route('api.v1.vendors.variants.update', $vendor), ['variants' => [['id' => $variant->id, ...$terms]]]);
        $ok ? $response->assertSuccessful() : $response->assertUnprocessable()->assertJsonValidationErrors('unit_id');
    }

    if ($ok) {
        $saved = Catalog::query()->sole();
        expect($saved->unit_id)->toBe($unit->id)->and($saved->vendor_id)->toBe($vendor->id)
            ->and($saved->product_variant_id)->toBe($variant->id);
    } elseif ($offer !== null) {
        expect(Catalog::query()->sole()->getAttributes())->toBe($before);
    } else {
        expect(Catalog::query()->count())->toBe(0);
    }
})->with(['web create', 'web update', 'api upsert', 'api bulk'])->with(['local', 'foreign', 'sale', 'inactive']);
