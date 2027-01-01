<?php

declare(strict_types=1);

use App\Enums\PermissionsEnum;
use App\Enums\RolesEnum;
use App\Models\User;
use Spatie\Permission\Models\Role;

use function Pest\Laravel\actingAs;

it('admin user can list roles', function () {
    $user = User::factory()->create();
    $user->assignRole(RolesEnum::ADMIN);

    $role = new Role(['name' => fake()->word()]);
    $role->save();

    actingAs($user)
        ->get(route('roles'))
        ->assertStatus(200);

    actingAs($user)
        ->get(route('api.v1.roles'))
        ->assertStatus(200);

    actingAs($user)
        ->get(route('api.v1.roles.show', $role->id))
        ->assertStatus(200);
});

it('admin user can create roles', function () {
    $user = User::factory()->create();
    $user->assignRole(RolesEnum::ADMIN);

    actingAs($user)
        ->get(route('roles.create'))
        ->assertStatus(200);

    $newRole = [
        'name' => fake()->word,
    ];

    actingAs($user)
        ->post(route('api.v1.roles.store'), $newRole)
        ->assertStatus(201);

    $latestRole = Role::latest('id')->firstOrFail();

    expect($latestRole->name)->toBe($newRole['name']);
});

it('admin user can update roles', function () {
    $user = User::factory()->create();
    $user->assignRole(RolesEnum::ADMIN);

    $role = new Role(['name' => fake()->word()]);
    $role->save();

    actingAs($user)
        ->get(route('roles.edit', $role->id))
        ->assertStatus(200);

    $role->givePermissionTo(PermissionsEnum::BRANDS_VIEW);

    actingAs($user)
        ->putJson(route('api.v1.roles.update', $role), ['name' => 'testing'])
        ->assertOk()->assertExactJson($role->fresh()->toArray());

    expect($role->fresh()->name)->toBe('testing')
        ->and($role->fresh()->hasPermissionTo(PermissionsEnum::BRANDS_VIEW))->toBeTrue();

    actingAs($user)
        ->putJson(route('api.v1.roles.update', $role), ['name' => 'testing', 'permissions' => []])
        ->assertOk()->assertExactJson($role->fresh()->toArray());

    expect($role->fresh()->permissions()->exists())->toBeFalse();
});

it('admin user can delete roles', function () {
    $user = User::factory()->create();
    $user->assignRole(RolesEnum::ADMIN);

    $role = new Role(['name' => fake()->word()]);
    $role->save();

    actingAs($user)
        ->delete(route('api.v1.roles.destroy', $role->id))
        ->assertStatus(204);

    $deletedRole = Role::find($role->id);

    expect($deletedRole)->toBeNull();
});

it('non-admin user cannot list roles', function () {
    $user = User::factory()->create();
    $user->assignRole(RolesEnum::SALESMAN);

    $role = new Role(['name' => fake()->word()]);
    $role->save();

    actingAs($user)
        ->get(route('roles'))
        ->assertStatus(403);

    actingAs($user)
        ->get(route('api.v1.roles'))
        ->assertStatus(403);

    actingAs($user)
        ->get(route('api.v1.roles.show', $role->id))
        ->assertStatus(403);
});

it('non-admin user cannot create roles', function () {
    $user = User::factory()->create();
    $user->assignRole(RolesEnum::SALESMAN);

    actingAs($user)
        ->get(route('roles.create'))
        ->assertStatus(403);
});

it('non-admin user cannot update roles', function () {
    $user = User::factory()->create();
    $user->assignRole(RolesEnum::SALESMAN);

    $role = new Role(['name' => fake()->word()]);
    $role->save();

    actingAs($user)
        ->get(route('roles.edit', $role->id))
        ->assertStatus(403);

    $payload = ['name' => 'testing'];
    actingAs($user)->put(route('roles.update', $role), $payload)->assertForbidden();
    actingAs($user)->putJson(route('api.v1.roles.update', $role), $payload)->assertForbidden();

    expect($role->fresh()->name)->toBe($role->name);
});

it('non-admin user cannot delete roles', function () {
    $user = User::factory()->create();
    $user->assignRole(RolesEnum::SALESMAN);

    $role = new Role(['name' => fake()->word()]);
    $role->save();

    actingAs($user)->delete(route('roles.destroy', $role))->assertForbidden();
    actingAs($user)->deleteJson(route('api.v1.roles.destroy', $role))->assertForbidden();

    $this->assertModelExists($role);
});

it('creating role fails with invalid data', function () {
    $user = User::factory()->create();
    $user->assignRole(RolesEnum::ADMIN);

    actingAs($user)
        ->post(
            route('api.v1.roles.store'),
            [],
            ['Accept' => 'application/json']
        )
        ->assertStatus(422);
});
