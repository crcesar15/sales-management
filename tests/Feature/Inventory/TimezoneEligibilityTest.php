<?php

declare(strict_types=1);

use App\Enums\RolesEnum;
use App\Enums\SalesOrderStatus;
use App\Models\Batch;
use App\Models\Customer;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\Store;
use App\Models\User;
use App\Services\BusinessClock;
use App\Services\SalesOrderService;
use App\Services\SettingsService;
use Carbon\CarbonImmutable;
use Database\Seeders\SettingsSeeder;
use Illuminate\Support\Collection;
use Inertia\Testing\AssertableInertia as Assert;

function activateLotTestTimezone(User $actor, string $zone, string $date): void
{
    $clock = app(BusinessClock::class);
    $version = $clock->version();
    app(SettingsService::class)->updateGroup('general', [
        'timezone' => $zone,
        'timezone_confirmation' => ['from' => $clock->currentZone(), 'to' => $zone, 'version' => $version],
    ], $actor);

    expect($clock->version())->toBe($version + 1)
        ->and($clock->currentZone())->toBe($zone)
        ->and(now($zone)->toDateString())->toBe($date);
}

function timezoneExpiryBatch(Store $store, string $date, ?ProductVariant $variant = null): Batch
{
    $variant ??= ProductVariant::factory()->create([
        'product_id' => Product::factory()->create(['status' => 'active'])->id,
        'status' => 'active',
        'has_expiration' => true,
        'price' => '20.00',
    ]);

    return Batch::factory()->create([
        'product_variant_id' => $variant->id,
        'store_id' => $store->id,
        'expiry_date' => $date,
        'status' => 'active',
        'initial_quantity' => 8,
        'remaining_quantity' => 8,
        'sold_quantity' => 0,
        'missing_quantity' => 0,
        'transferred_quantity' => 0,
    ]);
}

beforeEach(function (): void {
    $this->withoutVite();
    $this->travelTo(CarbonImmutable::parse('2026-06-16 03:10:00Z'));
    $this->seed(SettingsSeeder::class);
});

it('keeps inventory, Dashboard, gallery and alerts consistent when the local day goes 15 to 16 to 15', function (string $surface): void {
    $actor = User::factory()->create();
    $actor->assignRole(RolesEnum::ADMIN);
    $this->actingAs($actor);
    $store = Store::factory()->create(['status' => 'active']);
    if ($surface === 'gallery') {
        $actor->stores()->attach($store);
    }
    $first = timezoneExpiryBatch($store, '2026-06-15');
    $second = timezoneExpiryBatch($store, '2026-06-16');

    $assertSurface = function (bool $firstExpired) use ($surface, $store, $first, $second): void {
        $firstStatus = $firstExpired ? 'expired' : 'expiring_soon';
        match ($surface) {
            'inventory' => $this->get(route('batches.show', $first))->assertOk()->assertInertia(fn (Assert $page) => $page
                ->where('batch.expiry_status', $firstStatus)
                ->where('batch.expiry_date', '2026-06-15')->where('batch.status', 'active')
                ->where('batch.remaining_quantity', 8)),
            'Dashboard' => $this->get(route('home', ['store_id' => $store->id]))->assertOk()->assertInertia(fn (Assert $page) => $page
                ->where('dashboard.inventory.expired', $firstExpired ? 1 : 0)
                ->where('dashboard.inventory.expiring', $firstExpired ? 1 : 2)
                ->where('dashboard.inventory.stockouts', $firstExpired ? 1 : 0)),
            'gallery' => $this->get(route('pos.product-gallery.index', ['available' => true]))->assertOk()->assertInertia(fn (Assert $page) => $page
                ->where('variants.data', fn (mixed $rows): bool => $rows instanceof Collection && $rows->pluck('id')->sort()->values()->all()
                    === ($firstExpired ? [$second->product_variant_id] : [$first->product_variant_id, $second->product_variant_id]))),
            'alerts' => $this->get(route('inventory.alerts', ['tab' => 'expiry', 'store_id' => $store->id, 'per_store' => 1]))->assertOk()->assertInertia(fn (Assert $page) => $page
                ->where('summary.expiry_count', 2)
                ->where('expiryAlerts.data.0.id', $first->id)->where('expiryAlerts.data.0.expiry_status', $firstStatus)
                ->where('expiryAlerts.data.1.id', $second->id)->where('expiryAlerts.data.1.expiry_status', 'expiring_soon')),
            default => throw new UnhandledMatchError('Unknown inventory surface: ' . $surface),
        };
    };

    expect(app(BusinessClock::class)->currentZone())->toBe('America/La_Paz');
    $assertSurface(false);
    activateLotTestTimezone($actor, 'America/Argentina/Buenos_Aires', '2026-06-16');
    $assertSurface(true);
    $this->travelTo(CarbonImmutable::parse('2026-06-16 03:12:00Z'));
    activateLotTestTimezone($actor, 'America/La_Paz', '2026-06-15');

    foreach ([[$first, '2026-06-15'], [$second, '2026-06-16']] as [$batch, $date]) {
        $this->get(route('batches.show', $batch))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('batch.expiry_date', $date)->where('batch.status', 'active')
            ->where('batch.initial_quantity', 8)->where('batch.remaining_quantity', 8)
            ->where('batch.sold_quantity', 0)->where('batch.missing_quantity', 0)->where('batch.transferred_quantity', 0));
        expect($batch->stockAdjustments()->exists())->toBeFalse();
    }

    $assertSurface(true);
})->with(['inventory', 'Dashboard', 'gallery', 'alerts']);

