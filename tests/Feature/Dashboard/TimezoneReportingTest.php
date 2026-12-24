<?php

declare(strict_types=1);

use App\Enums\CashRegisterShiftStatus;
use App\Enums\PermissionsEnum as Grant;
use App\Enums\RolesEnum;
use App\Models\CashRegister;
use App\Models\CashRegisterShift;
use App\Models\SalesOrder;
use App\Models\SalesOrderPayment;
use App\Models\Store;
use App\Models\User;
use App\Services\BusinessClock;
use App\Services\SalesOrderService;
use App\Services\SettingsService;
use Carbon\CarbonImmutable;
use Database\Seeders\SettingsSeeder;
use Illuminate\Support\Collection;
use Inertia\Testing\AssertableInertia as Assert;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;
use function Pest\Laravel\getJson;

function activateReportingTimezone(User $actor, string $zone): void
{
    $clock = app(BusinessClock::class);
    $version = $clock->version();
    app(SettingsService::class)->updateGroup('general', [
        'timezone' => $zone,
        'timezone_confirmation' => ['from' => $clock->currentZone(), 'to' => $zone, 'version' => $version],
    ], $actor);

    expect($clock->version())->toBe($version + 1)->and($clock->currentZone())->toBe($zone);
}

/** @return array{SalesOrder, CashRegisterShift} */
function timezoneReportingEvent(CashRegister $register, User $actor, string $instant, string $amount, string $difference): array
{
    $order = SalesOrder::factory()->create([
        'store_id' => $register->store_id,
        'user_id' => $actor->id,
        'status' => 'fulfilled',
        'payment_status' => 'pending',
        'created_at' => '2026-06-14 12:00:00',
        'fulfilled_at' => $instant,
        'sub_total' => $amount,
        'total' => $amount,
        'tax_amount' => '0',
        'discount' => '0',
    ]);
    $shift = CashRegisterShift::factory()->create([
        'cash_register_id' => $register->id,
        'user_id' => $actor->id,
        'status' => 'closed',
        'opened_at' => CarbonImmutable::parse($instant, 'UTC')->subSecond(),
        'closed_at' => $instant,
        'difference' => $difference,
    ]);
    SalesOrderPayment::factory()->create([
        'sales_order_id' => $order->id,
        'user_id' => $actor->id,
        'cash_register_shift_id' => $shift->id,
        'payment_method' => 'cash',
        'amount' => $amount,
        'created_at' => $instant,
    ]);

    return [$order, $shift];
}

/** @pest-property User $manager
 * @pest-property CashRegister $register
 * @pest-property list<int> $saleIds
 * @pest-property list<int> $shiftIds
 */
beforeEach(function (): void {
    $this->withoutVite();
    $this->travelTo(CarbonImmutable::parse('2026-06-16 03:19:59Z'));
    $this->seed(SettingsSeeder::class);
    $this->manager = User::factory()->create()->assignRole(RolesEnum::ADMIN);
    $this->register = CashRegister::factory()->for(Store::factory()->create(['status' => 'active']))->create();
    actingAs($this->manager);

    $clock = app(BusinessClock::class);
    expect($clock->localNow()->toDateString())->toBe('2026-06-15');
    timezoneReportingEvent($this->register, $this->manager, '2026-06-15 03:59:59', '101', '101');
    [$startSale, $startShift] = timezoneReportingEvent($this->register, $this->manager, '2026-06-15 04:00:00', '11', '-2');
    [$firstSale, $firstShift] = timezoneReportingEvent($this->register, $this->manager, '2026-06-16 03:19:59', '13', '3');

    $this->travelTo(CarbonImmutable::parse('2026-06-16 03:20:00Z'));
    activateReportingTimezone($this->manager, 'America/Halifax');
    expect($clock->localNow()->toDateString())->toBe('2026-06-16');
    timezoneReportingEvent($this->register, $this->manager, '2026-06-16 03:20:00', '23', '-5');
    $this->travelTo(CarbonImmutable::parse('2026-06-16 03:39:59Z'));
    timezoneReportingEvent($this->register, $this->manager, '2026-06-16 03:39:59', '29', '7');

    $this->travelTo(CarbonImmutable::parse('2026-06-16 03:40:00Z'));
    activateReportingTimezone($this->manager, 'America/La_Paz');
    expect($clock->localNow()->toDateString())->toBe('2026-06-15');
    [$returnSale, $returnShift] = timezoneReportingEvent($this->register, $this->manager, '2026-06-16 03:40:00', '37', '-11');
    $this->travelTo(CarbonImmutable::parse('2026-06-16 03:50:00Z'));
    timezoneReportingEvent($this->register, $this->manager, '2026-06-16 03:50:00', '43', '13');
    timezoneReportingEvent($this->register, $this->manager, '2026-06-16 04:05:00', '59', '17');

    $this->saleIds = [$startSale->id, $firstSale->id, $returnSale->id];
    $this->shiftIds = [$startShift->id, $firstShift->id, $returnShift->id];
});

