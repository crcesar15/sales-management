<?php

declare(strict_types=1);

use App\Enums\PermissionsEnum as Grant;
use App\Models\User;
use App\Services\SettingsService;
use Carbon\CarbonImmutable;
use Database\Seeders\SettingsSeeder;
use Inertia\Testing\AssertableInertia as Assert;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;

it('supplies distinct audit instants for repeated wall times and the current Vue presentation settings', function (): void {
    $this->withoutVite();
    $this->seed(SettingsSeeder::class);
    $manager = User::factory()->create()->givePermissionTo(Grant::ACTIVITY_LOGS_VIEW);
    actingAs($manager);
    $settings = app(SettingsService::class);

    // These instants both display as 01:30 in New York on the fall-back day.
    $this->travelTo(CarbonImmutable::parse('2026-11-01T05:30:00Z'));
    $settings->updateGroup('general', [
        'timezone' => 'America/Halifax',
        'timezone_confirmation' => ['from' => 'America/La_Paz', 'to' => 'America/Halifax', 'version' => 0],
    ], $manager);
    $this->travelTo(CarbonImmutable::parse('2026-11-01T06:30:00Z'));
    $settings->updateGroup('general', [
        'timezone' => 'America/New_York',
        'timezone_confirmation' => ['from' => 'America/Halifax', 'to' => 'America/New_York', 'version' => 1],
    ], $manager);

    $url = route('activity-logs', ['filter' => 'business_timezone', 'event' => 'updated', 'order_direction' => 'asc']);
    $history = fn (Assert $page) => $page->component('ActivityLogs/Index')
        ->where('auth.settings.general.timezone', 'America/New_York')
        ->where('activityLogs.meta.total', 2)
        ->where('activityLogs.data.0.causer.id', $manager->id)
        ->where('activityLogs.data.0.properties.effective_at', '2026-11-01T05:30:00.000000Z')
        ->where('activityLogs.data.0.created_at', '2026-11-01T05:30:00.000000Z')
        ->where('activityLogs.data.1.causer.id', $manager->id)
        ->where('activityLogs.data.1.properties.effective_at', '2026-11-01T06:30:00.000000Z')
        ->where('activityLogs.data.1.created_at', '2026-11-01T06:30:00.000000Z');
    get($url)->assertOk()->assertInertia(fn (Assert $page) => $history($page)
        ->where('auth.settings.general.datetime_format', 'DD/MM/YYYY HH:mm'));

    $this->travelTo(CarbonImmutable::parse('2026-11-01T07:00:00Z'));
    $settings->updateGroup('general', ['datetime_format' => 'YYYY-MM-DD HH:mm'], $manager);
    get($url)->assertOk()->assertInertia(fn (Assert $page) => $history($page)
        ->where('auth.settings.general.datetime_format', 'YYYY-MM-DD HH:mm'));
});
