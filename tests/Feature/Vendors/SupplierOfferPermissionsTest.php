<?php

declare(strict_types=1);

use App\Enums\PermissionsEnum as Grant;
use App\Enums\PurchaseOrderStatus;
use App\Models\Catalog;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\PurchaseOrder;
use App\Models\ReplacementCostEvent;
use App\Models\User;
use App\Models\Vendor;
use App\Services\ReplacementCostService;
use Illuminate\Support\Facades\DB;

function supplierPermissionsVariant(): ProductVariant
{
    return ProductVariant::factory()->for(Product::factory())->create(['status' => 'active']);
}

function supplierPermissionsOffer(ProductVariant $variant, ?Vendor $vendor = null): Catalog
{
    return Catalog::factory()->create([
        'vendor_id' => ($vendor ?? Vendor::factory()->create(['status' => 'active']))->id,
        'product_variant_id' => $variant->id, 'price' => '20.00', 'status' => 'active',
    ]);
}

/** @return list<array<string, mixed>> */
function supplierPermissionsRows(): array
{
    return array_values(Catalog::query()->orderBy('id')->get()->map(fn (Catalog $offer) => $offer->getAttributes())->all());
}

it('requires matching supplier mutation grants and keeps retired API methods unavailable', function (string $surface, string $action, bool $granted) {
    $vendor = Vendor::factory()->create(['fullname' => 'Original Supplier']);
    $before = $vendor->refresh()->getAttributes();
    $user = User::factory()->create();
    [$grant, $method] = match ($action) {
        'store' => [Grant::VENDORS_CREATE, 'POST'],
        'update' => [Grant::VENDORS_EDIT, 'PUT'],
        'destroy' => [Grant::VENDORS_DELETE, 'DELETE'],
        default => throw new LogicException("Unknown supplier action: {$action}"),
    };
    $user->givePermissionTo($granted ? $grant : Grant::VENDORS_VIEW);
    $this->actingAs($user);
    $api = $surface === 'api';
    $payload = ['fullname' => 'New Supplier Name', 'status' => 'active'];
    if ($api && $action !== 'destroy') {
        $url = $action === 'store' ? '/api/v1/vendors' : '/api/v1/vendors/' . $vendor->id;
        $this->json($method, $url, $payload)->assertMethodNotAllowed();
        expect(Vendor::query()->sole()->getAttributes())->toBe($before);

        return;
    }

    $url = route(($api ? 'api.v1.' : '') . 'vendors.' . $action, $action === 'store' ? [] : [$vendor]);
    $response = $api || ! $granted ? $this->json($method, $url, $payload) : $this->call($method, $url, $payload);

    if (! $granted) {
        $response->assertForbidden();
        expect(Vendor::query()->sole()->getAttributes())->toBe($before);

        return;
    }

    if ($api) {
        $response->assertNoContent();
    } else {
        $destination = $action === 'store'
            ? route('vendors.catalog', Vendor::query()->where('fullname', $payload['fullname'])->sole())
            : route('vendors');
        $response->assertRedirect($destination)->assertSessionHasNoErrors()->assertSessionMissing('error');
    }
    if ($action === 'destroy') {
        $this->assertModelMissing($vendor);
    } else {
        $saved = Vendor::query()->where('fullname', $payload['fullname'])->sole();
        expect($saved->id === $vendor->id)->toBe($action === 'update');
    }
})->with(['web', 'api'])->with(['store', 'update', 'destroy'])->with(['with grant' => [true], 'view only' => [false]]);

it('requires the matching web offer mutation grant, independently of product editing', function (string $action, bool $granted) {
    $originalVariant = supplierPermissionsVariant();
    $offer = supplierPermissionsOffer($originalVariant);
    $variant = $action === 'store' ? supplierPermissionsVariant() : $originalVariant;
    $before = supplierPermissionsRows();
    $user = User::factory()->create();
    [$grant, $method] = match ($action) {
        'store' => [Grant::CATALOG_CREATE, 'POST'],
        'update' => [Grant::CATALOG_EDIT, 'PUT'],
        'destroy' => [Grant::CATALOG_DELETE, 'DELETE'],
        default => throw new LogicException("Unknown offer action: {$action}"),
    };
    $user->givePermissionTo($granted ? $grant : Grant::PRODUCTS_EDIT);
    $this->actingAs($user);
    $url = route('vendors.catalog.' . $action, $action === 'store' ? [$offer->vendor_id] : [$offer->vendor_id, $offer]);
    $data = ['vendor_id' => $offer->vendor_id, 'product_variant_id' => $variant->id, 'price' => '30.00', 'status' => 'active'];

    if (! $granted) {
        $this->json($method, $url, $data)->assertForbidden();
        expect(supplierPermissionsRows())->toBe($before);

        return;
    }

    $this->call($method, $url, $data)->assertRedirect(route('vendors.catalog', $offer->vendor_id))
        ->assertSessionHasNoErrors()->assertSessionMissing('error');
    if ($action === 'destroy') {
        $this->assertModelMissing($offer);
    } else {
        $saved = Catalog::query()->where('product_variant_id', $variant->id)->sole();
        expect($saved->price)->toBe('30.00')->and($saved->id === $offer->id)->toBe($action === 'update');
    }
})->with(['store', 'update', 'destroy'])->with(['with grant' => [true], 'product edit only' => [false]]);

