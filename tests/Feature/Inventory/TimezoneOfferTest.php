<?php

declare(strict_types=1);

use App\Enums\RolesEnum;
use App\Models\Catalog;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\Setting;
use App\Models\User;
use App\Models\Vendor;
use App\Services\BusinessClock;
use App\Services\CatalogService;
use App\Services\SettingsService;
use Carbon\CarbonImmutable;
use Database\Seeders\SettingsSeeder;

use function Pest\Laravel\get;

function timezoneOfferActor(): User
{
    $actor = auth()->user();
    if (! $actor instanceof User) {
        throw new UnexpectedValueException('Expected an authenticated offer test actor.');
    }

    return $actor;
}

function activateOfferTestTimezone(User $actor, string $zone): void
{
    $clock = app(BusinessClock::class);
    $version = $clock->version();
    app(SettingsService::class)->updateGroup('general', [
        'timezone' => $zone,
        'timezone_confirmation' => ['from' => $clock->currentZone(), 'to' => $zone, 'version' => $version],
    ], $actor);

    expect($clock->currentZone())->toBe($zone)->and($clock->version())->toBe($version + 1);
}

function offerTimezoneVariant(): ProductVariant
{
    return ProductVariant::factory()->create([
        'product_id' => Product::factory()->create(['status' => 'active'])->id,
        'status' => 'active',
        'price' => '20.00',
        'margin_type' => 'percent',
        'margin_value' => 25,
    ]);
}

function writeTimezoneOfferPrice(ProductVariant $variant): Catalog
{
    return app(CatalogService::class)->create([
        'product_variant_id' => $variant->id,
        'vendor_id' => Vendor::factory()->create(['status' => 'active'])->id,
        'price' => '10.00',
        'status' => 'active',
    ]);
}

function legacyTimezoneOffer(ProductVariant $variant, bool $outdated = false): Catalog
{
    return Catalog::factory()->create([
        'product_variant_id' => $variant->id,
        'vendor_id' => Vendor::factory()->create(['status' => 'active'])->id,
        'price' => '10.00',
        'status' => 'active',
        'is_outdated' => $outdated,
    ]);
}

/** @return array<array-key, mixed> */
function timezoneOfferPricing(ProductVariant $variant): array
{
    $pricing = get(route('inventory.variants.show', ['variant' => $variant, 'tab' => 'pricing']))
        ->assertOk()->assertInertia()->inertiaProps('variant.pricing');
    if (! is_array($pricing)) {
        throw new UnexpectedValueException('Expected variant pricing data.');
    }

    return $pricing;
}

/** @return array<array-key, mixed> */
function timezoneOfferPriceRows(ProductVariant $variant, string $key): array
{
    $rows = timezoneOfferPricing($variant)[$key] ?? null;
    if (! is_array($rows)) {
        throw new UnexpectedValueException('Expected pricing rows for ' . $key . '.');
    }

    return $rows;
}

/** @return array<array-key, mixed> */
function timezoneOfferState(Catalog $offer): array
{
    $variant = $offer->productVariant;
    if (! $variant instanceof ProductVariant) {
        throw new UnexpectedValueException('Expected a product variant for the offer.');
    }

    $state = collect(timezoneOfferPriceRows($variant, 'offers'))->firstWhere('id', $offer->id);
    if (! is_array($state)) {
        throw new UnexpectedValueException('Expected a pricing row for the offer.');
    }

    return $state;
}

beforeEach(function (): void {
    $this->withoutVite();
    $this->seed(SettingsSeeder::class);
    $actor = User::factory()->create();
    $actor->assignRole(RolesEnum::ADMIN);
    $this->actingAs($actor);
});

