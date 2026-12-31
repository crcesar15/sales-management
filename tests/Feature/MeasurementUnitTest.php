<?php

declare(strict_types=1);

use App\Enums\PermissionsEnum;
use App\Enums\RolesEnum;
use App\Models\Brand;
use App\Models\MeasurementUnit;
use App\Models\Product;
use App\Models\User;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\assertSoftDeleted;
use function Pest\Laravel\get;

// ─── Authorization ────────────────────────────────────────────────────────────

it('guest is redirected to login', function () {
    get(route('measurement-units'))
        ->assertRedirect(route('login'));
});

it('user without permission receives 403', function () {
    $user = User::factory()->create();
    $user->assignRole(RolesEnum::SALESMAN);

    actingAs($user)
        ->getJson(route('measurement-units'))
        ->assertForbidden();
});

it('admin with permission can access the page', function () {
    $admin = User::factory()->create();
    $admin->assignRole(RolesEnum::ADMIN);

    actingAs($admin)
        ->get(route('measurement-units'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('MeasurementUnits/Index')
            ->has('measurementUnits')
            ->has('filters')
        );
});

// ─── List ─────────────────────────────────────────────────────────────────────

it('returns paginated measurement units ordered by name', function () {
    $admin = User::factory()->create();
    $admin->assignRole(RolesEnum::ADMIN);

    MeasurementUnit::factory()->create(['name' => 'Zinc']);
    MeasurementUnit::factory()->create(['name' => 'Alpha']);
    MeasurementUnit::factory()->create(['name' => 'Middle']);

    actingAs($admin)
        ->get(route('measurement-units'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('MeasurementUnits/Index')
            ->where('measurementUnits.data.0.name', 'Alpha')
            ->where('measurementUnits.data.1.name', 'Middle')
            ->where('measurementUnits.data.2.name', 'Zinc')
            ->has('measurementUnits.meta')
        );
});

it('search by name filters correctly', function () {
    $admin = User::factory()->create();
    $admin->assignRole(RolesEnum::ADMIN);

    MeasurementUnit::factory()->create(['name' => 'Kilograms']);
    MeasurementUnit::factory()->create(['name' => 'Liters']);

    actingAs($admin)
        ->get(route('measurement-units', ['filter' => 'Kilo']))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('MeasurementUnits/Index')
            ->where('measurementUnits.data.0.name', 'Kilograms')
            ->where('measurementUnits.meta.total', 1)
        );
});

it('search by abbreviation filters correctly', function () {
    $admin = User::factory()->create();
    $admin->assignRole(RolesEnum::ADMIN);

    MeasurementUnit::factory()->create(['name' => 'Kilograms', 'abbreviation' => 'KG']);
    MeasurementUnit::factory()->create(['name' => 'Liters', 'abbreviation' => 'LT']);

    actingAs($admin)
        ->get(route('measurement-units', ['filter' => 'KG']))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('MeasurementUnits/Index')
            ->where('measurementUnits.meta.total', 1)
            ->where('measurementUnits.data.0.abbreviation', 'KG')
        );
});

it('defaults to all measurement units with active and archived status data', function () {
    $admin = User::factory()->create();
    $admin->assignRole(RolesEnum::ADMIN);

    $unit = MeasurementUnit::factory()->create(['name' => 'Deleted']);
    $unit->delete();
    MeasurementUnit::factory()->create(['name' => 'Active']);
    $deletedAt = $unit->deleted_at;
    \PHPUnit\Framework\assertNotNull($deletedAt);

    actingAs($admin)
        ->get(route('measurement-units'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('MeasurementUnits/Index')
            ->where('filters.status', 'all')
            ->where('measurementUnits.meta.total', 2)
            ->where('measurementUnits.data.0.name', 'Active')
            ->where('measurementUnits.data.0.deleted_at', null)
            ->where('measurementUnits.data.1.name', 'Deleted')
            ->where('measurementUnits.data.1.deleted_at', $deletedAt->toISOString())
        );
});

it('status=archived returns only soft-deleted records', function () {
    $admin = User::factory()->create();
    $admin->assignRole(RolesEnum::ADMIN);

    $unit = MeasurementUnit::factory()->create(['name' => 'Deleted']);
    $unit->delete();
    MeasurementUnit::factory()->create(['name' => 'Active']);

    actingAs($admin)
        ->get(route('measurement-units', ['status' => 'archived']))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('MeasurementUnits/Index')
            ->where('measurementUnits.meta.total', 1)
            ->where('measurementUnits.data.0.name', 'Deleted')
        );
});

