<?php

declare(strict_types=1);

use App\Enums\PermissionsEnum as Grant;
use App\Models\Customer;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Inertia\Testing\AssertableInertia as Assert;

it('archives an unused customer and exposes it only in the searchable administrative archive', function (): void {
    $actor = User::factory()->create()->givePermissionTo(Grant::CUSTOMERS_DELETE, Grant::CUSTOMERS_VIEW);
    $archived = Customer::factory()->create(['first_name' => 'Archive example', 'tax_id' => '001234', 'status' => 'active']);
    $active = Customer::factory()->create(['first_name' => 'Archive example', 'tax_id' => '1234', 'status' => 'active']);
    Customer::factory()->create(['first_name' => 'Other example', 'tax_id' => '12-34', 'status' => 'inactive']);

    $this->actingAs($actor)->delete(route('customers.destroy', $archived))
        ->assertRedirect(route('customers'))->assertSessionHasNoErrors();
    $this->assertDatabaseHas('customers', ['id' => $archived->id, 'tax_id' => '001234']);

    $this->get(route('customers'))->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('filters.status', 'active')->has('customers.data', 1)->where('customers.data.0.id', $active->id));
    $this->get(route('customers', ['status' => 'all', 'filter' => 'Archive example']))
        ->assertOk()->assertInertia(fn (Assert $page) => $page
            ->has('customers.data', 1)->where('customers.data.0.id', $active->id));
    $this->get(route('customers', ['status' => 'archived', 'filter' => 'Archive example']))
        ->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('filters.status', 'archived')->where('filters.filter', 'Archive example')
            ->has('customers.data', 1)->where('customers.data.0.id', $archived->id));
    $this->get(route('customers', ['status' => 'archived', 'filter' => 'Other example']))
        ->assertOk()->assertInertia(fn (Assert $page) => $page->has('customers.data', 0));
});

it('uses separate archive and edit grants and restores the original customer status', function (string $status): void {
    $editor = User::factory()->create()->givePermissionTo(Grant::CUSTOMERS_EDIT);
    $archiver = User::factory()->create()->givePermissionTo(Grant::CUSTOMERS_DELETE);
    $customer = Customer::factory()->create(['first_name' => 'Original', 'status' => $status]);
    $update = route('customers.update', $customer);
    $edit = route('customers.edit', $customer);
    $destroy = route('customers.destroy', $customer);
    $correction = [
        'first_name' => 'Corrected', 'tax_id' => '12-34', 'tax_id_name' => 'Corrected business name', 'status' => $status,
    ];
    $original = $customer->refresh()->getRawOriginal();

    $this->actingAs($editor)->deleteJson($destroy)->assertForbidden();
    expect($customer->refresh()->getRawOriginal())->toBe($original);
    $this->actingAs($archiver)->delete($destroy)->assertRedirect(route('customers'))->assertSessionHasNoErrors();

    expect(Route::has('customers.restore'))->toBeTrue();
    $restore = route('customers.restore', $customer);
    $archived = DB::table('customers')->where('id', $customer->id)->sole();
    $this->putJson($restore)->assertForbidden();
    $this->actingAs($editor)->getJson($edit)->assertNotFound();
    $this->putJson($update, $correction)->assertNotFound();
    expect(DB::table('customers')->where('id', $customer->id)->sole())->toEqual($archived);

    $this->put($restore)->assertRedirect()->assertSessionHasNoErrors();
    $this->get($edit)->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('customer.id', $customer->id)->where('customer.first_name', 'Original')->where('customer.status', $status));
    $correction['status'] = $status === 'active' ? 'inactive' : 'active';
    $this->put($update, $correction + ['email' => $customer->email, 'phone' => $customer->phone, 'last_name' => $customer->last_name])
        ->assertRedirect(route('customers'))->assertSessionHasNoErrors();
    $this->assertDatabaseHas('customers', ['id' => $customer->id] + $correction);
})->with(['previously active' => ['active'], 'previously inactive' => ['inactive']]);

it('reserves identification against both creation and correction while inactive or archived', function (bool $archive): void {
    $actor = User::factory()->create()->givePermissionTo(Grant::CUSTOMERS_CREATE, Grant::CUSTOMERS_EDIT, Grant::CUSTOMERS_DELETE);
    $reserved = Customer::factory()->create(['tax_id' => '001234', 'status' => 'inactive']);
    $other = Customer::factory()->create(['tax_id' => '1234', 'status' => 'active']);
    $this->actingAs($actor);
    if ($archive) {
        $this->delete(route('customers.destroy', $reserved))->assertRedirect(route('customers'))->assertSessionHasNoErrors();
    }

    $before = DB::table('customers')->orderBy('id')->get()->all();
    $duplicate = ['tax_id' => $reserved->tax_id, 'tax_id_name' => 'Do not overwrite', 'status' => 'active'];
    $this->postJson(route('customers.store'), $duplicate)->assertUnprocessable()->assertJsonValidationErrors('tax_id');
    expect(DB::table('customers')->orderBy('id')->get()->all())->toEqual($before);
    $this->putJson(route('customers.update', $other), $duplicate)->assertUnprocessable()->assertJsonValidationErrors('tax_id');
    expect(DB::table('customers')->orderBy('id')->get()->all())->toEqual($before);
})->with(['inactive' => [false], 'archived' => [true]]);

it('hides an archived buyer from both existing API lookups and preserves inactive exact lookup', function (): void {
    $actor = User::factory()->create()->givePermissionTo(Grant::CUSTOMERS_VIEW, Grant::CUSTOMERS_DELETE);
    $customer = Customer::factory()->create(['tax_id' => '001234', 'status' => 'active']);
    $inactive = Customer::factory()->create(['tax_id' => '987654', 'status' => 'inactive']);
    $search = route('api.v1.customers.search', ['q' => $customer->tax_id]);
    $exact = route('api.v1.customers.find-by-tax-id', ['tax_id' => $customer->tax_id]);
    $readInactive = route('api.v1.customers.find-by-tax-id', ['tax_id' => $inactive->tax_id]);

    $this->actingAs($actor)->getJson($search)->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $customer->id);
    $this->getJson($exact)->assertOk()->assertJsonPath('id', $customer->id);
    $this->getJson($readInactive)->assertOk()->assertJsonPath('id', $inactive->id);
    $this->delete(route('customers.destroy', $customer))->assertRedirect(route('customers'))->assertSessionHasNoErrors();
    $this->getJson($search)->assertOk()->assertJsonPath('data', [])->assertJsonPath('total', 0);
    $this->getJson($exact)->assertNotFound()->assertContent('{}');
    $this->getJson($readInactive)->assertOk()->assertJsonPath('id', $inactive->id);
    $this->assertDatabaseHas('customers', ['id' => $customer->id, 'tax_id' => $customer->tax_id]);
});
