<?php

declare(strict_types=1);

use App\Enums\PermissionsEnum as Grant;
use App\Enums\RolesEnum;
use App\Http\Middleware\HandleInertiaRequests;
use App\Models\CashRegister;
use App\Models\CashRegisterMovement;
use App\Models\CashRegisterShift;
use App\Models\SalesOrder;
use App\Models\SalesOrderPayment;
use App\Models\Store;
use App\Models\User;
use Database\Seeders\PermissionSeeder;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

function shiftAccessRegister(?Store $store = null): CashRegister
{
    return CashRegister::factory()->for($store ?? Store::factory()->create(['status' => 'active']))->create();
}

/** @param array<string, mixed> $attributes */
function shiftAccessShift(CashRegister $register, User $cashier, array $attributes = []): CashRegisterShift
{
    return CashRegisterShift::factory()->create($attributes + [
        'cash_register_id' => $register->id, 'user_id' => $cashier->id, 'opening_balance' => '10.000001',
    ]);
}

function shiftAccessPeerGrant(): string
{
    // Keep authorization tests runnable independently of the seeder regression.
    return Permission::firstOrCreate(['name' => 'shift.view_all', 'guard_name' => 'web'], ['category' => 'shifts'])->name;
}

/** @return array<string, string> */
function shiftAccessInertia(): array
{
    return ['X-Inertia' => 'true', 'X-Inertia-Version' => (string) app(HandleInertiaRequests::class)->version(request())];
}

it('provisions only own shift history without restoring revoked operational grants', function () {
    $salesman = Role::findByName(RolesEnum::SALESMAN->value);
    $admin = Role::findByName(RolesEnum::ADMIN->value);
    $cashier = User::factory()->create()->assignRole($salesman);
    $operational = [Grant::POS_ACCESS, Grant::SHIFTS_OPEN, Grant::SHIFTS_CLOSE, Grant::CASH_MOVEMENTS_CREATE];
    $excluded = ['shift.view_all', Grant::SHIFTS_MANAGE->value, ...array_column($operational, 'value')];
    $freshGrants = $salesman->permissions->pluck('name')->all();
    $freshAdminGrants = $admin->permissions->pluck('name')->all();

    $salesman->syncPermissions([Grant::SETTINGS_MANAGE, ...$operational]);
    foreach ($operational as $grant) {
        $salesman->revokePermissionTo($grant);
    }
    $cashier->givePermissionTo(Grant::SALES_VIEW);
    $this->seed(PermissionSeeder::class);
    $upgraded = $salesman->refresh()->permissions->pluck('name')->all();

    expect(array_intersect($excluded, $freshGrants))->toBeEmpty()
        ->and(array_intersect($excluded, $upgraded))->toBeEmpty()
        ->and($upgraded)->toContain(Grant::SETTINGS_MANAGE->value)
        ->and($cashier->refresh()->hasDirectPermission(Grant::SALES_VIEW))->toBeTrue()
        ->and($freshGrants)->toContain(Grant::SHIFTS_VIEW->value)
        ->and($upgraded)->toContain(Grant::SHIFTS_VIEW->value)
        ->and($freshAdminGrants)->toContain('shift.view_all');
});