it('rejects a previously valid handover after the date rollback and fulfills only from the still-valid lot', function (): void {
    $actor = User::factory()->create();
    $actor->assignRole(RolesEnum::ADMIN);
    $this->actingAs($actor);
    $store = Store::factory()->create(['status' => 'active']);
    $first = timezoneExpiryBatch($store, '2026-06-15');
    $second = timezoneExpiryBatch($store, '2026-06-16', $first->productVariant);
    $sales = app(SalesOrderService::class);
    $order = $sales->create([
        'customer_id' => Customer::factory()->create()->id,
        'store_id' => $store->id,
        'items' => [['product_variant_id' => $first->product_variant_id, 'quantity' => 2, 'unit_price' => '20.00']],
    ], $actor);
    $sales->validate($order, $actor);
    $handover = $sales->previewFulfillment($order, $actor);
    expect(array_column($handover['allocations'], 'batch_id'))->toBe([$first->id]);

    activateLotTestTimezone($actor, 'America/Argentina/Buenos_Aires', '2026-06-16');
    expect(array_column($sales->previewFulfillment($order, $actor)['allocations'], 'batch_id'))->toBe([$second->id]);
    $this->travelTo(CarbonImmutable::parse('2026-06-16 03:12:00Z'));
    activateLotTestTimezone($actor, 'America/La_Paz', '2026-06-15');

    $this->from(route('sales-orders.edit', $order))->patch(route('sales-orders.fulfill', $order), ['handover_token' => $handover['token']])
        ->assertRedirect(route('sales-orders.edit', $order))
        ->assertSessionHasErrors(['fulfillment' => 'The handover list is no longer available. Generate a new list.']);
    expect($order->refresh()->status)->toBe(SalesOrderStatus::VALIDATED)
        ->and($order->items()->sole()->stockAllocations)->toBeEmpty()
        ->and($first->refresh()->remaining_quantity)->toBe(8)
        ->and($second->refresh()->remaining_quantity)->toBe(8);

    $fresh = $sales->previewFulfillment($order, $actor);
    expect(array_column($fresh['allocations'], 'batch_id'))->toBe([$second->id]);
    $this->patch(route('sales-orders.fulfill', $order), ['handover_token' => $fresh['token']])
        ->assertRedirect()->assertSessionHasNoErrors();
    expect($order->items()->sole()->stockAllocations()->sole()->batch_id)->toBe($second->id)
        ->and($first->refresh()->remaining_quantity)->toBe(8)
        ->and($first->sold_quantity)->toBe(0)
        ->and($first->status)->toBe('active')
        ->and($second->refresh()->remaining_quantity)->toBe(6)
        ->and($second->sold_quantity)->toBe(2);
});
