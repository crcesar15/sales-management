<?php

declare(strict_types=1);

use App\Enums\PermissionsEnum as Grant;
use App\Enums\SalesOrderStatus;
use App\Models\Customer;
use App\Models\SalesOrder;
use App\Models\Store;
use App\Models\User;
use Illuminate\Http\Response;
use Illuminate\Testing\TestResponse;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\from;
use function Pest\Laravel\get;
use function Pest\Laravel\post;
use function Pest\Laravel\postJson;
use function Pest\Laravel\put;

beforeEach(function (): void {
    $this->withoutVite();
});

$storeRoutes = [
    'Administration create' => ['customers.store', 'customers'],
    'POS create' => ['pos.customers.store', 'pos.customers.index'],
    'API / POS quick create' => ['api.v1.customers.store', null],
];
$updateRoutes = [
    'Administration edit' => ['customers.update', 'customers'],
    'POS edit' => ['pos.customers.update', 'pos.customers.index'],
];

dataset('shared customer store routes', $storeRoutes);
dataset('shared customer update routes', $updateRoutes);
dataset('shared customer mutation routes', $storeRoutes + $updateRoutes);

function sharedCustomerActor(Grant ...$grants): User
{
    $actor = User::factory()->create()->givePermissionTo(Grant::POS_ACCESS, Grant::CUSTOMERS_VIEW, ...$grants);
    actingAs($actor, 'web');

    return $actor;
}

/**
 * @param  array<string, mixed>  $body
 * @return TestResponse<Response>
 */
function sharedCustomerPost(string $store, ?string $index, array $body): TestResponse
{
    if ($index === null) {
        return postJson(route($store), $body);
    }

    from(route(str_replace('.store', '.create', $store)));

    return post(route($store), $body);
}

/** @return array{data: list<array<string, mixed>>, meta: array<string, int>} */
function sharedCustomerRegistry(string $index): array
{
    return get(route($index, ['status' => 'all', 'order_by' => 'tax_id', 'order_direction' => 'asc']))
        ->assertOk()->assertInertia()->inertiaProps('customers');
}

it('registers all three exact IDs separately with the same email and business name', function (string $store, ?string $index): void {
    sharedCustomerActor(Grant::CUSTOMERS_CREATE);
    $taxIds = ['001234', '12-34', '1234'];
    $createdIds = [];
    $details = ['tax_id_name' => 'Shared Business', 'email' => 'shared@example.test', 'status' => 'active'];

    foreach ($taxIds as $taxId) {
        $response = sharedCustomerPost($store, $index, ['tax_id' => $taxId] + $details);
        if ($index === null) {
            $createdIds[] = $response->assertCreated()
                ->assertJsonPath('tax_id', $taxId)
                ->assertJsonPath('tax_id_name', $details['tax_id_name'])
                ->assertJsonPath('email', $details['email'])
                ->json('id');
        } else {
            $response->assertRedirectToRoute($index)->assertSessionHasNoErrors();
        }
    }

    $registry = sharedCustomerRegistry($index ?? 'customers');
    $rows = $registry['data'];
    expect($registry['meta']['total'])->toBe(3)
        ->and(array_column($rows, 'tax_id'))->toBe($taxIds)
        ->and(array_unique(array_column($rows, 'id')))->toHaveCount(3);
    foreach ($rows as $row) {
        expect($row)->toMatchArray($details);
    }
    if ($index === null) {
        expect($createdIds)->toBe(array_column($rows, 'id'));
    }
})->with('shared customer store routes');

it('registers with only ID and business name, defaulting to active without email', function (string $store, ?string $index): void {
    sharedCustomerActor(Grant::CUSTOMERS_CREATE);
    $body = ['tax_id' => '001234', 'tax_id_name' => 'Minimum Registration'];

    $response = sharedCustomerPost($store, $index, $body);
    if ($index === null) {
        $response->assertCreated()->assertJsonPath('tax_id', $body['tax_id'])
            ->assertJsonPath('tax_id_name', $body['tax_id_name'])->assertJsonPath('email', null);
    } else {
        $response->assertRedirectToRoute($index)->assertSessionHasNoErrors();
    }

    $registry = sharedCustomerRegistry($index ?? 'customers');
    expect($registry['meta']['total'])->toBe(1)
        ->and($registry['data'][0])->toMatchArray($body + ['email' => null, 'status' => 'active']);
    if ($index === null) {
        expect($response->json('id'))->toBe($registry['data'][0]['id']);
    }
})->with('shared customer store routes');

it('rejects invalid supplied create fields without registering a customer', function (string $store, ?string $index, array $fields, string $error): void {
    sharedCustomerActor(Grant::CUSTOMERS_CREATE);
    $response = sharedCustomerPost($store, $index, $fields + [
        'tax_id' => '001234', 'tax_id_name' => 'Rejected Registration', 'status' => 'active',
    ]);

    if ($index === null) {
        $response->assertUnprocessable()->assertOnlyJsonValidationErrors($error);
    } else {
        $response->assertRedirectToRoute(str_replace('.store', '.create', $store))
            ->assertSessionHasErrors($error)->assertOnlyInvalid($error);
    }
    expect(sharedCustomerRegistry($index ?? 'customers')['meta']['total'])->toBe(0);
})->with('shared customer store routes')->with([
    'malformed email' => [['email' => 'not-an-email'], 'email'],
    'unsupported status' => [['status' => 'unknown'], 'status'],
    'null status' => [['status' => null], 'status'],
]);