it('scopes history, filters and selectors before pagination without requiring a current shift', function (string $access, int $total) {
    $register = shiftAccessRegister();
    $foreign = shiftAccessRegister();
    $actor = User::factory()->create();
    $peer = User::factory()->create();
    $outsider = User::factory()->create();
    $peer->stores()->attach($register->store_id);
    $outsider->stores()->attach($foreign->store_id);
    if (! in_array($access, ['admin', 'unassigned'], true)) {
        $actor->stores()->attach($register->store_id);
    }
    match ($access) {
        'admin' => $actor->assignRole(RolesEnum::ADMIN),
        'salesman' => $actor->assignRole(RolesEnum::SALESMAN),
        'both' => $actor->givePermissionTo(Grant::SHIFTS_VIEW, shiftAccessPeerGrant()),
        'view_all' => $actor->givePermissionTo(shiftAccessPeerGrant()),
        'manage' => $actor->givePermissionTo(Grant::SHIFTS_MANAGE),
        default => $actor->givePermissionTo(Grant::SHIFTS_VIEW),
    };
    $own = shiftAccessShift($register, $actor, ['status' => 'closed', 'closed_at' => now()->subDay(), 'opened_at' => now()->subDays(2)]);
    $other = shiftAccessShift($register, $peer, ['opened_at' => now()->subDay()]);
    $remote = shiftAccessShift($foreign, $outsider);
    $this->actingAs($actor);

    if ($total < 0) {
        $this->getJson(route('shifts'))->assertForbidden();
        $this->getJson(route('shifts.show', $other))->assertForbidden();
        $this->get(route('home'), shiftAccessInertia())->assertOk()->assertJsonPath('props.dashboard.shifts', null);

        return;
    }

    $response = $this->get(route('shifts', ['per_page' => 1]), shiftAccessInertia())->assertOk()
        ->assertJsonPath('props.shifts.meta.total', $total)
        ->assertJsonCount(min(1, $total), 'props.shifts.data');
    $expected = match ($access) {
        'admin' => [[$actor->id, $peer->id, $outsider->id], [$register->id, $foreign->id], $remote],
        'both' => [[$actor->id, $peer->id], [$register->id], $other],
        'unassigned' => [[], [], null],
        default => [[$actor->id], [$register->id], $own],
    };
    expect(array_column($response->json('props.cashiers'), 'id'))->toEqualCanonicalizing($expected[0])
        ->and(array_column($response->json('props.registers'), 'id'))->toEqualCanonicalizing($expected[1]);
    if ($expected[2] !== null) {
        $response->assertJsonPath('props.shifts.data.0.id', $expected[2]->id);
    }
    $this->getJson(route('shifts.show', $own))->assertStatus($access === 'unassigned' ? 403 : 200);
    if ($access === 'own') {
        $register->store->update(['status' => 'inactive']);
        $this->get(route('shifts.show', $own), shiftAccessInertia())->assertOk()->assertJsonPath('props.shift.id', $own->id);
    }
    $this->getJson(route('shifts.show', $other))->assertStatus($total >= 2 ? 200 : 403);
    $this->getJson(route('shifts.show', $remote))->assertStatus($access === 'admin' ? 200 : 403);
    $this->get(route('shifts', ['user_id' => $peer->id]), shiftAccessInertia())->assertOk()
        ->assertJsonPath('props.shifts.meta.total', $total >= 2 ? 1 : 0);
    $this->getJson(route('shifts', ['store_id' => $foreign->store_id]))->assertStatus($access === 'admin' ? 200 : 403);
})->with(['own' => ['own', 1], 'salesman' => ['salesman', 1], 'both grants' => ['both', 2], 'all alone' => ['view_all', -1],
    'manage alone' => ['manage', -1], 'unassigned' => ['unassigned', 0], 'admin' => ['admin', 3]]);

it('shows only the recorded cash part of a cancelled sale in its responsible shift', function (): void {
    $register = shiftAccessRegister();
    $cashier = User::factory()->create()->givePermissionTo(Grant::SHIFTS_VIEW);
    $cashier->stores()->attach($register->store_id);
    $current = shiftAccessShift($register, $cashier);
    $original = shiftAccessShift($register, $cashier, ['status' => 'closed', 'opened_at' => now()->subDay(), 'closed_at' => now()->subHours(20)]);
    $cashSale = SalesOrder::factory()->for($register->store)->create(['status' => 'cancelled']);
    $qrSale = SalesOrder::factory()->for($register->store)->create(['status' => 'cancelled']);
    $recordedAt = now()->startOfSecond();
    $cashReturn = $cashSale->cancellationReturn()->create([
        'store_id' => $register->store_id, 'user_id' => $cashier->id,
        'operation_id' => (string) Str::uuid(), 'cash_register_shift_id' => $current->id,
        'cash_amount' => '40.00', 'qr_amount' => '60.00', 'reason' => 'Synthetic mixed return', 'recorded_at' => $recordedAt,
    ]);
    $qrSale->cancellationReturn()->create([
        'store_id' => $register->store_id, 'user_id' => $cashier->id,
        'operation_id' => (string) Str::uuid(), 'cash_amount' => '0.00', 'qr_amount' => '60.00',
        'reason' => 'Synthetic QR return', 'recorded_at' => $recordedAt,
    ]);

    $currentUrl = route('shifts.show', $current);
    $this->actingAs($cashier)->get($currentUrl, shiftAccessInertia())->assertOk()
        ->assertJsonPath('props.cancellationCashOutflows', [[
            'id' => $cashReturn->id, 'sale_id' => $cashSale->id, 'amount' => '40.00',
            'registered_by' => $cashier->full_name, 'recorded_at' => $recordedAt->toISOString(),
        ]])->assertJsonPath('props.shift.movements', [])->assertJsonPath('props.reconciliation.exact.cash_out', '40.00');
    $this->get(route('shifts.show', $original), shiftAccessInertia())->assertOk()
        ->assertJsonPath('props.cancellationCashOutflows', []);
    $outside = User::factory()->create()->givePermissionTo(Grant::SHIFTS_VIEW);
    $this->actingAs($outside)->get($currentUrl, shiftAccessInertia())->assertForbidden();
});