it('combines archived status with matches in either the name or the abbreviation', function () {
    $viewer = User::factory()->create();
    $viewer->givePermissionTo(PermissionsEnum::MEASUREMENT_UNITS_VIEW->value);

    MeasurementUnit::factory()->create(['name' => 'Match active name', 'abbreviation' => 'AN']);
    MeasurementUnit::factory()->create(['name' => 'Active code', 'abbreviation' => 'MATCH-A']);
    $byName = MeasurementUnit::factory()->trashed()->create(['name' => 'Match archived name', 'abbreviation' => 'BN']);
    $byAbbreviation = MeasurementUnit::factory()->trashed()->create(['name' => 'Archived code', 'abbreviation' => 'MATCH-B']);
    MeasurementUnit::factory()->trashed()->create(['name' => 'Unrelated archived', 'abbreviation' => 'UA']);

    actingAs($viewer)
        ->get(route('measurement-units', ['status' => 'archived', 'filter' => 'MATCH']))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('MeasurementUnits/Index')
            ->where('filters.status', 'archived')
            ->where('filters.filter', 'MATCH')
            ->where('measurementUnits.meta.total', 2)
            ->where('measurementUnits.data.0.id', $byAbbreviation->id)
            ->where('measurementUnits.data.1.id', $byName->id)
        );
});

dataset('measurement unit mutation access', [
    'admin role' => [true],
    'individual permission only' => [false],
]);

// ─── Create ───────────────────────────────────────────────────────────────────

it('creates a measurement unit', function (bool $asAdmin) {
    $user = User::factory()->create();
    if ($asAdmin) {
        $user->assignRole(RolesEnum::ADMIN);
    } else {
        $user->givePermissionTo(PermissionsEnum::MEASUREMENT_UNITS_CREATE->value);
    }

    actingAs($user)
        ->post(route('measurement-units.store'), [
            'name' => 'Kilograms',
            'abbreviation' => 'KG',
        ])
        ->assertRedirect(route('measurement-units'));

    expect(MeasurementUnit::where('name', 'Kilograms')->exists())->toBeTrue();
    expect(MeasurementUnit::where('abbreviation', 'KG')->exists())->toBeTrue();
})->with('measurement unit mutation access');

it('missing name returns validation error', function () {
    $admin = User::factory()->create();
    $admin->assignRole(RolesEnum::ADMIN);

    actingAs($admin)
        ->post(route('measurement-units.store'), [
            'name' => '',
            'abbreviation' => 'KG',
        ])
        ->assertSessionHasErrors(['name']);
});

it('missing abbreviation returns validation error', function () {
    $admin = User::factory()->create();
    $admin->assignRole(RolesEnum::ADMIN);

    actingAs($admin)
        ->post(route('measurement-units.store'), [
            'name' => 'Kilograms',
            'abbreviation' => '',
        ])
        ->assertSessionHasErrors(['abbreviation']);
});

it('name exceeding 100 chars returns validation error', function () {
    $admin = User::factory()->create();
    $admin->assignRole(RolesEnum::ADMIN);

    actingAs($admin)
        ->post(route('measurement-units.store'), [
            'name' => str_repeat('a', 101),
            'abbreviation' => 'KG',
        ])
        ->assertSessionHasErrors(['name']);
});

it('abbreviation exceeding 10 chars returns validation error', function () {
    $admin = User::factory()->create();
    $admin->assignRole(RolesEnum::ADMIN);

    actingAs($admin)
        ->post(route('measurement-units.store'), [
            'name' => 'Kilograms',
            'abbreviation' => str_repeat('a', 11),
        ])
        ->assertSessionHasErrors(['abbreviation']);
});

