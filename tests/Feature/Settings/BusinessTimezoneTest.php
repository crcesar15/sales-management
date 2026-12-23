<?php

declare(strict_types=1);

use App\Enums\PermissionsEnum as Grant;
use App\Models\CashRegister;
use App\Models\Setting;
use App\Models\Store;
use App\Models\User;
use App\Services\BusinessClock;
use Carbon\CarbonImmutable;
use Database\Seeders\SettingsSeeder;
use Illuminate\Http\Response;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Activitylog\Models\Activity;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;
use function Pest\Laravel\patchJson;
use function Pest\Laravel\postJson;

beforeEach(function (): void {
    $this->withoutVite();
    $this->travelTo(CarbonImmutable::parse('2026-06-16 03:10:00Z'));
    $this->seed(SettingsSeeder::class);
    Setting::set('timezone', 'America/La_Paz');
});

function businessTimezoneManager(): User
{
    return User::factory()->create()->givePermissionTo(Grant::SETTINGS_MANAGE, Grant::ACTIVITY_LOGS_VIEW);
}

/** @return array{User, CashRegister} */
function businessTimezoneCashier(): array
{
    $register = CashRegister::factory()->for(Store::factory()->create(['status' => 'active']))->create();
    $cashier = User::factory()->create()->givePermissionTo(Grant::SHIFTS_VIEW, Grant::SHIFTS_OPEN, Grant::SHIFTS_CLOSE);
    $cashier->stores()->attach($register->store_id);

    return [$cashier, $register];
}

/**
 * @param  array{from: string, to: string, version: int}|null  $confirmation
 * @param  array<string, string>  $changes
 * @return TestResponse<Response>
 */
function businessTimezoneSave(User $actor, string $target, ?array $confirmation = null, array $changes = []): TestResponse
{
    $payload = [
        ...Arr::only(Setting::group('general'), ['business_name', 'business_address', 'business_phone', 'date_format', 'datetime_format']),
        'timezone' => $target,
        ...$changes,
    ];
    if ($confirmation !== null) {
        $payload['timezone_confirmation'] = $confirmation;
    }

    return actingAs($actor)->from(route('settings'))->put(route('settings.general.update'), $payload);
}

function businessTimezoneVersion(User $manager, string $zone): int
{
    $version = actingAs($manager)->get(route('settings'))->assertOk()->assertInertia(
        fn (Assert $page) => $page->component('Settings/Index')->where('settings.general.timezone', $zone)->has('timezoneVersion'),
    )->inertiaProps('timezoneVersion');
    expect($version)->toBeInt();
    if (is_int($version) === false) {
        throw new UnexpectedValueException('Expected an integer timezone version.');
    }

    return $version;
}

/** @return list<array{from: string, to: string, actor: int, instant: string}> */
function businessTimezoneAudit(User $manager): array
{
    $entries = actingAs($manager)->get(route('activity-logs', ['order_direction' => 'asc', 'per_page' => 100]))->assertOk()
        ->assertInertia(fn (Assert $page) => $page->has('activityLogs.data'))->inertiaProps('activityLogs.data');

    if (is_array($entries) === false) {
        throw new UnexpectedValueException('Expected activity log rows.');
    }

    $audit = [];
    foreach (collect($entries)->where('log_name', 'business_timezone') as $entry) {
        $from = data_get($entry, 'properties.old_timezone');
        $to = data_get($entry, 'properties.new_timezone');
        $actor = data_get($entry, 'causer.id');
        $instant = data_get($entry, 'properties.effective_at');
        if (is_string($from) === false || is_string($to) === false || is_int($actor) === false || is_string($instant) === false) {
            throw new UnexpectedValueException('Expected old and new timezone, actor ID and effective instant in the audit row.');
        }

        $audit[] = ['from' => $from, 'to' => $to, 'actor' => $actor, 'instant' => $instant];
    }

    return $audit;
}

function businessTimezoneOpen(User $cashier, CashRegister $register): int
{
    actingAs($cashier)->post(route('shifts.open'), ['cash_register_id' => $register->id, 'opening_balance' => '100.00'])
        ->assertRedirect(route('shifts'))->assertSessionHasNoErrors();
    $shiftId = get(route('shifts.current-close'))->assertOk()->assertInertia()->inertiaProps('shift.id');
    expect($shiftId)->toBeInt();
    if (is_int($shiftId) === false) {
        throw new UnexpectedValueException('Expected an integer shift ID.');
    }

    return $shiftId;
}

