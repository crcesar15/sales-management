<?php

declare(strict_types=1);

use App\Enums\RolesEnum;
use App\Models\User;
use Spatie\Activitylog\Models\Activity;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\getJson;
use function Pest\Laravel\withoutExceptionHandling;

it('accepts mixed-case sort directions on unvalidated API list requests', function (string $routeName): void {
    $admin = User::factory()->create();
    $admin->assignRole(RolesEnum::ADMIN);

    actingAs($admin, 'sanctum')
        ->getJson(route($routeName, ['order_direction' => 'DeSc']))
        ->assertSuccessful();
})->with(['api.v1.permissions', 'api.v1.purchase-orders', 'api.v1.settings']);

it('keeps Laravel invalid direction failures on unvalidated API list requests', function (string $routeName): void {
    $admin = User::factory()->create();
    $admin->assignRole(RolesEnum::ADMIN);
    actingAs($admin, 'sanctum');
    withoutExceptionHandling();

    expect(fn () => getJson(route($routeName, ['order_direction' => 'invalid'])))
        ->toThrow(InvalidArgumentException::class, 'Order direction must be a SortDirection, "asc" or "desc".');
})->with(['api.v1.permissions', 'api.v1.purchase-orders', 'api.v1.settings']);

it('keeps form request validation for invalid API sort directions', function (): void {
    $admin = User::factory()->create();
    $admin->assignRole(RolesEnum::ADMIN);

    actingAs($admin, 'sanctum')
        ->getJson(route('api.v1.brands', ['order_direction' => 'invalid']))
        ->assertUnprocessable()
        ->assertJsonValidationErrors('order_direction');
});

it('keeps activity log API ordering and direction validation', function (string $direction): void {
    $admin = User::factory()->create();
    $admin->assignRole(RolesEnum::ADMIN);

    $older = Activity::create(['log_name' => 'phpstan-order-test', 'description' => 'Synthetic older entry', 'created_at' => now()->subDay()]);
    $newer = Activity::create(['log_name' => 'phpstan-order-test', 'description' => 'Synthetic newer entry', 'created_at' => now()]);
    $expected = $direction === 'asc' ? [$older->id, $newer->id] : [$newer->id, $older->id];

    actingAs($admin, 'sanctum')
        ->getJson(route('api.v1.activity-logs', ['filter' => 'phpstan-order-test', 'order_direction' => $direction]))
        ->assertSuccessful()
        ->assertJsonPath('data.0.id', $expected[0])
        ->assertJsonPath('data.1.id', $expected[1]);

    getJson(route('api.v1.activity-logs', ['order_direction' => 'invalid']))
        ->assertUnprocessable()
        ->assertJsonValidationErrors('order_direction');
})->with(['asc', 'desc']);