it('keeps global register configuration visible without serializing shift details', function (string $route, string $prop) {
    $register = shiftAccessRegister();
    $actor = User::factory()->create()->givePermissionTo(Grant::CASH_REGISTERS_VIEW, Grant::CASH_REGISTERS_EDIT);
    $shift = shiftAccessShift($register, User::factory()->create(), ['opening_notes' => 'Synthetic private shift note']);
    $url = $route === 'cash-registers' ? route($route) : route($route, $register);
    $this->actingAs($actor)->getJson(route('shifts.show', $shift))->assertForbidden();
    $config = $this->get($url, shiftAccessInertia())->assertOk()->assertJsonPath("$prop.id", $register->id)->json($prop);
    $financialKeys = ['id', 'user', 'user_id', 'cashier', 'opening_balance', 'closing_balance', 'expected_closing',
        'difference', 'exact', 'has_missing_receipt_evidence', 'opening_notes', 'closing_notes', 'discrepancy_reason', 'movements', 'collections',
        'business_date', 'business_timezone', 'closure_timing'];
    expect(array_intersect($financialKeys, array_keys((array) ($config['current_shift'] ?? $config['currentShift'] ?? []))))->toBeEmpty();
})->with(['list' => ['cash-registers', 'props.registers.data.0'], 'edit' => ['cash-registers.edit', 'props.cashRegister']]);

it('preserves sale access without projecting unauthorized shift finances or granting peer sale access', function () {
    $register = shiftAccessRegister();
    $actor = User::factory()->create()->givePermissionTo(Grant::SALES_VIEW);
    $actor->stores()->attach($register->store_id);
    $shift = shiftAccessShift($register, $actor);
    $order = SalesOrder::factory()->create(['user_id' => $actor->id, 'store_id' => $register->store_id, 'cash_register_shift_id' => $shift->id, 'status' => 'completed', 'payment_status' => 'paid']);
    $this->actingAs($actor);

    $sale = $this->get(route('sales-orders.show', $order), shiftAccessInertia())->assertOk()->assertJsonPath('props.order.id', $order->id);
    expect($sale->json('props.order.cash_register_shift'))->toBeNull();
    $actor->givePermissionTo(Grant::SHIFTS_VIEW, shiftAccessPeerGrant());
    $this->get(route('sales-orders.show', $order), shiftAccessInertia())->assertOk()
        ->assertJsonPath('props.order.cash_register_shift.exact.opening_balance', '10.000001');
    $peer = User::factory()->create();
    $peer->stores()->attach($register->store_id);
    $peerOrder = SalesOrder::factory()->create(['user_id' => $peer->id, 'store_id' => $register->store_id, 'status' => 'completed', 'payment_status' => 'paid']);
    $this->getJson(route('sales-orders.show', $peerOrder))->assertForbidden();
});