function businessTimezoneClose(User $cashier, int $shift): void
{
    actingAs($cashier);
    $token = postJson(route('shifts.closing-summary', $shift), ['closing_balance' => '100.00', 'exceptional' => false])
        ->assertOk()->json('data.review_token');
    expect($token)->toBeString()->not->toBeEmpty();
    patchJson(route('shifts.close', $shift), ['closing_balance' => '100.00', 'review_token' => $token], ['Prefer' => 'return=representation'])
        ->assertOk()->assertJsonPath('data.status', 'closed')->assertJsonPath('data.closed_at', now()->toISOString());
}

it('rejects a timezone change without explicit confirmation for the current origin and requested target', function (?array $confirmation, array $errors): void {
    if ($confirmation !== null && (
        is_string($confirmation['from'] ?? null) === false
        || is_string($confirmation['to'] ?? null) === false
        || is_int($confirmation['version'] ?? null) === false
    )) {
        throw new UnexpectedValueException('Expected origin, target and version in the confirmation dataset.');
    }

    $manager = businessTimezoneManager();
    $before = Setting::group('general');

    businessTimezoneSave($manager, 'America/Argentina/Buenos_Aires', $confirmation, ['business_name' => 'Rejected draft'])
        ->assertRedirect(route('settings'))->assertSessionHasErrors($errors);

    expect(Setting::group('general'))->toBe($before)
        ->and(businessTimezoneAudit($manager))->toBeEmpty()
        ->and(businessTimezoneVersion($manager, 'America/La_Paz'))->toBe(0);
})->with([
    'missing confirmation' => [null, ['timezone_confirmation' => 'Confirm the business timezone change.']],
    'confirmation for a different target' => [['from' => 'America/La_Paz', 'to' => 'UTC', 'version' => 0],
        ['timezone_confirmation' => 'The confirmed timezone does not match the requested timezone.']],
    'confirmation for a different origin' => [['from' => 'UTC', 'to' => 'America/Argentina/Buenos_Aires', 'version' => 0],
        ['settings' => 'The business timezone changed. Review and confirm the change again.']],
]);