it('requires the actual offer grant for create and edit through API upsert and sync', function (string $routeKind, bool $exists, Grant $grant) {
    $variant = supplierPermissionsVariant();
    $vendor = Vendor::factory()->create(['status' => 'active']);
    $offer = $exists ? supplierPermissionsOffer($variant, $vendor) : null;
    $before = supplierPermissionsRows();
    $user = User::factory()->create();
    $user->givePermissionTo($grant);
    $this->actingAs($user);
    $terms = ['price' => '30.00'];
    $response = match ($routeKind) {
        'upsert' => $this->postJson(route('api.v1.vendors.variants.store', [$vendor, $variant]), ['record' => $terms]),
        'bulk' => $this->putJson(route('api.v1.vendors.variants.update', $vendor), ['variants' => [['id' => $variant->id, ...$terms]]]),
        'sync' => $this->putJson(route('api.v1.variants.vendors.update', $variant), ['vendors' => [['id' => $vendor->id, ...$terms]]]),
        default => throw new LogicException("Unknown offer route kind: {$routeKind}"),
    };

    if ($grant !== ($exists ? Grant::CATALOG_EDIT : Grant::CATALOG_CREATE)) {
        $response->assertForbidden();
        expect(supplierPermissionsRows())->toBe($before);

        return;
    }

    // Existing upsert has a 201 contract even when it finds a row; don't dictate a new status for edit-only callers.
    $routeKind === 'upsert' && ! $exists ? $response->assertCreated() : $response->assertSuccessful();
    $saved = Catalog::query()->sole();
    expect($saved->price)->toBe('30.00')->and($saved->vendor_id)->toBe($vendor->id)
        ->and($saved->product_variant_id)->toBe($variant->id);
    if ($exists) {
        $offer ??= throw new LogicException('The existing-offer fixture was not created.');
        expect($saved->id)->toBe($offer->id);
    }
})->with(['upsert', 'bulk', 'sync'])->with(['new' => [false], 'existing' => [true]])
    ->with([Grant::CATALOG_CREATE, Grant::CATALOG_EDIT, Grant::PRODUCTS_EDIT]);

it('does not allow a product editor to delete an offer via the API', function () {
    $offer = supplierPermissionsOffer(supplierPermissionsVariant());
    $before = supplierPermissionsRows();
    $user = User::factory()->create();
    $user->givePermissionTo(Grant::PRODUCTS_EDIT);

    $this->actingAs($user)->deleteJson(route('api.v1.vendors.variants.delete', [$offer->vendor_id, $offer->product_variant_id]))->assertForbidden();
    expect(supplierPermissionsRows())->toBe($before);
});

it('keeps supplier and offer consultation grants independent on both surfaces', function (bool $supplierReader) {
    $offer = supplierPermissionsOffer(supplierPermissionsVariant());
    $user = User::factory()->create();
    $user->givePermissionTo($supplierReader ? Grant::VENDORS_VIEW : Grant::CATALOG_VIEW);
    $this->actingAs($user);

    foreach ([route('vendors'), route('api.v1.vendors.show', $offer->vendor_id)] as $url) {
        $response = $this->get($url, ['Accept' => 'application/json']);
        $supplierReader ? $response->assertOk() : $response->assertForbidden();
    }
    foreach ([route('vendors.catalog', $offer->vendor_id), route('api.v1.vendors.variants', $offer->vendor_id), route('api.v1.variants.vendors', $offer->product_variant_id)] as $url) {
        $response = $this->get($url, ['Accept' => 'application/json']);
        $supplierReader ? $response->assertForbidden() : $response->assertOk();
    }
})->with(['supplier view' => [true], 'offer view' => [false]]);