it('keeps the original DST-aware expiry instant despite activation, notes, a sibling price update and lot alert lead time', function (): void {
    $actor = timezoneOfferActor();
    $this->travelTo(CarbonImmutable::parse('2026-02-10 18:00:00Z'));
    activateOfferTestTimezone($actor, 'America/New_York');
    $variant = offerTimezoneVariant();
    $offer = writeTimezoneOfferPrice($variant);
    $sibling = writeTimezoneOfferPrice($variant);
    $original = timezoneOfferPricing($variant);
    expect($original['catalog_id'])->toBe($offer->id)->and(timezoneOfferState($offer)['eligible'])->toBeTrue();

    $this->travelTo(CarbonImmutable::parse('2026-03-15 18:00:00Z'));
    activateOfferTestTimezone($actor, 'America/Los_Angeles');
    app(CatalogService::class)->update($offer, ['details' => 'Supplier now requests written orders.']);
    app(CatalogService::class)->update($sibling, ['price' => '12.00']);
    Setting::set('expiry_alert_days', 1);

    // February 10 + 60 calendar days is April 11; New York midnight is 04:00 UTC after DST starts.
    $this->travelTo(CarbonImmutable::parse('2026-04-11 03:59:59Z'));
    expect(timezoneOfferState($offer))->toMatchArray(['eligible' => true, 'is_outdated' => false])
        ->and(timezoneOfferPricing($variant))->toMatchArray(['catalog_id' => $offer->id, 'reference_id' => $original['reference_id']]);

    $this->travelTo(CarbonImmutable::parse('2026-04-11 04:00:00Z'));
    expect(timezoneOfferState($sibling))->toMatchArray(['eligible' => true, 'is_outdated' => false])
        ->and(timezoneOfferPricing($variant))->toMatchArray(['catalog_id' => null, 'replacement_cost' => null])
        ->and(timezoneOfferState($offer))->toMatchArray(['eligible' => false, 'is_outdated' => true])
        ->and(collect(timezoneOfferPriceRows($variant, 'history'))->pluck('id')->all())->toContain($original['reference_id']);
});

it('blocks selection of a legacy current price lacking evidence without treating it as already outdated', function (): void {
    $actor = timezoneOfferActor();
    $this->travelTo(CarbonImmutable::parse('2026-06-15 18:00:00Z'));
    $variant = offerTimezoneVariant();
    $unverified = legacyTimezoneOffer($variant);
    $outdated = legacyTimezoneOffer($variant, outdated: true);
    $this->travelTo(CarbonImmutable::parse('2026-06-16 03:10:00Z'));
    activateOfferTestTimezone($actor, 'America/Argentina/Buenos_Aires');
    app(CatalogService::class)->update($unverified, ['details' => 'Delivery on weekdays only.']);

    $pricing = route('inventory.variants.show', ['variant' => $variant, 'tab' => 'pricing']);
    $this->from($pricing)->put(route('inventory.variant.update', $variant), [
        'section' => 'pricing', 'pricing_catalog_id' => $unverified->id,
        'price' => '20.00', 'margin_type' => 'percent', 'margin_value' => 25,
    ])->assertRedirect($pricing)->assertSessionHasErrors('price');

    expect(timezoneOfferPricing($variant))->toMatchArray(['catalog_id' => null, 'reference_id' => null, 'replacement_cost' => null, 'history' => []])
        ->and(timezoneOfferState($unverified))->toMatchArray(['eligible' => false, 'is_outdated' => false])
        ->and(timezoneOfferState($outdated))->toMatchArray(['eligible' => false, 'is_outdated' => true]);
});