it('groups Today by both segments of the original 15th without counting the elapsed 16th or the cutoff', function (): void {
    get(route('home'))->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('Dashboard/Index')
        ->where('dashboard.filters.preset', 'today')->where('dashboard.filters.from', '2026-06-15')->where('dashboard.filters.to', '2026-06-15')
        ->where('dashboard.sales.order_count', 3)->where('dashboard.sales.exact.net_sales', '61')
        ->where('dashboard.collections.exact.total', '61')
        ->where('dashboard.shifts.closed_count', 3)
        ->where('dashboard.shifts.exact.shortages', '13')->where('dashboard.shifts.exact.overages', '3')
        ->where('dashboard.trend.points', fn (Collection $points): bool => (float) array_sum($points->pluck('sales')->all()) === 61.0)
        ->where('dashboard.period.segments', [
            ['start' => '2026-06-15T04:00:00.000000Z', 'end' => '2026-06-16T03:20:00.000000Z', 'timezone' => 'America/La_Paz'],
            ['start' => '2026-06-16T03:40:00.000000Z', 'end' => '2026-06-16T03:50:00.000000Z', 'timezone' => 'America/La_Paz'],
        ])->where('dashboard.period.timezone_changed', true));
});

it('reports only the elapsed pre-change 16th and keeps live operations out of period sales and closes', function (): void {
    $open = CashRegisterShift::factory()->create([
        'cash_register_id' => $this->register->id, 'user_id' => $this->manager->id,
        'status' => 'open', 'opened_at' => '2026-06-16 03:45:00',
    ]);
    $undelivered = SalesOrder::factory()->create([
        'store_id' => $this->register->store_id, 'user_id' => $this->manager->id,
        'status' => 'validated', 'fulfilled_at' => null, 'payment_status' => 'pending',
    ]);
    SalesOrderPayment::factory()->create([
        'sales_order_id' => $undelivered->id, 'user_id' => $this->manager->id,
        'payment_method' => 'qr', 'amount' => '19', 'created_at' => '2026-06-16 03:25:00',
    ]);

    get(route('home', ['preset' => 'custom', 'from' => '2026-06-16', 'to' => '2026-06-16']))->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('dashboard.filters.from', '2026-06-16')->where('dashboard.filters.to', '2026-06-16')
            ->where('dashboard.period.elapsed_only', true)
            ->where('dashboard.period.segments', [
                ['start' => '2026-06-16T03:20:00.000000Z', 'end' => '2026-06-16T03:40:00.000000Z', 'timezone' => 'America/Halifax'],
            ])->where('dashboard.period.end', '2026-06-16T03:40:00.000000Z')
            ->where('dashboard.sales.order_count', 2)->where('dashboard.sales.exact.net_sales', '52')
            ->where('dashboard.collections.exact.total', '71')
            ->where('dashboard.shifts.closed_count', 2)->where('dashboard.shifts.exact.shortages', '5')
            ->where('dashboard.shifts.exact.overages', '7')
            ->where('dashboard.shifts.open_count', 1)->where('dashboard.shifts.open.0.id', $open->id));
});

it('does not extend the elapsed-day exception to unrelated future dates', function (): void {
    getJson(route('home', ['preset' => 'custom', 'from' => '2026-06-17', 'to' => '2026-06-17']))
        ->assertUnprocessable()->assertJsonPath('errors.to.0', 'La fecha final no puede ser futura.');
});

it('applies the same segment selection to the prior weekday comparison', function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-06-23T03:50:00Z'));

    get(route('home'))->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('dashboard.period.comparison_start', '2026-06-15T04:00:00.000000Z')
        ->where('dashboard.period.comparison_end', '2026-06-16T03:50:00.000000Z')
        ->where('dashboard.comparison.order_count', 3)->where('dashboard.comparison.exact.net_sales', '61')
        ->where('dashboard.trend.points', fn (Collection $points): bool => (float) array_sum($points->pluck('comparison')->all()) === 61.0));
});

