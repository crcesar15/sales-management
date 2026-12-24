<?php

declare(strict_types=1);

use App\Enums\PermissionsEnum as Grant;
use App\Enums\SalesOrderOrigin;
use App\Enums\SalesOrderStatus;
use App\Models\Customer;
use App\Models\SalesOrder;
use App\Models\Store;
use App\Models\User;

/** @pest-property Store $sellingStore
 * @pest-property Customer $buyer
 * @pest-property User $editor
 */
beforeEach(function (): void {
    $this->sellingStore = Store::factory()->create(['status' => 'active']);
    $this->buyer = Customer::factory()->create(['status' => 'active']);
    $this->editor = User::factory()->create()->givePermissionTo(Grant::SALES_VIEW, Grant::SALES_MANAGE);
    $this->editor->stores()->attach($this->sellingStore);
    $this->actingAs($this->editor);
});

it('returns only exact company-wide delivered debt to an administration draft editor without sales create', function (): void {
    $foreignStore = Store::factory()->create(['status' => 'active']);
    $sales = SalesOrder::factory()->for($this->buyer)->state(['origin' => SalesOrderOrigin::ADMINISTRATION]);
    $draft = $sales->for($this->sellingStore)->for($this->editor, 'user')->create(['total' => '999.00']);
    $delivered = $sales->state(['status' => SalesOrderStatus::FULFILLED, 'fulfilled_at' => now()->subHour()]);
    $delivered->for($this->sellingStore)->for($this->editor, 'user')->create(['total' => '1.000001']);
    $delivered->for($foreignStore)->create(['total' => '6.123456']);

    $this->getJson(route('api.v1.sales-orders.customer-debt', [
        'channel' => 'administration', 'customer_id' => $this->buyer->id,
        'store_id' => $this->sellingStore->id, 'sales_order_id' => $draft->id,
    ]))->assertOk()->assertExactJson(['data' => ['outstanding_balance' => '7.123457']]);
});

it('rejects invalid administration draft debt context even for a user who can create', function (string $context): void {
    $this->editor->givePermissionTo(Grant::SALES_CREATE);
    $owner = $context === 'foreign draft' ? User::factory()->create() : $this->editor;
    $draft = SalesOrder::factory()->for($this->sellingStore)->for($owner, 'user')->for($this->buyer)
        ->create(['origin' => SalesOrderOrigin::ADMINISTRATION]);
    $requestStore = $this->sellingStore;
    if ($context === 'mismatched store') {
        $requestStore = Store::factory()->create(['status' => 'active']);
        $this->editor->stores()->attach($requestStore);
    }

    $query = ['channel' => 'administration', 'customer_id' => $this->buyer->id, 'store_id' => $requestStore->id];
    $storeOnly = route('api.v1.sales-orders.customer-debt', $query);
    $withDraft = route('api.v1.sales-orders.customer-debt', $query + ['sales_order_id' => $draft->id]);

    if ($context === 'revoked store' || $context === 'revoked manage grant') {
        $this->getJson($withDraft)->assertOk()->assertExactJson(['data' => ['outstanding_balance' => '0.00']]);
    }
    if ($context === 'revoked store') {
        $this->editor->stores()->detach($this->sellingStore);
    } else {
        if ($context === 'revoked manage grant') {
            $this->editor->revokePermissionTo(Grant::SALES_MANAGE);
        }
        $this->getJson($storeOnly)->assertOk()->assertExactJson(['data' => ['outstanding_balance' => '0.00']]);
    }

    $this->getJson($withDraft)->assertForbidden()->assertJsonMissingPath('data');
})->with(['foreign draft', 'revoked store', 'revoked manage grant', 'mismatched store']);