it('keeps the old day through a rejected cross-store change and preserves reference and proven history through two confirmed changes', function (): void {
    $manager = businessTimezoneManager();
    [$cashier, $register] = businessTimezoneCashier();
    $manager->stores()->attach(Store::factory()->create(['status' => 'active']));
    $firstZone = 'America/La_Paz';
    $secondZone = 'America/Argentina/Buenos_Aires';
    $shift = businessTimezoneOpen($cashier, $register);
    $before = Setting::group('general');
    $firstConfirmation = ['from' => $firstZone, 'to' => $secondZone, 'version' => 0];

    businessTimezoneSave($manager, $secondZone, $firstConfirmation, ['business_name' => 'Rejected draft'])
        ->assertRedirect(route('settings'))->assertSessionHasErrors(['settings' => 'Close all open cash register shifts before changing the business timezone.']);
    expect(Setting::group('general'))->toBe($before)
        ->and(businessTimezoneAudit($manager))->toBeEmpty()
        ->and(businessTimezoneVersion($manager, $firstZone))->toBe(0);
    actingAs($cashier)->get(route('shifts.show', $shift))->assertOk()->assertInertia(
        fn (Assert $page) => $page->where('shift.status', 'open')->where('shift.closed_at', null)
            ->where('shift.business_date', '2026-06-15')->where('shift.business_timezone', $firstZone),
    );

    $this->travelTo(CarbonImmutable::parse('2026-06-16 03:20:00Z'));
    businessTimezoneClose($cashier, $shift);
    expect(Setting::group('general'))->toBe($before)->and(businessTimezoneAudit($manager))->toBeEmpty();
    businessTimezoneSave($manager, $secondZone)
        ->assertRedirect(route('settings'))->assertSessionHasErrors(['timezone_confirmation' => 'Confirm the business timezone change.']);
    expect(Setting::group('general'))->toBe($before)->and(businessTimezoneAudit($manager))->toBeEmpty();

    $firstInstant = CarbonImmutable::parse('2026-06-16 03:45:00Z');
    $this->travelTo($firstInstant);
    $freshConfirmation = [...$firstConfirmation, 'version' => businessTimezoneVersion($manager, $firstZone)];
    businessTimezoneSave($manager, $secondZone, $freshConfirmation)->assertRedirect(route('settings'))->assertSessionHasNoErrors();
    expect(Setting::get('timezone'))->toBe($secondZone);
    $firstAudit = ['from' => $firstZone, 'to' => $secondZone, 'actor' => $manager->id, 'instant' => $firstInstant->toISOString()];
    expect(businessTimezoneAudit($manager))->toBe([$firstAudit]);

    $legacyInstant = CarbonImmutable::parse('2026-06-16 03:30:00Z');
    $classifications = function () use ($legacyInstant, $firstInstant): array {
        $clock = app(BusinessClock::class);

        return [
            $clock->classifyDate($legacyInstant),
            $clock->classifyDate($legacyInstant, '2026-06-14'),
            $clock->classifyDate($firstInstant),
        ];
    };
    $expected = [
        ['date' => '2026-06-15', 'source' => 'reference'],
        ['date' => '2026-06-14', 'source' => 'proven'],
        ['date' => '2026-06-16', 'source' => 'proven'],
    ];
    expect($classifications())->toBe($expected);

    $this->travelTo(CarbonImmutable::parse('2026-06-16 03:46:00Z'));
    $nextShift = businessTimezoneOpen($cashier, $register);
    get(route('shifts.show', $nextShift))->assertOk()->assertInertia(
        fn (Assert $page) => $page->where('shift.business_date', '2026-06-16')->where('shift.business_timezone', $secondZone)
            ->where('shift.opened_at', '2026-06-16T03:46:00.000000Z'),
    );
    businessTimezoneClose($cashier, $nextShift);

    $secondManager = businessTimezoneManager();
    $secondInstant = CarbonImmutable::parse('2026-06-16 03:55:00Z');
    $this->travelTo($secondInstant);
    $secondConfirmation = ['from' => $secondZone, 'to' => $firstZone, 'version' => businessTimezoneVersion($secondManager, $secondZone)];
    expect($secondConfirmation['version'])->toBe(1);
    businessTimezoneSave($secondManager, $firstZone, $secondConfirmation)->assertRedirect(route('settings'))->assertSessionHasNoErrors();
    $secondAudit = ['from' => $secondZone, 'to' => $firstZone, 'actor' => $secondManager->id, 'instant' => $secondInstant->toISOString()];
    expect($classifications())->toBe($expected)
        ->and(app(BusinessClock::class)->classifyDate($secondInstant))->toBe(['date' => '2026-06-15', 'source' => 'proven'])
        ->and(businessTimezoneAudit($manager))->toBe([$firstAudit, $secondAudit]);
    actingAs($cashier)->get(route('shifts.show', $shift))->assertOk()->assertInertia(
        fn (Assert $page) => $page->where('shift.status', 'closed')->where('shift.closure_timing', 'on_time')
            ->where('shift.business_date', '2026-06-15')->where('shift.business_timezone', $firstZone)
            ->where('shift.opened_at', '2026-06-16T03:10:00.000000Z')->where('shift.closed_at', '2026-06-16T03:20:00.000000Z'),
    );

    $after = Setting::group('general');
    businessTimezoneSave($manager, $secondZone, $firstConfirmation, ['business_name' => 'Stale draft'])
        ->assertRedirect(route('settings'))->assertSessionHasErrors(['settings' => 'The business timezone changed. Review and confirm the change again.']);
    expect(Setting::group('general'))->toBe($after)
        ->and(businessTimezoneVersion($manager, $firstZone))->toBe(2)
        ->and(businessTimezoneAudit($manager))->toBe([$firstAudit, $secondAudit]);
});