it('replays an authorized Dashboard selection in detail after a later activation without widening scope', function (string $link, string $detailRoute, string $rows, string $basis, Grant $grant): void {
    $reader = User::factory()->create()->givePermissionTo(Grant::SALES_VIEW, Grant::SALES_VIEW_ALL, Grant::SHIFTS_VIEW, Grant::SHIFTS_VIEW_ALL);
    $otherRegister = CashRegister::factory()->for(Store::factory()->create(['status' => 'active']))->create();
    $reader->stores()->attach([$this->register->store_id, $otherRegister->store_id]);
    timezoneReportingEvent($otherRegister, $this->manager, '2026-06-16 03:45:00', '201', '21');

    $url = actingAs($reader)->get(route('home', ['store_id' => $this->register->store_id, 'comparison' => 'off']))
        ->assertOk()->assertInertia(fn (Assert $page) => $page->has("dashboard.links.$link"))
        ->inertiaProps("dashboard.links.$link");
    if (! is_string($url)) {
        throw new UnexpectedValueException('Expected a Dashboard detail URL.');
    }

    $this->travelTo(CarbonImmutable::parse('2026-06-16 04:30:00Z'));
    activateReportingTimezone($this->manager, 'America/New_York');
    expect(app(BusinessClock::class)->localNow()->toDateString())->toBe('2026-06-16');
    $expected = $rows === 'orders' ? $this->saleIds : $this->shiftIds;
    get($url)->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('filters.date_basis', $basis)->where('filters.store_id', $this->register->store_id)
        ->where("$rows.meta.total", 3)->where("$rows.data", fn (Collection $data): bool => $data->pluck('id')->sort()->values()->all() === $expected));

    getJson(route($detailRoute, ['report_period' => 'invalid-selection']))->assertUnprocessable()->assertJsonValidationErrors('report_period');

    $reader->stores()->detach($this->register->store_id);
    actingAs(User::query()->findOrFail($reader->id))->getJson($url)->assertForbidden();
    $reader->stores()->attach($this->register->store_id);
    $reader->revokePermissionTo($grant);
    actingAs(User::query()->findOrFail($reader->id))->getJson($url)->assertForbidden();
})->with([
    'sales fulfillments' => ['sales', 'sales-orders', 'orders', 'fulfilled', Grant::SALES_VIEW],
    'shift closings' => ['shifts', 'shifts', 'shifts', 'closed', Grant::SHIFTS_VIEW],
]);

it('preserves existing sales and shift list inputs without a Dashboard selection', function (): void {
    $scope = ['store_id' => $this->register->store_id, 'report_to' => '2026-06-15T04:01:00Z'];
    get(route('sales-orders', [...$scope, 'date_basis' => 'fulfilled', 'from' => '2026-06-15', 'to' => '2026-06-15']))
        ->assertOk()->assertInertia(fn (Assert $page) => $page->where('orders.meta.total', 1)->where('orders.data.0.id', $this->saleIds[0]));
    get(route('shifts', [...$scope, 'date_basis' => 'closed', 'date_from' => '2026-06-15', 'date_to' => '2026-06-15']))
        ->assertOk()->assertInertia(fn (Assert $page) => $page->where('shifts.meta.total', 1)->where('shifts.data.0.id', $this->shiftIds[0]));
});

