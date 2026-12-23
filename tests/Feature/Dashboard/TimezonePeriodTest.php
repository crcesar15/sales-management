<?php

declare(strict_types=1);

/** @pest-property User $reader */

use App\Enums\RolesEnum;
use App\Models\SalesOrder;
use App\Models\Store;
use App\Models\User;
use App\Services\BusinessClock;
use App\Services\SettingsService;
use Carbon\CarbonImmutable;
use Database\Seeders\SettingsSeeder;
use Illuminate\Support\Collection;
use Inertia\Testing\AssertableInertia as Assert;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;
use function Pest\Laravel\getJson;

beforeEach(function (): void {
    $this->withoutVite();
    $this->travelTo(CarbonImmutable::parse('2026-06-16 03:50:00Z'));
    $this->seed(SettingsSeeder::class);
    $this->reader = User::factory()->create()->assignRole(RolesEnum::ADMIN);
    actingAs($this->reader);
});

it('accepts each inclusive calendar anniversary and rejects one extra day', function (string $from, string $lastDay, string $extraDay): void {
    get(route('home', ['preset' => 'custom', 'from' => $from, 'to' => $lastDay]))->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('dashboard.filters.from', $from)->where('dashboard.filters.to', $lastDay)
        ->where('dashboard.period.start', "{$from}T04:00:00.000000Z")
        ->where('dashboard.period.end', "{$extraDay}T04:00:00.000000Z"));

    getJson(route('home', ['preset' => 'custom', 'from' => $from, 'to' => $extraDay]))
        ->assertUnprocessable()->assertJsonPath('errors.to.0', 'Seleccione un período de un año o menos.');
})->with([
    'ends on leap day' => ['2023-03-01', '2024-02-29', '2024-03-01'],
    'starts on leap day' => ['2024-02-29', '2025-02-28', '2025-03-01'],
    'an earlier non-leap year' => ['2018-01-01', '2018-12-31', '2019-01-01'],
]);

it('rejects the 16th if it has no elapsed segment even with a prior timezone activation', function (): void {
    $clock = app(BusinessClock::class);
    app(SettingsService::class)->updateGroup('general', [
        'timezone' => 'America/New_York',
        'timezone_confirmation' => ['from' => $clock->currentZone(), 'to' => 'America/New_York', 'version' => $clock->version()],
    ], $this->reader);
    expect($clock->localNow()->toDateString())->toBe('2026-06-15');

    getJson(route('home', ['preset' => 'custom', 'from' => '2026-06-16', 'to' => '2026-06-16']))
        ->assertUnprocessable()->assertJsonPath('errors.to.0', 'La fecha final no puede ser futura.');
});

it('does not resolve or publish comparison figures when comparison is off', function (): void {
    get(route('home', ['comparison' => 'off']))->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('dashboard.filters.comparison', 'off')->where('dashboard.comparison', null)
        ->where('dashboard.period.comparison_start', null)->where('dashboard.period.comparison_end', null)
        ->where('dashboard.trend.points', fn (Collection $points): bool => $points->isNotEmpty()
            && $points->every(fn (array $point): bool => $point['comparison'] === null && $point['comparison_at'] === null && $point['exact']['comparison'] === null)));
});

it('compares March month-to-date with the actual February end or equivalent local time', function (string $today, string $start, string $end): void {
    $this->travelTo(CarbonImmutable::parse("{$today}T18:00:00Z"));

    get(route('home', ['preset' => 'month_to_date']))->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('dashboard.period.comparison_start', "{$start}T04:00:00.000000Z")
        ->where('dashboard.period.comparison_end', $end));
})->with([
    'March 29 after common February' => ['2025-03-29', '2025-02-01', '2025-03-01T04:00:00.000000Z'],
    'March 30 after common February' => ['2025-03-30', '2025-02-01', '2025-03-01T04:00:00.000000Z'],
    'March 31 after common February' => ['2025-03-31', '2025-02-01', '2025-03-01T04:00:00.000000Z'],
    'March 29 after leap February' => ['2024-03-29', '2024-02-01', '2024-02-29T18:00:00.000000Z'],
    'March 30 after leap February' => ['2024-03-30', '2024-02-01', '2024-03-01T04:00:00.000000Z'],
    'March 31 after leap February' => ['2024-03-31', '2024-02-01', '2024-03-01T04:00:00.000000Z'],
]);

