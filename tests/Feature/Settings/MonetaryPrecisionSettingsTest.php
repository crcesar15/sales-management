<?php

declare(strict_types=1);

use App\Enums\PermissionsEnum;
use App\Models\Setting;
use App\Models\User;
use App\Services\MonetaryPrecisionService;
use Database\Seeders\SettingsSeeder;
use Inertia\Testing\AssertableInertia;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;
use function Pest\Laravel\put;
use function Pest\Laravel\putJson;
use function Pest\Laravel\seed;

beforeEach(function () {
    seed(SettingsSeeder::class);
    $admin = User::factory()->create();
    $admin->givePermissionTo(PermissionsEnum::SETTINGS_MANAGE->value);
    actingAs($admin);
});

it('saves and reloads the configured precision for new calculations', function (int|string $precision, string $commercial, string $collection) {
    get(route('settings'))->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
        ->where('settings.finance.decimal_precision', '2'));

    put(route('settings.finance.update'), [
        'currency' => 'USD',
        'currency_symbol' => '$',
        'decimal_precision' => $precision,
    ])->assertRedirect(route('settings'))->assertSessionHasNoErrors();

    get(route('settings'))->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
        ->where('settings.finance.decimal_precision', (string) $precision));

    $savedPrecision = Setting::get('decimal_precision');
    expect($savedPrecision)->toBe((string) $precision);

    $policy = new MonetaryPrecisionService;
    expect((string) $policy->roundCommercial('10.1234564', (int) $savedPrecision))->toBe($commercial)
        ->and((string) $policy->roundForCollection('10.1234564', (int) $savedPrecision))->toBe($collection);
})->with([
    'zero' => [0, '10', '11'],
    'six as an integer string' => ['6', '10.123456', '10.123457'],
]);

it('rejects invalid precision without changing the saved finance settings', function (int|float|bool $precision) {
    put(route('settings.finance.update'), [
        'currency' => 'COP',
        'currency_symbol' => '$',
        'decimal_precision' => 4,
    ])->assertRedirect(route('settings'))->assertSessionHasNoErrors();

    putJson(route('settings.finance.update'), [
        'currency' => 'EUR',
        'currency_symbol' => '€',
        'decimal_precision' => $precision,
    ])->assertUnprocessable()->assertJsonValidationErrors('decimal_precision')->assertJsonCount(1, 'errors');

    get(route('settings'))->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
        ->where('settings.finance', [
            'currency' => 'COP',
            'currency_symbol' => '$',
            'decimal_precision' => '4',
        ]));
})->with([
    'below zero' => -1,
    'above six' => 7,
    'fractional' => 2.5,
    'boolean' => true,
]);