it('keeps format-only saves available with an open shift and without a timezone confirmation', function (): void {
    $manager = businessTimezoneManager();
    [$cashier, $register] = businessTimezoneCashier();
    $shift = businessTimezoneOpen($cashier, $register);
    $before = Setting::group('general');
    $formats = ['date_format' => 'DD-MM-YYYY', 'datetime_format' => 'DD-MM-YYYY HH:mm'];

    businessTimezoneSave($manager, 'America/La_Paz', changes: $formats)->assertRedirect(route('settings'))->assertSessionHasNoErrors();

    expect(Setting::group('general'))->toBe(array_replace($before, $formats))->and(businessTimezoneAudit($manager))->toBeEmpty();
    actingAs($cashier)->get(route('shifts.show', $shift))->assertOk()->assertInertia(
        fn (Assert $page) => $page->where('shift.status', 'open')->where('shift.business_date', '2026-06-15')
            ->where('shift.business_timezone', 'America/La_Paz')->where('shift.opened_at', '2026-06-16T03:10:00.000000Z'),
    );
});

it('uses the La Paz fallback for opening and permits confirmed activation from it after closing', function (): void {
    Setting::query()->where('key', 'timezone')->delete();
    $manager = businessTimezoneManager();
    [$cashier, $register] = businessTimezoneCashier();
    $shift = businessTimezoneOpen($cashier, $register);
    get(route('shifts.show', $shift))->assertOk()->assertInertia(
        fn (Assert $page) => $page->where('shift.business_date', '2026-06-15')->where('shift.business_timezone', 'America/La_Paz')
            ->where('auth.settings.general.timezone', 'America/La_Paz'),
    );
    $target = 'America/Argentina/Buenos_Aires';
    $confirm = ['from' => 'America/La_Paz', 'to' => $target, 'version' => businessTimezoneVersion($manager, 'America/La_Paz')];
    businessTimezoneSave($manager, $target, $confirm)->assertRedirect(route('settings'))
        ->assertSessionHasErrors(['settings' => 'Close all open cash register shifts before changing the business timezone.']);
    expect(Setting::get('timezone'))->toBeNull()->and(businessTimezoneAudit($manager))->toBeEmpty();

    $this->travelTo(CarbonImmutable::parse('2026-06-16 03:20:00Z'));
    businessTimezoneClose($cashier, $shift);
    $confirm['version'] = businessTimezoneVersion($manager, 'America/La_Paz');
    businessTimezoneSave($manager, $target, $confirm)->assertRedirect(route('settings'))->assertSessionHasNoErrors();
    expect(Setting::get('timezone'))->toBe($target)
        ->and(businessTimezoneAudit($manager))->toBe([['from' => 'America/La_Paz', 'to' => $target, 'actor' => $manager->id, 'instant' => now()->toISOString()]]);
});

it('rolls back activation and shift opening if their audit writes fail', function (): void {
    $manager = businessTimezoneManager();
    [$cashier, $register] = businessTimezoneCashier();
    $before = Setting::group('general');
    $simulateFailure = true;
    $shouldFail = function () use (&$simulateFailure): bool {
        return $simulateFailure;
    };
    Exceptions::fake();
    Event::listen('eloquent.creating: ' . Activity::class, function (Activity $activity) use ($shouldFail): void {
        if ($shouldFail() && in_array($activity->log_name, ['business_timezone', 'cash_register_shift'], true)) {
            throw new RuntimeException('Synthetic audit write failed.');
        }
    });

    actingAs($cashier)->post(route('shifts.open'), ['cash_register_id' => $register->id, 'opening_balance' => '100.00'])
        ->assertInternalServerError();
    get(route('shifts.current-close'))->assertNotFound();

    $target = 'America/Argentina/Buenos_Aires';
    businessTimezoneSave($manager, $target, ['from' => 'America/La_Paz', 'to' => $target, 'version' => 0], ['business_name' => 'Rolled-back draft'])
        ->assertInternalServerError();
    Exceptions::assertReportedCount(2);
    Exceptions::assertReported(fn (RuntimeException $exception): bool => $exception->getMessage() === 'Synthetic audit write failed.');
    expect(Setting::group('general'))->toBe($before)
        ->and(businessTimezoneVersion($manager, 'America/La_Paz'))->toBe(0)
        ->and(businessTimezoneAudit($manager))->toBeEmpty();

    $simulateFailure = false;
    $shift = businessTimezoneOpen($cashier, $register);
    get(route('shifts.show', $shift))->assertOk()->assertInertia(
        fn (Assert $page) => $page->where('shift.business_date', '2026-06-15')->where('shift.business_timezone', 'America/La_Paz'),
    );
});
