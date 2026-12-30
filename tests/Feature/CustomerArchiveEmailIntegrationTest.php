<?php

declare(strict_types=1);

use App\Enums\PermissionsEnum;
use App\Models\Customer;
use App\Models\User;

it('allows reuse of an archived customer email but not their tax ID', function (): void {
    $actor = User::factory()->create()->givePermissionTo([
        PermissionsEnum::CUSTOMERS_CREATE,
        PermissionsEnum::CUSTOMERS_DELETE,
    ]);
    $archived = Customer::factory()->create([
        'email' => 'archive-integration@example.test',
        'tax_id' => '001234',
        'tax_id_name' => 'Archived identity',
        'status' => 'inactive',
    ]);
    $this->actingAs($actor)->delete(route('customers.destroy', $archived))
        ->assertRedirect(route('customers'))->assertSessionHasNoErrors();
    $this->assertDatabaseHas('customers', [
        'id' => $archived->id,
        'email' => 'archive-integration@example.test',
        'tax_id' => '001234',
        'status' => 'inactive',
    ]);
    $this->assertSoftDeleted('customers', ['id' => $archived->id]);

    $store = route('api.v1.customers.store');
    $this->postJson($store, [
        'email' => 'archive-integration@example.test',
        'tax_id' => '1234',
        'tax_id_name' => 'Separate identity',
        'status' => 'active',
    ])->assertCreated()
        ->assertJsonPath('email', 'archive-integration@example.test')
        ->assertJsonPath('tax_id', '1234');

    $this->postJson($store, [
        'email' => 'separate-integration@example.test',
        'tax_id' => '001234',
        'tax_id_name' => 'Conflicting identity',
        'status' => 'active',
    ])->assertUnprocessable()->assertJsonValidationErrors('tax_id');
    $this->assertDatabaseCount('customers', 2);
    $this->assertDatabaseHas('customers', [
        'id' => $archived->id,
        'email' => 'archive-integration@example.test',
        'tax_id' => '001234',
        'tax_id_name' => 'Archived identity',
    ]);
    $this->assertSoftDeleted('customers', ['id' => $archived->id]);
});