it('duplicate name returns validation error', function () {
    $admin = User::factory()->create();
    $admin->assignRole(RolesEnum::ADMIN);

    MeasurementUnit::factory()->create(['name' => 'Kilograms']);

    actingAs($admin)
        ->post(route('measurement-units.store'), [
            'name' => 'Kilograms',
            'abbreviation' => 'XX',
        ])
        ->assertSessionHasErrors(['name']);
});

it('duplicate abbreviation returns validation error', function () {
    $admin = User::factory()->create();
    $admin->assignRole(RolesEnum::ADMIN);

    MeasurementUnit::factory()->create(['abbreviation' => 'KG']);

    actingAs($admin)
        ->post(route('measurement-units.store'), [
            'name' => 'NewUnit',
            'abbreviation' => 'KG',
        ])
        ->assertSessionHasErrors(['abbreviation']);
});

// ─── Update ───────────────────────────────────────────────────────────────────

it('updates a measurement unit', function (bool $asAdmin) {
    $user = User::factory()->create();
    if ($asAdmin) {
        $user->assignRole(RolesEnum::ADMIN);
    } else {
        $user->givePermissionTo(PermissionsEnum::MEASUREMENT_UNITS_EDIT->value);
    }

    $unit = MeasurementUnit::factory()->create(['name' => 'Old', 'abbreviation' => 'OL']);

    actingAs($user)
        ->put(route('measurement-units.update', $unit), [
            'name' => 'New',
            'abbreviation' => 'NW',
        ])
        ->assertRedirect(route('measurement-units'));

    $unit->refresh();
    expect($unit->name)->toBe('New');
    expect($unit->abbreviation)->toBe('NW');
})->with('measurement unit mutation access');

it('updating with the same name and abbreviation passes unique rule', function () {
    $admin = User::factory()->create();
    $admin->assignRole(RolesEnum::ADMIN);

    $unit = MeasurementUnit::factory()->create(['name' => 'Kilograms', 'abbreviation' => 'KG']);

    actingAs($admin)
        ->put(route('measurement-units.update', $unit), [
            'name' => 'Kilograms',
            'abbreviation' => 'KG',
        ])
        ->assertRedirect(route('measurement-units'));

    $unit->refresh();
    expect($unit->name)->toBe('Kilograms');
});

it('renaming to an existing name returns validation error', function () {
    $admin = User::factory()->create();
    $admin->assignRole(RolesEnum::ADMIN);

    MeasurementUnit::factory()->create(['name' => 'Taken']);
    $unit = MeasurementUnit::factory()->create(['name' => 'Other']);

    actingAs($admin)
        ->put(route('measurement-units.update', $unit), [
            'name' => 'Taken',
            'abbreviation' => 'OT',
        ])
        ->assertSessionHasErrors(['name']);
});

// ─── Soft Delete ──────────────────────────────────────────────────────────────

it('deletes a measurement unit', function (bool $asAdmin) {
    $user = User::factory()->create();
    if ($asAdmin) {
        $user->assignRole(RolesEnum::ADMIN);
    } else {
        $user->givePermissionTo(PermissionsEnum::MEASUREMENT_UNITS_DELETE->value);
    }

    $unit = MeasurementUnit::factory()->create();

    actingAs($user)
        ->delete(route('measurement-units.destroy', $unit))
        ->assertRedirect(route('measurement-units'));

    assertSoftDeleted($unit);
})->with('measurement unit mutation access');

it('measurement unit with active products cannot be deleted', function () {
    $admin = User::factory()->create();
    $admin->assignRole(RolesEnum::ADMIN);

    $unit = MeasurementUnit::factory()->create();
    $brand = Brand::factory()->create();
    $product = Product::factory()->create(['measurement_unit_id' => $unit->id, 'brand_id' => $brand->id]);
    $list = route('measurement-units', ['status' => 'active']);

    actingAs($admin)
        ->from($list)
        ->delete(route('measurement-units.destroy', $unit))
        ->assertRedirect($list)
        ->assertSessionHas('error', 'Cannot delete measurement unit: it is assigned to one or more active products.')
        ->assertSessionMissing('success');

    get($list)->assertOk()->assertInertia(fn ($page) => $page
        ->where('measurementUnits.meta.total', 1)
        ->where('measurementUnits.data.0.id', $unit->id)
        ->where('measurementUnits.data.0.deleted_at', null)
    );
    expect($product->refresh()->measurement_unit_id)->toBe($unit->id);
});

