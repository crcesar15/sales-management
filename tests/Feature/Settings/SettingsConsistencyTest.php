<?php

declare(strict_types=1);

use App\Enums\PermissionsEnum;
use App\Enums\RolesEnum;
use App\Models\Setting;
use App\Models\Store;
use App\Models\User;
use Database\Seeders\SettingsSeeder;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Route;

beforeEach(function (): void {
    $this->withoutVite();
    $this->seed(SettingsSeeder::class);
    Cache::flush();
});

/** @return array<string, string> */
function consistencyGeneral(): array
{
    return [
        'business_name' => 'Changed business',
        'timezone' => 'America/La_Paz',
        'date_format' => 'YYYY-MM-DD',
        'datetime_format' => 'YYYY-MM-DD HH:mm',
    ];
}

function consistencyManager(): User
{
    $user = User::factory()->create();
    $user->givePermissionTo(PermissionsEnum::SETTINGS_MANAGE->value);

    return $user;
}

it('retires both API registrations and URLs without affecting web or unrelated API', function (): void {
    $manager = User::factory()->create();
    $manager->assignRole(RolesEnum::ADMIN);
    $manager->givePermissionTo(PermissionsEnum::SETTINGS_MANAGE->value);
    $before = Setting::query()->orderBy('key')->pluck('value', 'key')->all();

    expect(Route::has('api.v1.settings'))->toBeFalse()
        ->and(Route::has('api.v1.settings.update'))->toBeFalse();
    foreach (Route::getRoutes()->getRoutes() as $route) {
        if ($route->uri() === 'api/v1/settings') {
            expect(array_intersect(['GET', 'PUT'], $route->methods()))->toBeEmpty();
        }
    }

    $this->actingAs($manager, 'sanctum')->getJson('/api/v1/settings')->assertNotFound()->assertDontSee('My Store');
    $this->actingAs($manager, 'sanctum')->putJson('/api/v1/settings', [
        'settings' => [['key' => 'business_name', 'value' => 'API mutation']],
    ])->assertNotFound();
    expect(Setting::query()->orderBy('key')->pluck('value', 'key')->all())->toBe($before);

    $this->actingAs($manager)->get(route('settings'))->assertOk()
        ->assertInertia(fn ($page) => $page->component('Settings/Index')->has('settings.general')->has('settings.tax')->has('settings.finance')->has('groups', 3));
    $this->actingAs($manager)->put(route('settings.general.update'), consistencyGeneral())->assertRedirect(route('settings'));
    expect(Setting::query()->where('key', 'business_name')->value('value'))->toBe('Changed business');
    $this->actingAs($manager, 'sanctum')->getJson(route('api.v1.permissions'))->assertSuccessful();
});

it('denies web management without permission, including after revocation and with a store', function (bool $revoked): void {
    $user = User::factory()->create();
    $user->stores()->attach(Store::factory()->create());
    if ($revoked) {
        $user->givePermissionTo(PermissionsEnum::SETTINGS_MANAGE->value);
        $this->actingAs($user)->get(route('settings'))->assertOk();
        $user->revokePermissionTo(PermissionsEnum::SETTINGS_MANAGE->value);
    }
    $before = Setting::query()->orderBy('key')->pluck('value', 'key')->all();
    $this->actingAs($user)->getJson(route('settings'))->assertForbidden();
    foreach ([
        'settings.general.update' => consistencyGeneral(),
        'settings.tax.update' => ['tax_rate' => 12],
        'settings.finance.update' => ['currency' => 'EUR', 'currency_symbol' => '€', 'decimal_precision' => 2],
    ] as $route => $payload) {
        $this->actingAs($user)->putJson(route($route), $payload)->assertForbidden();
    }
    expect(Setting::query()->orderBy('key')->pluck('value', 'key')->all())->toBe($before);
})->with([false, true]);

it('allows an eligible manager without any store to save business-wide settings', function (): void {
    $manager = consistencyManager();
    expect($manager->stores()->count())->toBe(0);
    $this->actingAs($manager)->put(route('settings.general.update'), consistencyGeneral())->assertRedirect(route('settings'))->assertSessionHasNoErrors();
    $this->actingAs(consistencyManager())->get(route('settings'))->assertOk()
        ->assertInertia(fn ($page) => $page->where('settings.general.business_name', 'Changed business'));
});

it('rejects the entire invalid web batch without changing any setting', function (string $route, array $payload): void {
    $before = Setting::query()->orderBy('key')->pluck('value', 'key')->all();
    $this->actingAs(consistencyManager())->from(route('settings'))->put(route($route), $payload)
        ->assertRedirect(route('settings'))->assertSessionHasErrors();
    expect(Setting::query()->orderBy('key')->pluck('value', 'key')->all())->toBe($before);
})->with([
    'unknown key' => ['settings.general.update', [...consistencyGeneral(), 'unknown_setting' => 'bad']],
    'wrong group' => ['settings.general.update', [...consistencyGeneral(), 'currency' => 'EUR']],
    'invalid value' => ['settings.general.update', [...consistencyGeneral(), 'business_phone' => str_repeat('1', 31)]],
    'malformed value' => ['settings.general.update', [...consistencyGeneral(), 'business_address' => ['not a string']]],
    'currency protection' => ['settings.finance.update', ['currency' => 'XYZ', 'currency_symbol' => 'X', 'decimal_precision' => 3]],
    'invalid tax' => ['settings.tax.update', ['tax_rate' => 101]],
]);

it('ignores framework metadata outside the settings entries', function (): void {
    $this->actingAs(consistencyManager())->put(route('settings.general.update'), [...consistencyGeneral(), '_token' => 'fixture-token'])
        ->assertRedirect(route('settings'))->assertSessionHasNoErrors();
    expect(Setting::query()->where('key', 'business_name')->value('value'))->toBe('Changed business')
        ->and(Setting::query()->where('key', '_token')->exists())->toBeFalse();
});

it('rejects a save if a supported target is missing or belongs to another group', function (bool $missing): void {
    $query = Setting::query()->where('key', 'business_name');
    $missing ? $query->delete() : $query->update(['group' => 'finance']);
    $before = Setting::query()->orderBy('key')->pluck('value', 'key')->all();
    $this->actingAs(consistencyManager())->from(route('settings'))->put(route('settings.general.update'), consistencyGeneral())
        ->assertRedirect(route('settings'))->assertSessionHasErrors();
    expect(Setting::query()->orderBy('key')->pluck('value', 'key')->all())->toBe($before);
})->with([true, false]);

it('reports a malformed JSON body and leaves all settings unchanged', function (): void {
    $before = Setting::query()->orderBy('key')->pluck('value', 'key')->all();
    $response = $this->actingAs(consistencyManager())->from(route('settings'))->call(
        'PUT',
        route('settings.general.update'),
        [],
        [],
        [],
        ['CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'text/html'],
        '{"business_name":',
    );

    $response->assertRedirect(route('settings'))->assertSessionHasErrors();
    /** @var list<string> $messages */
    $messages = session('errors')->getBag('default')->all();
    expect(collect($messages)->contains(fn (string $message): bool => preg_match('/json|malformed|invalid.*body/i', $message) === 1))->toBeTrue()
        ->and(Setting::query()->orderBy('key')->pluck('value', 'key')->all())->toBe($before);
});