it('applies mixed API offer changes atomically when a removed offer needs permission or has history', function (string $routeKind, string $case) {
    $variant = supplierPermissionsVariant();
    $alsoOmitted = $routeKind === 'sync' ? supplierPermissionsOffer($variant) : null;
    $removed = supplierPermissionsOffer($variant);
    $target = $routeKind === 'sync' ? $variant : supplierPermissionsVariant();
    $retained = $routeKind === 'sync' ? supplierPermissionsOffer($target) : null;
    $newVendorId = $routeKind === 'sync' ? Vendor::factory()->create(['status' => 'active'])->id : $removed->vendor_id;
    $user = User::factory()->create();
    $user->givePermissionTo([Grant::CATALOG_CREATE, Grant::CATALOG_EDIT]);
    if ($case !== 'missing delete') {
        $user->givePermissionTo(Grant::CATALOG_DELETE);
    }
    $line = null;
    $lineBefore = null;
    if ($case === 'used offer') {
        $order = PurchaseOrder::factory()->create(['vendor_id' => $removed->vendor_id, 'status' => PurchaseOrderStatus::CANCELLED]);
        $line = $order->lineItems()->create([
            'catalog_id' => $removed->id, 'product_variant_id' => $variant->id, 'quantity' => 2, 'price' => '19.50', 'total' => '39.00',
        ]);
        $lineBefore = $line->refresh()->getAttributes();
    }
    $selected = $alsoOmitted ?? $removed;
    DB::transaction(fn () => app(ReplacementCostService::class)->select($variant, $selected->id, $user));
    $referenceFields = ['pricing_catalog_id', 'replacement_cost_event_id', 'replacement_cost', 'reference_outdated'];
    $reference = $variant->refresh()->only($referenceFields);
    expect($reference['pricing_catalog_id'])->toBe($selected->id);
    $events = ReplacementCostEvent::query()->orderBy('id')->get()->map->getAttributes()->all();
    $before = supplierPermissionsRows();
    $this->actingAs($user);

    $response = $routeKind === 'sync'
        ? $this->putJson(route('api.v1.variants.vendors.update', $variant), ['vendors' => [
            ['id' => ($retained ?? throw new LogicException('The sync fixture requires a retained offer.'))->vendor_id, 'price' => '25.00'],
            ['id' => $newVendorId, 'price' => '30.00'],
        ]])
        : $this->postJson(route('api.v1.vendors.variants.store', [$removed->vendor_id, $target]), ['record' => [
            'previous_product_id' => $variant->id, 'price' => '30.00',
        ]]);

    if ($case === 'allowed') {
        $routeKind === 'sync' ? $response->assertOk() : $response->assertCreated();
        $this->assertModelMissing($removed);
        if ($alsoOmitted !== null) {
            $this->assertModelMissing($alsoOmitted);
        }
        $new = Catalog::query()->where('vendor_id', $newVendorId)->where('product_variant_id', $target->id)->sole();
        expect($new->price)->toBe('30.00');
        if ($retained !== null) {
            expect($retained->refresh()->price)->toBe('25.00');
        }

        return;
    }

    if ($case === 'missing delete') {
        $response->assertForbidden();
    } else {
        $line ??= throw new LogicException('The used-offer fixture requires a saved line.');
        expect($response->getStatusCode())->toBeGreaterThanOrEqual(400)->toBeLessThan(500)
            ->and($line->fresh()?->getAttributes())->toBe($lineBefore);
    }
    expect(supplierPermissionsRows())->toBe($before)
        ->and($variant->refresh()->only($referenceFields))->toBe($reference)
        ->and(ReplacementCostEvent::query()->orderBy('id')->get()->map->getAttributes()->all())->toBe($events);
})->with(['sync', 'upsert replacement'])->with(['missing delete', 'used offer', 'allowed']);

it('keeps vendor bulk upsert atomic when a later entry needs a missing create grant', function () {
    $offer = supplierPermissionsOffer(supplierPermissionsVariant());
    $newVariant = supplierPermissionsVariant();
    $before = supplierPermissionsRows();
    $user = User::factory()->create();
    $user->givePermissionTo(Grant::CATALOG_EDIT);

    $this->actingAs($user)->putJson(route('api.v1.vendors.variants.update', $offer->vendor_id), ['variants' => [
        ['id' => $offer->product_variant_id, 'price' => '25.00'], ['id' => $newVariant->id, 'price' => '30.00'],
    ]])->assertForbidden();

    expect(supplierPermissionsRows())->toBe($before);
});