// ─── Restore ──────────────────────────────────────────────────────────────────

it('restores a soft-deleted measurement unit', function (bool $asAdmin) {
    $user = User::factory()->create();
    if ($asAdmin) {
        $user->assignRole(RolesEnum::ADMIN);
    } else {
        $user->givePermissionTo(PermissionsEnum::MEASUREMENT_UNITS_RESTORE->value);
    }

    $unit = MeasurementUnit::factory()->create();
    $unit->delete();

    assertSoftDeleted($unit);

    actingAs($user)
        ->put(route('measurement-units.restore', $unit->id))
        ->assertRedirect(route('measurement-units'));

    $unit->refresh();
    expect($unit->deleted_at)->toBeNull();
})->with('measurement unit mutation access');

// ─── Permission Denials ──────────────────────────────────────────────────────

it('non-admin cannot create measurement units', function () {
    $user = User::factory()->create();
    $user->assignRole(RolesEnum::SALESMAN);

    actingAs($user)
        ->post(route('measurement-units.store'), ['name' => 'Test', 'abbreviation' => 'TS'])
        ->assertForbidden();
});

it('non-admin cannot update measurement units', function () {
    $user = User::factory()->create();
    $user->assignRole(RolesEnum::SALESMAN);

    $unit = MeasurementUnit::factory()->create();

    actingAs($user)
        ->put(route('measurement-units.update', $unit), ['name' => 'Test', 'abbreviation' => 'TS'])
        ->assertForbidden();
});

it('non-admin cannot delete measurement units', function () {
    $user = User::factory()->create();
    $user->assignRole(RolesEnum::SALESMAN);

    $unit = MeasurementUnit::factory()->create();

    actingAs($user)
        ->delete(route('measurement-units.destroy', $unit))
        ->assertForbidden();
});

it('non-admin cannot restore measurement units', function () {
    $user = User::factory()->create();
    $user->assignRole(RolesEnum::SALESMAN);

    $unit = MeasurementUnit::factory()->create();
    $unit->delete();

    actingAs($user)
        ->put(route('measurement-units.restore', $unit->id))
        ->assertForbidden();
});

it('requires the independent unit create permission for both catalog and inline product creation', function () {
    $productEditor = User::factory()->create();
    $productEditor->givePermissionTo(PermissionsEnum::PRODUCTS_CREATE->value, PermissionsEnum::PRODUCTS_EDIT->value, PermissionsEnum::MEASUREMENT_UNITS_VIEW->value);
    $payload = ['name' => 'Inline litre', 'abbreviation' => 'IL'];

    actingAs($productEditor)
        ->post(route('measurement-units.store'), $payload)
        ->assertForbidden();
    $this->postJson(route('api.v1.measurement-units.store'), $payload)->assertForbidden();
    get(route('measurement-units'))->assertOk()->assertInertia(fn ($page) => $page
        ->where('measurementUnits.meta.total', 0)
    );

    $productEditor->givePermissionTo(PermissionsEnum::MEASUREMENT_UNITS_CREATE->value);
    $this->postJson(route('api.v1.measurement-units.store'), $payload)
        ->assertCreated()
        ->assertJsonFragment($payload);
});

// ─── Migration Bug Guard ─────────────────────────────────────────────────────

it('migration uses measurement_units not measure_units in down method', function () {
    $files = glob(database_path('migrations/*_create_measurement_units_table.php'));
    expect($files)->not->toBeFalse('Measurement units migration glob failed')
        ->and($files)->not->toBeEmpty('Measurement units migration file not found');

    $file = is_array($files) ? $files[0] : '';
    $content = file_get_contents($file);

    expect($content)->not->toContain("'measure_units'")
        ->and($content)->toContain("'measurement_units'");
});
