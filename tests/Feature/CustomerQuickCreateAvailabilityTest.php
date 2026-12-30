<?php

declare(strict_types=1);

use App\Enums\PermissionsEnum as Grant;
use App\Models\Customer;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;

function quickCreateAvailabilityUrl(): string
{
    expect(Route::has('customers.quick-create-availability'))->toBeTrue();

    return route('customers.quick-create-availability');
}

/** @return array<string, array<int, object>> */
function quickCreateAvailabilityBusinessState(): array
{
    $state = [];
    foreach (['customers', 'sales_orders', 'sales_order_items', 'sales_order_payments', 'customer_receivable_entries'] as $table) {
        $state[$table] = DB::table($table)->orderBy('id')->get()->all();
    }

    return $state;
}

beforeEach(function (): void {
    Customer::factory()->create([
        'tax_id' => '001234',
        'tax_id_name' => 'Synthetic Archived Buyer',
        'status' => 'inactive',
        'deleted_at' => now()->subDay(),
    ]);
});

it('reports only whether the exact identification is available to quick create', function (string $taxId, bool $available): void {
    Customer::factory()->create(['tax_id' => '12-34', 'status' => 'inactive']);
    Customer::factory()->create(['tax_id' => '50001', 'status' => 'active']);
    $actor = User::factory()->create()->givePermissionTo(Grant::CUSTOMERS_VIEW, Grant::CUSTOMERS_CREATE);
    $before = quickCreateAvailabilityBusinessState();

    $response = $this->actingAs($actor, 'web')->postJson(quickCreateAvailabilityUrl(), ['tax_id' => $taxId]);
    $response->assertOk()->assertExactJson(['available' => $available]);
    expect($response->headers->hasCacheControlDirective('private'))->toBeTrue()
        ->and($response->headers->hasCacheControlDirective('no-store'))->toBeTrue()
        ->and($response->headers->hasCacheControlDirective('public'))->toBeFalse()
        ->and(quickCreateAvailabilityBusinessState())->toEqual($before);
})->with([
    'archived ID is still reserved' => ['001234', false],
    'inactive ID is reserved' => ['12-34', false],
    'active ID is reserved' => ['50001', false],
    'missing ID is available' => ['987654', true],
    'leading zeros are meaningful' => ['1234', true],
    'separators are meaningful' => ['0012-34', true],
    '50 characters are accepted' => [str_repeat('7', 50), true],
]);

it('requires a tax ID string of at most 50 characters', function (array $payload): void {
    $actor = User::factory()->create()->givePermissionTo(Grant::CUSTOMERS_VIEW, Grant::CUSTOMERS_CREATE);
    $before = quickCreateAvailabilityBusinessState();

    $this->actingAs($actor, 'web')->postJson(quickCreateAvailabilityUrl(), $payload)
        ->assertUnprocessable()->assertJsonValidationErrors('tax_id')->assertJsonCount(1, 'errors')
        ->assertJsonMissingPath('available');
    expect(quickCreateAvailabilityBusinessState())->toEqual($before);
})->with([
    'missing' => [[]],
    'empty' => [['tax_id' => '']],
    'numeric' => [['tax_id' => 1234]],
    'array' => [['tax_id' => ['001234']]],
    '51 characters' => [['tax_id' => str_repeat('7', 51)]],
]);

it('does not reveal availability to a session with only one customer grant', function (Grant $grant): void {
    $actor = User::factory()->create()->givePermissionTo($grant);
    $this->actingAs($actor, 'web');
    $before = quickCreateAvailabilityBusinessState();
    $url = quickCreateAvailabilityUrl();

    foreach (['001234', '987654'] as $taxId) {
        $this->postJson($url, ['tax_id' => $taxId])->assertForbidden()
            ->assertJsonMissingPath('available')->assertDontSee('Synthetic Archived Buyer');
    }
    expect(quickCreateAvailabilityBusinessState())->toEqual($before);
})->with([
    'view only' => [Grant::CUSTOMERS_VIEW],
    'create only' => [Grant::CUSTOMERS_CREATE],
]);

it('does not reveal availability without an eligible web session', function (string $access): void {
    if ($access !== 'anonymous') {
        $actor = User::factory()->create(['status' => $access === 'inactive' ? 'inactive' : 'active'])
            ->givePermissionTo(Grant::CUSTOMERS_VIEW, Grant::CUSTOMERS_CREATE);
        if ($access === 'inactive') {
            $this->actingAs($actor, 'web');
        } else {
            $this->withToken($actor->createToken('synthetic-quick-create')->plainTextToken);
        }
    }
    $before = quickCreateAvailabilityBusinessState();
    $url = quickCreateAvailabilityUrl();

    foreach (['001234', '987654'] as $taxId) {
        $this->postJson($url, ['tax_id' => $taxId])->assertUnauthorized()
            ->assertJsonPath('message', 'Unauthenticated.')
            ->assertJsonMissingPath('available')->assertDontSee('Synthetic Archived Buyer');
    }
    expect(quickCreateAvailabilityBusinessState())->toEqual($before);
})->with(['anonymous', 'bearer only' => 'bearer', 'inactive account' => 'inactive']);

it('preserves the same empty public exact-lookup response for an archived or missing ID', function (): void {
    $actor = User::factory()->create()->givePermissionTo(Grant::CUSTOMERS_VIEW);
    $this->actingAs($actor, 'web');
    $before = quickCreateAvailabilityBusinessState();

    foreach (['001234', '987654'] as $taxId) {
        $this->getJson(route('api.v1.customers.find-by-tax-id', ['tax_id' => $taxId]))
            ->assertNotFound()->assertContent('{}');
    }
    expect(quickCreateAvailabilityBusinessState())->toEqual($before);
});

it('rejects a direct quick-create attempt with the archived exact ID without writes or payments', function (): void {
    $actor = User::factory()->create()->givePermissionTo(Grant::CUSTOMERS_VIEW, Grant::CUSTOMERS_CREATE);
    $before = quickCreateAvailabilityBusinessState();

    $this->actingAs($actor, 'web')->postJson(route('api.v1.customers.store'), [
        'tax_id' => '001234',
        'tax_id_name' => 'Synthetic Replacement Buyer',
        'status' => 'active',
    ])->assertUnprocessable()->assertJsonValidationErrors('tax_id')->assertJsonCount(1, 'errors')
        ->assertJsonMissingPath('available')->assertDontSee('Synthetic Archived Buyer');
    expect(quickCreateAvailabilityBusinessState())->toEqual($before);
});
