<?php

declare(strict_types=1);

/** @pest-property \App\Models\CashRegister $register */

use App\Enums\PermissionsEnum;
use App\Models\CashRegister;
use App\Models\Store;
use App\Models\User;

beforeEach(function () {
    $cashier = User::factory()->create();
    $cashier->givePermissionTo([
        PermissionsEnum::POS_ACCESS->value,
        PermissionsEnum::SHIFTS_OPEN->value,
        PermissionsEnum::SHIFTS_CLOSE->value,
        PermissionsEnum::CASH_MOVEMENTS_CREATE->value,
    ]);
    $this->register = CashRegister::factory()->for(Store::factory()->state(['status' => 'active']))->create();
    $cashier->stores()->attach($this->register->store_id);
    $this->actingAs($cashier, 'sanctum');
});

it('rejects nonzero digits beyond six decimals without opening a POS shift', function () {
    $this->postJson(route('api.v1.pos.session.shift.open'), [
        'register_id' => $this->register->id,
        'opening_balance' => '1.1234560000000000001',
    ])->assertUnprocessable()
        ->assertExactJson(['message' => 'A monetary amount cannot have more than six decimal places.']);

    $this->getJson(route('api.v1.pos.session'))->assertOk()
        ->assertExactJson(['store' => null, 'register' => null, 'shift' => null]);
    $this->getJson(route('api.v1.pos.registers'))->assertOk()
        ->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $this->register->id);
});

it('returns the saved POS opening balance exactly for six-place strings and legacy numeric zero', function (string|int $opening, string $expected) {
    $this->postJson(route('api.v1.pos.session.shift.open'), [
        'register_id' => $this->register->id,
        'opening_balance' => $opening,
    ])->assertCreated()
        ->assertJsonPath('shift.status', 'open')
        ->assertJsonPath('shift.opening_balance', $expected)
        ->assertJsonPath('shift.exact.opening_balance', $expected);

    $this->getJson(route('api.v1.pos.session'))->assertOk()
        ->assertJsonPath('shift.exact.opening_balance', $expected);
})->with([
    'six places' => ['1.123456', '1.123456'],
    'legacy numeric zero' => [0, '0.00'],
]);

it('rejects nonzero digits beyond six decimals without changing POS cash reconciliation', function () {
    $this->postJson(route('api.v1.pos.session.shift.open'), [
        'register_id' => $this->register->id,
        'opening_balance' => '1.123456',
    ])->assertCreated();

    $this->postJson(route('api.v1.pos.session.shift.movements.store'), [
        'type' => 'cash_in',
        'amount' => '0.1012340000000000001',
        'reason' => 'Synthetic top-up',
    ])->assertUnprocessable()
        ->assertExactJson(['message' => 'A monetary amount cannot have more than six decimal places.']);

    reviewShiftCount($this->register->currentShift()->sole(), '1.123456', pos: true)
        ->assertJsonPath('data.exact.opening_balance', '1.123456')
        ->assertJsonPath('data.exact.cash_in', '0.00')
        ->assertJsonPath('data.exact.cash_out', '0.00')
        ->assertJsonPath('data.exact.expected_closing', '1.123456');
});

it('reconciles six-place POS cash-in and legacy numeric cash-out exactly', function () {
    $this->postJson(route('api.v1.pos.session.shift.open'), [
        'register_id' => $this->register->id,
        'opening_balance' => '1.123456',
    ])->assertCreated();

    foreach ([['cash_in', '0.101234'], ['cash_out', 0.3]] as [$type, $amount]) {
        $this->postJson(route('api.v1.pos.session.shift.movements.store'), [
            'type' => $type,
            'amount' => $amount,
            'reason' => 'Synthetic correction',
        ])->assertCreated()->assertJsonPath('shift.exact.opening_balance', '1.123456');
    }

    reviewShiftCount($this->register->currentShift()->sole(), '0.924690', pos: true)
        ->assertJsonPath('data.exact.cash_in', '0.101234')
        ->assertJsonPath('data.exact.cash_out', '0.30')
        ->assertJsonPath('data.exact.expected_closing', '0.924690');
});