it('filters Dashboard shift sums, receipt evidence and preview IDs before taking five rows', function () {
    $register = shiftAccessRegister();
    $store = $register->store;
    $cashier = User::factory()->create()->givePermissionTo(Grant::SHIFTS_VIEW);
    $cashier->stores()->attach($store);
    $own = shiftAccessShift($register, $cashier, ['opened_at' => now()->subMinutes(5)]);
    shiftAccessShift($register, $cashier, ['status' => 'closed', 'closed_at' => now()->subMinute(), 'difference' => '-0.000001']);
    $peerIds = [];
    foreach (range(1, 6) as $index) {
        $peer = User::factory()->create();
        $peer->stores()->attach($store);
        $peerRegister = shiftAccessRegister($store);
        $hidden = shiftAccessShift($peerRegister, $peer, ['opening_balance' => '40.25', 'opened_at' => now()->subHours(8 - $index)]);
        $peerIds[] = $hidden->id;
        SalesOrderPayment::factory()->create(['cash_register_shift_id' => $hidden->id, 'payment_method' => 'cash', 'amount' => '1.25', 'received_amount' => null]);
        shiftAccessShift($peerRegister, $peer, ['status' => 'closed', 'closed_at' => now()->subMinute(), 'difference' => '2.00']);
    }
    $foreign = shiftAccessRegister();
    $outsider = User::factory()->create();
    $outsider->stores()->attach($foreign->store_id);
    shiftAccessShift($foreign, $outsider, ['opened_at' => now()->subDay()]);
    $this->actingAs($cashier);
    $this->getJson(route('shifts.show', $own))->assertOk();
    $url = route('home', ['preset' => 'last_7_days']);
    $base = 'props.dashboard.shifts';
    $this->get($url, shiftAccessInertia())->assertOk()
        ->assertJsonPath("$base.open_count", 1)->assertJsonPath("$base.closed_count", 1)
        ->assertJsonPath("$base.exact.shortages", '0.000001')->assertJsonPath("$base.exact.overages", '0')
        ->assertJsonCount(1, "$base.open")->assertJsonPath("$base.open.0.id", $own->id)
        ->assertJsonPath("$base.open.0.cashier", $cashier->full_name)
        ->assertJsonPath("$base.open.0.exact.expected_cash", '10.000001')
        ->assertJsonPath("$base.open.0.has_missing_receipt_evidence", false);

    $this->getJson(route('shifts.show', $peerIds[0]))->assertForbidden();
    $cashier->givePermissionTo(shiftAccessPeerGrant());
    $expanded = $this->get($url, shiftAccessInertia())->assertOk()
        ->assertJsonPath("$base.open_count", 7)->assertJsonPath("$base.closed_count", 7)
        ->assertJsonPath("$base.exact.overages", '12')
        ->assertJsonPath("$base.open.0.exact.expected_cash", '41.5')
        ->assertJsonPath("$base.open.0.has_missing_receipt_evidence", true);
    expect(array_column($expanded->json("$base.open"), 'id'))->toBe(array_slice($peerIds, 0, 5));
});

it('rechecks opening grants and stale register IDs on each channel', function (bool $pos) {
    $register = shiftAccessRegister();
    $store = $register->store;
    $cashier = User::factory()->create();
    $this->actingAs($cashier, $pos ? 'sanctum' : 'web');
    $url = route($pos ? 'api.v1.pos.session.shift.open' : 'shifts.open');
    $key = $pos ? 'register_id' : 'cash_register_id';
    $data = [$key => $register->id, 'opening_balance' => '0.00'];
    $this->postJson($url, $data)->assertForbidden();
    $cashier->givePermissionTo(Grant::SHIFTS_OPEN);
    if ($pos) {
        $this->postJson($url, $data)->assertForbidden();
        $cashier->givePermissionTo(Grant::POS_ACCESS);
    }
    $this->postJson($url, $data)->assertStatus($pos ? 404 : 403);
    $cashier->stores()->attach($store);
    if ($pos) {
        $this->getJson(route('api.v1.pos.registers'))->assertOk()->assertJsonPath('data.0.id', $register->id);
    }
    $cashier->stores()->detach($store);
    $this->postJson($url, $data)->assertStatus($pos ? 404 : 403);
    $cashier->stores()->attach($store);
    $store->update(['status' => 'inactive']);
    if ($pos) {
        $this->getJson(route('api.v1.pos.registers'))->assertOk()->assertJsonPath('data', []);
    }
    $response = $this->postJson($url, $data);
    $pos ? $response->assertUnprocessable() : $response->assertRedirect()->assertSessionHasErrors('shift');
    expect(CashRegisterShift::count())->toBe(0);

    $store->update(['status' => 'active']);
    $response = $this->postJson($url, $data);
    $pos ? $response->assertCreated() : $response->assertRedirect(route('shifts'))->assertSessionHasNoErrors();
    expect($register->currentShift()->sole()->user_id)->toBe($cashier->id);
})->with(['Web' => [false], 'POS' => [true]]);

