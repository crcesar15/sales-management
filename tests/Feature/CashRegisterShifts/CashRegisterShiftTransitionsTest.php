<?php

declare(strict_types=1);

/** @pest-property \App\Services\CashRegisterShiftService $service
 * @pest-property \App\Models\Store $store
 * @pest-property \App\Models\User $cashier
 * @pest-property \App\Models\User $manager
 * @pest-property \App\Models\CashRegister $register
 */

use App\Enums\CashRegisterShiftStatus;
use App\Enums\CashRegisterStatus;
use App\Enums\PermissionsEnum;
use App\Models\CashRegister;
use App\Models\CashRegisterShift;
use App\Models\Store;
use App\Models\User;
use App\Services\CashRegisterShiftService;

use function Pest\Laravel\actingAs;

beforeEach(function () {
    $this->service = app(CashRegisterShiftService::class);

    $this->store = Store::factory()->create();
    $this->cashier = User::factory()->create();
    $this->manager = User::factory()->create()->givePermissionTo(
        PermissionsEnum::SHIFTS_VIEW, PermissionsEnum::SHIFTS_VIEW_ALL, PermissionsEnum::SHIFTS_MANAGE,
    );
    $this->manager->stores()->attach($this->store);
    $this->cashier->givePermissionTo(PermissionsEnum::SHIFTS_CLOSE)->stores()->attach($this->store);

    $this->register = CashRegister::factory()->create([
        'store_id' => $this->store->id,
        'status' => CashRegisterStatus::ACTIVE->value,
    ]);

    actingAs($this->cashier);
});

it('includes shifts opened later on the selected end date', function () {
    $cashier = User::factory()->create();
    $register = CashRegister::factory()->create([
        'store_id' => Store::factory(),
        'status' => CashRegisterStatus::ACTIVE->value,
    ]);

    CashRegisterShift::factory()->create([
        'cash_register_id' => $register->id,
        'user_id' => $cashier->id,
        'opened_at' => now()->endOfDay(),
    ]);

    $shifts = app(CashRegisterShiftService::class)->list(['date_to' => now()->toDateString()]);

    expect($shifts->total())->toBe(1);
});

it('allows closing an open shift (open -> closed)', function () {
    $shift = CashRegisterShift::factory()->create([
        'cash_register_id' => $this->register->id,
        'user_id' => $this->cashier->id,
        'status' => CashRegisterShiftStatus::OPEN->value,
        'opening_balance' => 100,
    ]);

    $review = reviewShiftCount($shift, '100.00');
    $closed = $this->service->closeShift($shift, '100.00', actor: $this->cashier, reviewToken: $review->json('data.review_token'));

    expect($closed->status)->toBe(CashRegisterShiftStatus::CLOSED)
        ->and($closed->closing_balance)->toBe('100.00')
        ->and($closed->closed_at)->not->toBeNull();
});

it('allows force-closing an open shift (open -> forced_close)', function () {
    $shift = CashRegisterShift::factory()->create([
        'cash_register_id' => $this->register->id,
        'user_id' => $this->cashier->id,
        'status' => CashRegisterShiftStatus::OPEN->value,
        'opening_balance' => 50,
    ]);

    actingAs($this->manager);
    $review = reviewShiftCount($shift, '50.00', exceptional: true);
    $closed = $this->service->forceCloseShift(
        $shift, $this->manager, '50.00', discrepancyReason: 'Cashier unavailable; drawer counted.', reviewToken: $review->json('data.review_token'),
    );

    expect($closed->status)->toBe(CashRegisterShiftStatus::FORCED_CLOSE)
        ->and($closed->closed_at)->not->toBeNull();
});

it('rejects closing an already-closed shift (closed -> closed)', function () {
    $shift = CashRegisterShift::factory()->create([
        'cash_register_id' => $this->register->id,
        'user_id' => $this->cashier->id,
        'status' => CashRegisterShiftStatus::CLOSED->value,
        'opening_balance' => 100,
        'closing_balance' => 100,
        'expected_closing' => 100,
        'difference' => 0,
        'closed_at' => now(),
    ]);

    $this->service->closeShift($shift, '100.00', actor: $this->cashier);
})->throws(InvalidArgumentException::class, 'Cannot transition shift from closed to closed');

it('rejects force-closing a closed shift (closed -> forced_close)', function () {
    $shift = CashRegisterShift::factory()->create([
        'cash_register_id' => $this->register->id,
        'user_id' => $this->cashier->id,
        'status' => CashRegisterShiftStatus::CLOSED->value,
        'opening_balance' => 100,
        'closing_balance' => 100,
        'expected_closing' => 100,
        'difference' => 0,
        'closed_at' => now(),
    ]);

    actingAs($this->manager);
    $this->service->forceCloseShift($shift, $this->manager, '100.00');
})->throws(InvalidArgumentException::class, 'Cannot transition shift from closed to forced_close');

it('rejects adding a movement to a closed shift (closed -> open)', function () {
    $shift = CashRegisterShift::factory()->create([
        'cash_register_id' => $this->register->id,
        'user_id' => $this->cashier->id,
        'status' => CashRegisterShiftStatus::CLOSED->value,
        'opening_balance' => 100,
        'closing_balance' => 100,
        'expected_closing' => 100,
        'difference' => 0,
        'closed_at' => now(),
    ]);

    $this->service->addMovement($shift, 'cash_in', 50, 'should fail', $this->cashier);
})->throws(InvalidArgumentException::class, 'Cannot add a movement to a closed shift.');

it('allows adding a movement to an open shift', function () {
    $shift = CashRegisterShift::factory()->create([
        'cash_register_id' => $this->register->id,
        'user_id' => $this->cashier->id,
        'status' => CashRegisterShiftStatus::OPEN->value,
    ]);

    $movement = $this->service->addMovement($shift, 'cash_in', 50, 'Change float top-up.', $this->cashier);

    expect($movement->cash_register_shift_id)->toBe($shift->id)
        ->and($movement->amount)->toBe('50.00');
});

it('rejects any transition from a forced-closed shift', function () {
    $shift = CashRegisterShift::factory()->create([
        'cash_register_id' => $this->register->id,
        'user_id' => $this->cashier->id,
        'status' => CashRegisterShiftStatus::FORCED_CLOSE->value,
        'opening_balance' => 100,
        'closing_balance' => 100,
        'expected_closing' => 100,
        'difference' => 0,
        'closed_at' => now(),
    ]);

    $this->service->closeShift($shift, '100.00', actor: $this->cashier);
})->throws(InvalidArgumentException::class, 'Cannot transition shift from forced_close to closed');