it('restores only the updated legacy price and lets the consumer select it until the new-zone calendar deadline', function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-06-15 18:00:00Z'));
    $variant = offerTimezoneVariant();
    $offer = legacyTimezoneOffer($variant);
    $sibling = legacyTimezoneOffer($variant);
    activateOfferTestTimezone(timezoneOfferActor(), 'America/Argentina/Buenos_Aires');
    app(CatalogService::class)->update($offer, ['price' => '13.00']);
    expect(timezoneOfferState($offer))->toMatchArray(['eligible' => true, 'is_outdated' => false]);

    $this->put(route('inventory.variant.update', $variant), [
        'section' => 'pricing', 'pricing_catalog_id' => $offer->id,
        'price' => '20.00', 'margin_type' => 'percent', 'margin_value' => 25,
    ])->assertRedirect()->assertSessionHasNoErrors();
    expect(timezoneOfferPricing($variant))->toMatchArray(['catalog_id' => $offer->id, 'replacement_cost' => 13]);

    $this->travelTo(CarbonImmutable::parse('2026-08-14 02:59:59Z'));
    expect(timezoneOfferState($offer)['eligible'])->toBeTrue()
        ->and(timezoneOfferState($sibling))->toMatchArray(['eligible' => false, 'is_outdated' => false]);
    $this->travelTo(CarbonImmutable::parse('2026-08-14 03:00:00Z'));
    expect(timezoneOfferState($offer))->toMatchArray(['eligible' => false, 'is_outdated' => true]);
});

it('renews only the explicitly confirmed price using the active zone and its fall DST offset', function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-08-17 18:00:00Z'));
    $variant = offerTimezoneVariant();
    $offer = writeTimezoneOfferPrice($variant);
    $sibling = writeTimezoneOfferPrice($variant);
    $reference = timezoneOfferPricing($variant)['reference_id'];
    $this->travelTo(CarbonImmutable::parse('2026-09-20 18:00:00Z'));
    activateOfferTestTimezone(timezoneOfferActor(), 'America/New_York');

    $this->put(route('inventory.pricing-reference.update', $variant), ['action' => 'current', 'reference_id' => $reference])
        ->assertRedirect()->assertSessionHasNoErrors();

    $this->travelTo(CarbonImmutable::parse('2026-11-19 04:59:59Z'));
    expect(timezoneOfferState($offer))->toMatchArray(['eligible' => true, 'is_outdated' => false, 'price' => 10])
        ->and(timezoneOfferState($sibling))->toMatchArray(['eligible' => false, 'is_outdated' => true]);
    $this->travelTo(CarbonImmutable::parse('2026-11-19 05:00:00Z'));
    expect(timezoneOfferState($offer))->toMatchArray(['eligible' => false, 'is_outdated' => true, 'price' => 10]);
});

it('continues to accept a negotiated purchase draft for an outdated offer without selecting that price', function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-06-16 03:10:00Z'));
    $variant = offerTimezoneVariant();
    $offer = legacyTimezoneOffer($variant, outdated: true);
    activateOfferTestTimezone(timezoneOfferActor(), 'America/Argentina/Buenos_Aires');

    $this->postJson(route('api.v1.purchase-orders.store'), [
        'vendor_id' => $offer->vendor_id,
        'order_date' => '2026-06-16',
        'items' => [['product_variant_id' => $variant->id, 'catalog_id' => $offer->id, 'quantity' => 2, 'price' => '9.00']],
    ])->assertCreated()->assertJsonPath('data.status', 'draft')
        ->assertJsonPath('data.line_items.0.catalog_id', $offer->id)->assertJsonPath('data.line_items.0.price', 9);
    expect(timezoneOfferPricing($variant))->toMatchArray(['catalog_id' => null, 'replacement_cost' => null])
        ->and(timezoneOfferState($offer))->toMatchArray(['eligible' => false, 'is_outdated' => true]);
});

it('keeps a supplier offer outdated when its price changes and the same write marks it outdated', function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-06-16 03:10:00Z'));
    $offer = writeTimezoneOfferPrice(offerTimezoneVariant());
    expect(timezoneOfferState($offer))->toMatchArray(['eligible' => true, 'is_outdated' => false, 'price' => 10]);

    app(CatalogService::class)->update($offer, ['price' => '12.00', 'is_outdated' => true]);

    expect(timezoneOfferState($offer))->toMatchArray(['eligible' => false, 'is_outdated' => true, 'price' => 12]);
});