it('allows an eligible unassigned administrator to select and open across stores in POS', function () {
    $register = shiftAccessRegister();
    $other = shiftAccessRegister();
    $actor = User::factory()->create()->assignRole(RolesEnum::ADMIN);
    $this->actingAs($actor, 'sanctum');
    $response = $this->getJson(route('api.v1.pos.registers'))->assertOk();
    expect(array_column($response->json('data'), 'id'))->toEqualCanonicalizing([$register->id, $other->id]);
    $this->postJson(route('api.v1.pos.session.shift.open'), ['register_id' => $other->id, 'opening_balance' => '0.00'])
        ->assertCreated()->assertJsonPath('shift.user_id', $actor->id)->assertJsonPath('store.id', $other->store_id);
    expect($other->currentShift()->sole()->user_id)->toBe($actor->id);
});

it('keeps Web colleague movement and exceptional closing grants independent', function () {
    $register = shiftAccessRegister();
    $cashier = User::factory()->create(['status' => 'inactive']);
    $cashier->stores()->attach($register->store_id);
    $shift = shiftAccessShift($register, $cashier);
    $actor = User::factory()->create();
    $actor->stores()->attach($register->store_id);
    $required = [Grant::SHIFTS_VIEW->value, shiftAccessPeerGrant(), Grant::SHIFTS_MANAGE->value];
    $actor->givePermissionTo([...$required, Grant::CASH_MOVEMENTS_CREATE->value]);
    $move = route('shifts.movements.store', $shift);
    $force = route('shifts.force-close', $shift);
    $summary = route('shifts.closing-summary', $shift);
    $movement = ['type' => 'cash_in', 'amount' => '1.25', 'reason' => 'Documented top-up'];
    $close = ['closing_balance' => '11.25', 'discrepancy_reason' => 'Cashier unavailable; physical recount'];
    $count = ['closing_balance' => $close['closing_balance'], 'exceptional' => true];
    $this->actingAs($actor);
    $before = $shift->refresh()->getRawOriginal();
    foreach ($required as $grant) {
        $actor->revokePermissionTo($grant);
        $this->postJson($move, $movement)->assertForbidden();
        $this->postJson($summary, $count)->assertForbidden();
        $this->patchJson($force, $close)->assertForbidden();
        $actor->givePermissionTo($grant);
    }
    $actor->revokePermissionTo(Grant::CASH_MOVEMENTS_CREATE);
    $this->postJson($move, $movement)->assertForbidden();
    $actor->givePermissionTo(Grant::CASH_MOVEMENTS_CREATE);
    $actor->stores()->detach($register->store_id);
    $this->postJson($move, $movement)->assertForbidden();
    $this->postJson($summary, $count)->assertForbidden();
    $this->patchJson($force, $close)->assertForbidden();
    $actor->stores()->attach($register->store_id);
    $actor->givePermissionTo(Grant::SHIFTS_CLOSE);
    $this->postJson($summary, ['exceptional' => false] + $count)->assertForbidden();
    $this->patchJson(route('shifts.close', $shift), $close)->assertForbidden();
    expect($shift->refresh()->getRawOriginal())->toBe($before)->and(CashRegisterMovement::count())->toBe(0);

    $actor->revokePermissionTo(Grant::SHIFTS_CLOSE);
    $this->post($move, $movement)->assertRedirect(route('shifts.show', $shift))->assertSessionHasNoErrors();
    $actor->revokePermissionTo(Grant::CASH_MOVEMENTS_CREATE);
    $review = reviewShiftCount($shift, $close['closing_balance'], exceptional: true);
    $this->patch($force, $close + ['review_token' => $review->json('data.review_token')])
        ->assertRedirect(route('shifts'))->assertSessionHasNoErrors();
    expect($shift->refresh()->user_id)->toBe($cashier->id)
        ->and($shift->getRawOriginal('closed_by'))->toBe($actor->id)
        ->and($cashier->refresh()->status)->toBe('inactive');
    $cashier->delete();
    $viewer = User::factory()->create()->givePermissionTo(Grant::SHIFTS_VIEW, shiftAccessPeerGrant());
    $viewer->stores()->attach($register->store_id);
    $actor->update(['first_name' => 'Nombre actualizado']);
    $actor->delete();
    $this->actingAs($viewer)->get(route('shifts.show', $shift), shiftAccessInertia())->assertOk()
        ->assertJsonPath('props.shift.status', 'forced_close')->assertJsonPath('props.shift.user.full_name', $cashier->full_name)
        ->assertJsonPath('props.shift.closed_by', ['id' => $actor->id, 'full_name' => $actor->full_name])
        ->assertJsonPath('props.shift.movements.0.user_id', $actor->id)->assertJsonPath('props.shift.movements.0.user.full_name', $actor->full_name)
        ->assertJsonPath('props.shift.movements.0.reason', $movement['reason']);
});

