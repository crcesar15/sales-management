<?php

declare(strict_types=1);

use App\Enums\RolesEnum;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Permission\Models\Role;

use function Pest\Laravel\actingAs;

it('projects protected and occupied rows separately from the shared Roles resource', function () {
    $actor = User::factory()->create()->assignRole(RolesEnum::ADMIN);
    $admin = Role::findByName(RolesEnum::ADMIN->value, 'web');
    $empty = Role::create(['name' => 'Empty role']);
    $active = Role::create(['name' => 'Active member role']);
    $inactive = Role::create(['name' => 'Inactive member role']);
    $archived = Role::create(['name' => 'Archived member role']);
    User::factory()->create()->assignRole($active);
    User::factory()->create(['status' => 'inactive'])->assignRole($inactive);
    User::factory()->create()->assignRole($archived)->delete();

    actingAs($actor)
        ->get(route('roles', ['order_direction' => 'desc', 'per_page' => 50]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Roles/Index')
            ->where('filters.order_by', 'name')
            ->where('filters.order_direction', 'desc')
            ->where('filters.per_page', 50)
            ->where('roles.meta.current_page', 1)
            ->where('roles.meta.per_page', 50)
            ->has('roles.data.0', fn (Assert $row) => $row->hasAll(['id', 'name', 'created_at', 'updated_at']))
            ->where("roleStates.{$admin->id}", ['protected' => true, 'occupied' => true])
            ->where("roleStates.{$empty->id}", ['protected' => false, 'occupied' => false])
            ->where("roleStates.{$active->id}", ['protected' => false, 'occupied' => true])
            ->where("roleStates.{$inactive->id}", ['protected' => false, 'occupied' => true])
            ->where("roleStates.{$archived->id}", ['protected' => false, 'occupied' => true]));

    actingAs($actor)
        ->get(route('roles', ['filter' => 'Empty role']))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->has('roleStates', 1)
            ->where('roles.data.0.id', $empty->id)
            ->where('roles.meta.total', 1));

    actingAs($actor)
        ->getJson(route('api.v1.roles', ['filter' => 'Empty role']))
        ->assertOk()
        ->assertExactJson([
            'data' => [$empty->fresh()->toArray()],
            'meta' => ['current_page' => 1, 'last_page' => 1, 'per_page' => 10, 'total' => 1],
        ]);

    actingAs($actor)
        ->get(route('roles.edit', $admin))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Roles/Edit/Index')
            ->where('protectedRole', true)
            ->where('assignedUsers.0.status', 'active'));

    actingAs($actor)
        ->get(route('roles.edit', $empty))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('protectedRole', false));
});

it('preserves zero as a literal Roles search term', function () {
    $actor = User::factory()->create()->assignRole(RolesEnum::ADMIN);
    $match = Role::create(['name' => 'Warehouse 0']);
    Role::create(['name' => 'Warehouse 5']);

    actingAs($actor)
        ->get(route('roles', ['filter' => '0']))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Roles/Index')
            ->where('filters.filter', '0')
            ->where('roles.meta.total', 1)
            ->has('roles.data', 1)
            ->where('roles.data.0.id', $match->id));
});