it('edits a customer to use an existing email without modifying the other identity', function (string $update, string $index): void {
    sharedCustomerActor(Grant::CUSTOMERS_EDIT);
    $existing = Customer::factory()->create(['tax_id' => '001234', 'email' => 'shared@example.test']);
    $editing = Customer::factory()->create(['tax_id' => '1234', 'email' => 'previous@example.test']);
    $before = sharedCustomerRegistry($index);

    put(route($update, $editing), [
        'tax_id' => $editing->tax_id, 'tax_id_name' => $editing->tax_id_name, 'status' => 'active', 'email' => $existing->email,
    ])->assertRedirectToRoute($index)->assertSessionHasNoErrors();

    $after = sharedCustomerRegistry($index);
    expect($after['meta']['total'])->toBe(2)
        ->and($after['data'][0])->toBe($before['data'][0])
        ->and($after['data'][1])->toMatchArray([
            'id' => $editing->id, 'tax_id' => $editing->tax_id, 'tax_id_name' => $editing->tax_id_name, 'email' => $existing->email,
        ]);
})->with('shared customer update routes');

it('edits the business name without resupplying or clearing email', function (string $update, string $index): void {
    sharedCustomerActor(Grant::CUSTOMERS_EDIT);
    $customer = Customer::factory()->create(['email' => 'original@example.test']);

    put(route($update, $customer), [
        'tax_id' => $customer->tax_id, 'tax_id_name' => 'Corrected Business', 'status' => 'active',
    ])->assertRedirectToRoute($index)->assertSessionHasNoErrors();

    $registry = sharedCustomerRegistry($index);
    expect($registry['meta']['total'])->toBe(1)
        ->and($registry['data'][0])->toMatchArray([
            'id' => $customer->id, 'tax_id' => $customer->tax_id, 'tax_id_name' => 'Corrected Business', 'email' => $customer->email,
        ]);
})->with('shared customer update routes');

it('rejects an invalid edit without changing the persisted customer', function (string $update, string $index, array $fields, string $error): void {
    sharedCustomerActor(Grant::CUSTOMERS_EDIT);
    $customer = Customer::factory()->create();
    $before = sharedCustomerRegistry($index);
    $form = route(str_replace('.update', '.edit', $update), $customer);

    from($form)->put(route($update, $customer), $fields + ['tax_id' => $customer->tax_id, 'tax_id_name' => 'Rejected Edit'])
        ->assertRedirect($form)->assertSessionHasErrors($error)->assertOnlyInvalid($error);

    expect(sharedCustomerRegistry($index))->toBe($before);
})->with('shared customer update routes')->with([
    'malformed email' => [['email' => 'not-an-email', 'status' => 'active'], 'email'],
    'missing status' => [[], 'status'],
]);

it('rejects exact ID collisions without changing customers or moving their sales or debt', function (string $mutation, ?string $index, string $status): void {
    $updating = str_ends_with($mutation, '.update');
    $actor = sharedCustomerActor($updating ? Grant::CUSTOMERS_EDIT : Grant::CUSTOMERS_CREATE, Grant::SALES_VIEW);
    $store = Store::factory()->create(['status' => 'active']);
    $actor->stores()->attach($store);
    $reserved = Customer::factory()->create(['tax_id' => '001234', 'status' => $status]);
    $other = Customer::factory()->create(['tax_id' => '1234']);
    $saleEvidence = [];
    foreach ([[$reserved, '17.25'], [$other, '2.75']] as [$customer, $balance]) {
        $sale = SalesOrder::factory()->for($customer)->for($actor, 'user')->for($store)->create([
            'status' => SalesOrderStatus::FULFILLED, 'fulfilled_at' => now(), 'total' => $balance,
        ]);
        $saleEvidence[] = [$sale, $customer->id, $balance];
    }
    $registry = sharedCustomerRegistry($index ?? 'customers');
    $body = ['tax_id' => '001234', 'tax_id_name' => 'Rejected Collision', 'email' => 'collision@example.test', 'status' => 'active'];

    if ($updating) {
        $form = route(str_replace('.update', '.edit', $mutation), $other);
        from($form)->put(route($mutation, $other), $body)->assertRedirect($form)
            ->assertSessionHasErrors('tax_id')->assertOnlyInvalid('tax_id');
    } elseif ($index === null) {
        postJson(route($mutation), $body)->assertUnprocessable()->assertOnlyJsonValidationErrors('tax_id');
    } else {
        sharedCustomerPost($mutation, $index, $body)
            ->assertRedirectToRoute(str_replace('.store', '.create', $mutation))
            ->assertSessionHasErrors('tax_id')->assertOnlyInvalid('tax_id');
    }

    expect(sharedCustomerRegistry($index ?? 'customers'))->toBe($registry);
    foreach ($saleEvidence as [$sale, $customerId, $balance]) {
        $order = get(route('sales-orders.show', $sale))->assertOk()->assertInertia()->inertiaProps('order');
        expect($order['customer_id'])->toBe($customerId)
            ->and($order['exact']['outstanding_balance'])->toBe($balance);
    }
})->with('shared customer mutation routes')->with(['active', 'inactive']);

it('requires actual customer grants even for a seller with POS access', function (string $mutation, ?string $index): void {
    sharedCustomerActor(Grant::SALES_CREATE);
    $customer = Customer::factory()->create();
    $before = sharedCustomerRegistry($index ?? 'customers');
    $body = ['tax_id' => '001234', 'tax_id_name' => 'Forbidden Mutation', 'email' => 'forbidden@example.test', 'status' => 'active'];

    $response = str_ends_with($mutation, '.update')
        ? put(route($mutation, $customer), $body, ['Accept' => 'application/json'])
        : postJson(route($mutation), $body);
    $response->assertForbidden();

    expect(sharedCustomerRegistry($index ?? 'customers'))->toBe($before);
})->with('shared customer mutation routes');