it('preserves draft and terminal guards for authorized closers without giving them history', function (string $channel, string $grant) {
    $register = shiftAccessRegister();
    $cashier = User::factory()->create()->givePermissionTo($grant);
    $cashier->stores()->attach($register->store_id);
    $shift = shiftAccessShift($register, $cashier);
    $draft = SalesOrder::factory()->create(['cash_register_shift_id' => $shift->id, 'user_id' => $cashier->id, 'store_id' => $register->store_id]);
    $pos = str_starts_with($channel, 'POS');
    $exceptional = in_array($channel, ['shifts.force-close', 'POS exceptional'], true);
    if ($pos) {
        $cashier->givePermissionTo(Grant::POS_ACCESS);
    }
    $this->actingAs($cashier)->getJson(route('shifts.show', $shift))->assertForbidden();
    $this->getJson(route('shifts'))->assertForbidden();
    if (! $pos) {
        $this->get(route('shifts.current-close'), shiftAccessInertia())->assertOk()
            ->assertJsonPath('props.shift.id', $shift->id)
            ->assertJsonMissingPath('props.reconciliation.review_token')
            ->assertJsonMissingPath('props.reconciliation.expected_closing')
            ->assertJsonMissingPath('props.reconciliation.exact.expected_closing');
    }
    $this->actingAs($cashier, $pos ? 'sanctum' : 'web');
    $url = $pos ? route('api.v1.pos.session.shift.close') : route($channel, $shift);
    $data = ['closing_balance' => '10.00', 'discrepancy_reason' => 'Recorded sub-cent difference'];
    if ($pos && $exceptional) {
        $data['exceptional'] = true;
    }
    $message = 'Complete or discard the active POS sale before closing this shift.';
    $before = $shift->refresh()->getRawOriginal();
    $draftBefore = $draft->refresh()->getRawOriginal();
    $summary = $pos ? route('api.v1.pos.session.shift.closing-summary') : route('shifts.closing-summary', $shift);
    $this->postJson($summary, ['closing_balance' => $data['closing_balance'], 'exceptional' => ! $exceptional])->assertForbidden();
    $review = reviewShiftCount($shift, $data['closing_balance'], $exceptional, $pos)->assertJsonPath('data.open_drafts_count', 1);
    $confirmation = $data + ['review_token' => $review->json('data.review_token')];
    if ($pos) {
        $this->patchJson($url, ['exceptional' => ! $exceptional] + $confirmation)->assertForbidden();
    } else {
        $otherPath = $exceptional ? 'shifts.close' : 'shifts.force-close';
        $this->patchJson(route($otherPath, $shift), $confirmation)->assertForbidden();
    }
    $response = $this->patchJson($url, $confirmation);
    $pos ? $response->assertUnprocessable()->assertExactJson(['message' => $message]) : $response->assertRedirect()->assertSessionHasErrors(['shift' => $message]);
    expect($shift->refresh()->getRawOriginal())->toBe($before)->and($draft->refresh()->getRawOriginal())->toBe($draftBefore);

    $draft->update(['status' => 'cancelled', 'payment_status' => 'voided']);
    if (! $exceptional) {
        $data['closing_balance'] = '10.000001';
    }
    $review = reviewShiftCount($shift, $data['closing_balance'], $exceptional, $pos)->assertJsonPath('data.open_drafts_count', 0);
    $confirmation = $data + ['review_token' => $review->json('data.review_token')];
    $response = $this->patchJson($url, $confirmation);
    $status = $exceptional ? 'forced_close' : 'closed';
    $pos ? $response->assertOk()->assertJsonPath('shift.status', $status) : $response->assertRedirect(route('home'))->assertSessionHasNoErrors();
    $closed = $shift->refresh()->getRawOriginal();
    expect($shift->user_id)->toBe($cashier->id)
        ->and($shift->getRawOriginal('closed_by'))->toBe($cashier->id)
        ->and($shift->status->value)->toBe($status)->and($shift->closed_at)->not->toBeNull();
    $response = $this->patchJson($url, $confirmation);
    $pos ? $response->assertUnprocessable()->assertExactJson(['message' => 'No open shift was found for this cashier.'])
        : $response->assertRedirect()->assertSessionHasErrors(['shift' => "Cannot transition shift from $status to $status."]);
    expect($shift->refresh()->getRawOriginal())->toBe($closed);
})->with([
    'ordinary Web' => ['shifts.close', 'shift.close'], 'exceptional Web' => ['shifts.force-close', 'shift.manage'],
    'ordinary POS' => ['POS', 'shift.close'], 'exceptional POS' => ['POS exceptional', 'shift.manage'],
]);