it('counts real QR receipts on their own side of a timezone change within the same second', function (bool $elapsed): void {
    $sales = app(SalesOrderService::class);
    $storeId = $this->register->store_id;
    $validated = SalesOrder::factory()->state(['user_id' => $this->manager->id, 'status' => 'validated', 'origin' => 'administration']);
    $before = $validated->create(['store_id' => $storeId, 'sub_total' => '7', 'total' => '7']);
    $after = $validated->create(['store_id' => $storeId, 'sub_total' => '10', 'total' => '10']);
    $otherStore = Store::factory()->create(['status' => 'active']);
    $outside = $validated->create(['store_id' => $otherStore->id, 'sub_total' => '100', 'total' => '100']);

    $this->manager->stores()->attach([$storeId, $otherStore->id]);
    $otherRegister = CashRegister::factory()->for($otherStore)->create();
    $openReceivingShift = fn (CashRegister $register): CashRegisterShift => CashRegisterShift::factory()
        ->for($register, 'register')->for($this->manager, 'cashier')->create();
    $closeReceivingShift = fn (CashRegisterShift $shift): bool => $shift->update([
        'status' => CashRegisterShiftStatus::CLOSED,
        'closed_at' => now(),
    ]);

    $this->travelTo(CarbonImmutable::parse('2026-06-16T03:51:00.125000Z'));
    $beforeShift = $openReceivingShift($this->register);
    $sales->pay($before, [['payment_method' => 'qr', 'amount' => '7']], $this->manager);
    $this->travelTo(CarbonImmutable::parse('2026-06-16T03:51:00.250000Z'));
    $closeReceivingShift($beforeShift);
    activateReportingTimezone($this->manager, 'America/Halifax');
    $this->travelTo(CarbonImmutable::parse('2026-06-16T03:51:00.750000Z'));
    $afterShift = $openReceivingShift($this->register);
    $sales->pay($after, [['payment_method' => 'qr', 'amount' => '10']], $this->manager);
    $this->travelTo(CarbonImmutable::parse('2026-06-16T03:51:00.875000Z'));
    $closeReceivingShift($afterShift);
    $outsideShift = $openReceivingShift($otherRegister);
    $sales->pay($outside, [['payment_method' => 'qr', 'amount' => '100']], $this->manager);
    $closeReceivingShift($outsideShift);

    $this->travelTo(CarbonImmutable::parse('2026-06-16T03:52:00Z'));
    $scope = ['store_id' => $storeId, 'comparison' => 'off'];
    $fifteenth = ['preset' => 'custom', 'from' => '2026-06-15', 'to' => '2026-06-15'];
    $sixteenth = ['preset' => 'today'];
    if ($elapsed) {
        activateReportingTimezone($this->manager, 'America/La_Paz');
        $this->travelTo(CarbonImmutable::parse('2026-06-16T03:53:00Z'));
        $fifteenth = ['preset' => 'today'];
        $sixteenth = ['preset' => 'custom', 'from' => '2026-06-16', 'to' => '2026-06-16'];
    }

    get(route('home', [...$scope, ...$fifteenth]))->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('dashboard.filters.store_id', $storeId)->where('dashboard.filters.from', '2026-06-15')->where('dashboard.filters.to', '2026-06-15')
        ->where('dashboard.sales.order_count', 4)->where('dashboard.sales.exact.net_sales', '104')
        ->where('dashboard.collections.exact.total', '111')
        ->has('dashboard.collections.methods', 2)
        ->where('dashboard.collections.methods.1.method', 'qr')->where('dashboard.collections.methods.1.exact.amount', '7'));

    get(route('home', [...$scope, ...$sixteenth]))->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('dashboard.filters.store_id', $storeId)->where('dashboard.filters.from', '2026-06-16')->where('dashboard.filters.to', '2026-06-16')
        ->where('dashboard.period.elapsed_only', $elapsed)
        ->where('dashboard.period.segments', [
            ['start' => '2026-06-16T03:20:00.000000Z', 'end' => '2026-06-16T03:40:00.000000Z', 'timezone' => 'America/Halifax'],
            ['start' => '2026-06-16T03:51:00.250000Z', 'end' => '2026-06-16T03:52:00.000000Z', 'timezone' => 'America/Halifax'],
        ])
        ->where('dashboard.sales.order_count', 2)->where('dashboard.sales.exact.net_sales', '52')
        ->where('dashboard.collections.exact.total', '62')
        ->has('dashboard.collections.methods', 2)
        ->where('dashboard.collections.methods.1.method', 'qr')->where('dashboard.collections.methods.1.exact.amount', '10'));

    foreach ([
        [$before, '2026-06-16T03:51:00.125000Z', '2026-06-15'],
        [$after, '2026-06-16T03:51:00.750000Z', '2026-06-16'],
    ] as [$order, $effectiveAt, $businessDate]) {
        get(route('sales-orders.show', $order))->assertRedirect(route('sales-orders.edit', $order));
        get(route('sales-orders.edit', $order))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('order.status', 'validated')->where('order.payment_status', 'paid')
            ->has('order.payments', 1)->where('order.payments.0.payment_method', 'qr')
            ->where('order.payments.0.effective_at', $effectiveAt)->where('order.payments.0.effective_business_date', $businessDate)
            ->where('order.payments.0.business_date_source', 'proven'));
    }
})->with([
    'current business day' => [false],
    'elapsed business day after returning to La Paz' => [true],
]);