it('preserves the preceding comparison boundaries of rolling and custom presets', function (string $preset, string $start, string $end): void {
    $this->travelTo(CarbonImmutable::parse('2026-06-15T18:00:00Z'));

    get(route('home', ['preset' => $preset, 'from' => '2026-06-01', 'to' => '2026-06-03']))->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('dashboard.period.comparison_start', $start)->where('dashboard.period.comparison_end', $end));
})->with([
    'past seven days' => ['last_7_days', '2026-06-02T04:00:00.000000Z', '2026-06-08T18:00:00.000000Z'],
    'past thirty days' => ['last_30_days', '2026-04-17T04:00:00.000000Z', '2026-05-16T18:00:00.000000Z'],
    'three complete custom days' => ['custom', '2026-05-29T04:00:00.000000Z', '2026-06-01T04:00:00.000000Z'],
]);

it('uses local midnights and distinct trend buckets through daylight-saving gaps and overlaps', function (string $date, string $start, string $end, string $first, string $second, int $hours): void {
    $this->travelTo(CarbonImmutable::parse('2026-01-01T12:00:00Z'));
    $clock = app(BusinessClock::class);
    app(SettingsService::class)->updateGroup('general', [
        'timezone' => 'America/New_York',
        'timezone_confirmation' => ['from' => $clock->currentZone(), 'to' => 'America/New_York', 'version' => $clock->version()],
    ], $this->reader);
    expect($clock->currentZone())->toBe('America/New_York');

    $this->travelTo(CarbonImmutable::parse($end)->addDay());
    $store = Store::factory()->create(['status' => 'active']);
    foreach ([[$first, '11'], [$second, '23'], [$end, '59']] as [$instant, $amount]) {
        SalesOrder::factory()->create([
            'store_id' => $store->id, 'user_id' => $this->reader->id, 'status' => 'fulfilled',
            'fulfilled_at' => CarbonImmutable::parse($instant), 'sub_total' => $amount, 'total' => $amount, 'discount' => '0', 'tax_amount' => '0',
        ]);
    }

    get(route('home', ['preset' => 'custom', 'from' => $date, 'to' => $date]))->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('dashboard.period.start', $start)->where('dashboard.period.end', $end)
        ->where('dashboard.sales.order_count', 2)->where('dashboard.sales.exact.net_sales', '34')
        ->where('dashboard.trend.granularity', 'hour')->has('dashboard.trend.points', $hours)
        ->where('dashboard.trend.points', function (Collection $points) use ($first, $second): bool {
            $nonempty = $points->filter(fn (array $point): bool => $point['exact']['sales'] !== '0')
                ->mapWithKeys(fn (array $point): array => [CarbonImmutable::parse($point['at'])->utc()->format('H:i') => $point['exact']['sales']]);

            return $nonempty->all() === [CarbonImmutable::parse($first)->startOfHour()->format('H:i') => '11', CarbonImmutable::parse($second)->startOfHour()->format('H:i') => '23'];
        }));
})->with([
    'spring forward: no 02:00 hour' => ['2026-03-08', '2026-03-08T05:00:00.000000Z', '2026-03-09T04:00:00.000000Z', '2026-03-08T06:30:00Z', '2026-03-08T07:30:00Z', 23],
    'fall back: two 01:00 hours' => ['2026-11-01', '2026-11-01T04:00:00.000000Z', '2026-11-02T05:00:00.000000Z', '2026-11-01T05:30:00Z', '2026-11-01T06:30:00Z', 25],
]);

it('compares Today with the same weekday at equivalent wall time across a seasonal offset change', function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-01-01T12:00:00Z'));
    $clock = app(BusinessClock::class);
    app(SettingsService::class)->updateGroup('general', [
        'timezone' => 'America/New_York',
        'timezone_confirmation' => ['from' => $clock->currentZone(), 'to' => 'America/New_York', 'version' => $clock->version()],
    ], $this->reader);
    $this->travelTo(CarbonImmutable::parse('2026-03-08T18:00:00Z'));

    get(route('home'))->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('dashboard.period.comparison_start', '2026-03-01T05:00:00.000000Z')
        ->where('dashboard.period.comparison_end', '2026-03-01T19:00:00.000000Z'));
});