it('rechecks current POS operation, summary and account access without changing protected state', function (bool $authorized) {
    $register = shiftAccessRegister();
    $cashier = User::factory()->create()->givePermissionTo(Grant::POS_ACCESS);
    $cashier->stores()->attach($register->store_id);
    $shift = shiftAccessShift($register, $cashier);
    $draft = SalesOrder::factory()->create(['cash_register_shift_id' => $shift->id, 'user_id' => $cashier->id, 'store_id' => $register->store_id]);
    $before = $shift->refresh()->getRawOriginal();
    $draftBefore = $draft->refresh()->getRawOriginal();
    $this->actingAs($cashier, 'sanctum');
    $session = route('api.v1.pos.session');
    $summary = route('api.v1.pos.session.shift.closing-summary');
    $close = route('api.v1.pos.session.shift.close');
    $move = route('api.v1.pos.session.shift.movements.store');
    $movement = ['type' => 'cash_in', 'amount' => '1.25', 'reason' => 'Documented top-up'];
    $count = ['closing_balance' => '10.00', 'discrepancy_reason' => 'Recorded sub-cent difference'];
    $reviewInput = ['closing_balance' => $count['closing_balance'], 'exceptional' => false];
    $this->getJson($session)->assertOk()->assertJsonPath('shift.id', $shift->id);
    if (! $authorized) {
        $this->patchJson($close, $count)->assertForbidden();
        $this->postJson($move, $movement)->assertForbidden();
        $this->postJson($summary, $reviewInput)->assertForbidden();
        expect($shift->refresh()->getRawOriginal())->toBe($before)->and($draft->refresh()->getRawOriginal())->toBe($draftBefore)
            ->and(CashRegisterMovement::count())->toBe(0);

        return;
    }
    $cashier->givePermissionTo(Grant::SHIFTS_CLOSE, Grant::CASH_MOVEMENTS_CREATE);
    $this->getJson($summary)->assertMethodNotAllowed();
    $review = reviewShiftCount($shift, $count['closing_balance'], pos: true)->assertJsonPath('data.exact.expected_closing', '10.000001');
    $count['review_token'] = $review->json('data.review_token');
    $cashier->revokePermissionTo(Grant::SHIFTS_CLOSE);
    $this->postJson($summary, $reviewInput)->assertForbidden();
    $this->patchJson($close, $count)->assertForbidden();
    $cashier->givePermissionTo(Grant::SHIFTS_CLOSE)->revokePermissionTo(Grant::POS_ACCESS);
    $this->postJson($move, $movement)->assertForbidden();
    $this->patchJson($close, $count)->assertForbidden();
    $this->postJson($summary, $reviewInput)->assertForbidden();
    $cashier->givePermissionTo(Grant::POS_ACCESS);
    $cashier->stores()->detach($register->store_id);
    $this->getJson($session)->assertOk()->assertExactJson(['store' => null, 'register' => null, 'shift' => null]);
    $this->postJson($summary, $reviewInput)->assertForbidden();
    $this->patchJson($close, $count)->assertForbidden();
    $this->postJson($move, $movement)->assertForbidden();
    $this->deleteJson(route('api.v1.pos.session.shift.drafts.discard'))->assertForbidden();
    $cashier->stores()->attach($register->store_id);
    $cashier->update(['status' => 'inactive']);
    $this->postJson($summary, $reviewInput)->assertUnauthorized();
    $this->patchJson($close, $count)->assertUnauthorized();
    expect($shift->refresh()->getRawOriginal())->toBe($before)->and($draft->refresh()->getRawOriginal())->toBe($draftBefore)
        ->and(CashRegisterMovement::count())->toBe(0);
})->with(['POS only' => [false], 'revoked authority' => [true]]);
