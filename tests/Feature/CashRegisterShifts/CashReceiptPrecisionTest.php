<?php

declare(strict_types=1);

use App\Enums\CashRegisterShiftStatus;
use App\Enums\PaymentMethod;
use App\Enums\RolesEnum;
use App\Models\CashRegister;
use App\Models\CashRegisterShift;
use App\Models\SalesOrderPayment;
use App\Models\Store;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

it('reconciles recorded cash receipts and identifies missing legacy evidence', function () {
    $cashier = User::factory()->create()->assignRole(RolesEnum::ADMIN);
    $register = CashRegister::factory()->for(Store::factory()->state(['status' => 'active']))->create();
    $this->actingAs($cashier)->post(route('shifts.open'), [
        'cash_register_id' => $register->id,
        'opening_balance' => '1.000001',
    ])->assertRedirect(route('shifts'))->assertSessionHasNoErrors();
    $shift = $register->currentShift()->firstOrFail();

    $show = route('shifts.show', $shift);
    $this->post(route('shifts.movements.store', $shift), [
        'type' => 'cash_in',
        'amount' => '0.100002',
        'reason' => 'Float top-up',
    ])->assertRedirect($show)->assertSessionHasNoErrors();
    $this->post(route('shifts.movements.store', $shift), [
        'type' => 'cash_out',
        'amount' => '0.100001',
        'reason' => 'Float withdrawal',
    ])->assertRedirect($show)->assertSessionHasNoErrors();

    $modern = SalesOrderPayment::factory()->create([
        'cash_register_shift_id' => $shift->id,
        'payment_method' => PaymentMethod::CASH,
        'amount' => '10.125',
        'received_amount' => '10.13',
        'settlement_rounding' => '0.005',
        'excess_amount' => '0.00',
        'tendered_amount' => '20.00',
        'change_amount' => '9.87',
    ]);
    reviewShiftCount($shift, '11.130002')
        ->assertJsonPath('data.has_missing_receipt_evidence', false)
        ->assertJsonPath('data.exact.cash_sales', '10.13')
        ->assertJsonPath('data.exact.expected_closing', '11.130002');

    $legacy = SalesOrderPayment::factory()->create([
        'cash_register_shift_id' => $shift->id,
        'payment_method' => PaymentMethod::CASH,
        'amount' => '2.125',
        'received_amount' => null,
        'tendered_amount' => '20.00',
    ]);
    SalesOrderPayment::factory()->create([
        'cash_register_shift_id' => $shift->id,
        'payment_method' => PaymentMethod::TRANSFER,
        'amount' => '50.00',
    ]);

    $this->get($show)->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('CashRegisterShifts/Show/Index')
        ->where('shift.exact.opening_balance', '1.000001')
        ->where('shift.exact.closing_balance', null)
        ->where('shift.exact.difference', null));
    $review = reviewShiftCount($shift, '13.255002')
        ->assertJsonPath('data.cash_sales_count', 2)
        ->assertJsonPath('data.cash_sales', 12.255)
        ->assertJsonPath('data.has_missing_receipt_evidence', true)
        ->assertJsonPath('data.exact.cash_sales', '12.255')
        ->assertJsonPath('data.exact.cash_in', '0.100002')
        ->assertJsonPath('data.exact.cash_out', '0.100001')
        ->assertJsonPath('data.exact.expected_closing', '13.255002');

    expect($modern->refresh()->amount)->toBe('10.125')
        ->and($modern->received_amount)->toBe('10.13')
        ->and($legacy->refresh()->amount)->toBe('2.125')
        ->and($legacy->received_amount)->toBeNull();

    $this->patch(route('shifts.close', $shift), [
        'closing_balance' => '13.255002', 'review_token' => $review->json('data.review_token'),
    ])->assertRedirect(route('shifts'))->assertSessionHasNoErrors();
    $this->get($show)->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('shift.status', 'closed')
        ->where('shift.closed_by', ['id' => $cashier->id, 'full_name' => $cashier->full_name])
        ->where('shift.exact.expected_closing', '13.255002')
        ->where('shift.exact.closing_balance', '13.255002')
        ->where('shift.exact.difference', '0.00')
        ->where('shift.discrepancy_reason', null));
});

it('requires a reason for an exceptional Web shortage and records the exact amount', function () {
    $cashier = User::factory()->create()->assignRole(RolesEnum::ADMIN);
    $shift = CashRegisterShift::factory()->create([
        'user_id' => $cashier->id,
        'status' => CashRegisterShiftStatus::OPEN,
        'opening_balance' => '1.000001',
    ]);
    $url = route('shifts.force-close', $shift);
    $show = route('shifts.show', $shift);
    $this->actingAs($cashier);
    $review = reviewShiftCount($shift, '1.00', exceptional: true);
    $confirmation = [
        'closing_balance' => '1.00',
        'review_token' => $review->json('data.review_token'),
        'closing_notes' => 'Drawer counted twice.',
    ];
    $this->from($show)->patch($url, $confirmation)
        ->assertRedirect($show)
        ->assertSessionHasErrors(['shift' => 'A reason is required for exceptional closure.']);

    $this->get($show)->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('shift.status', 'open')
        ->where('shift.closing_balance', null)
        ->where('shift.expected_closing', null)
        ->where('shift.difference', null)
        ->where('shift.closed_at', null));

    $this->patch($url, $confirmation + ['discrepancy_reason' => 'Counted amount recorded'])
        ->assertRedirect(route('shifts'))->assertSessionHasNoErrors();
    $this->get($show)->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('shift.status', CashRegisterShiftStatus::FORCED_CLOSE->value)
        ->where('shift.exact.closing_balance', '1.00')
        ->where('shift.exact.expected_closing', '1.000001')
        ->where('shift.exact.difference', '-0.000001')
        ->where('shift.closing_notes', 'Drawer counted twice.')
        ->where('shift.discrepancy_reason', 'Counted amount recorded'));
});

it('rejects unrepresentable JSON counted cash instead of silently rounding it', function (string $routeName, CashRegisterShiftStatus $status) {
    $cashier = User::factory()->create()->assignRole(RolesEnum::ADMIN);
    $shift = CashRegisterShift::factory()->create([
        'user_id' => $cashier->id,
        'status' => CashRegisterShiftStatus::OPEN,
        'opening_balance' => '0.30',
    ]);
    $url = route($routeName, $shift);
    $show = route('shifts.show', $shift);

    $this->actingAs($cashier);
    $review = reviewShiftCount($shift, '0.30', exceptional: $routeName === 'shifts.force-close');
    $this->from($show)->patchJson($url, [
        'closing_balance' => 0.1 + 0.2,
        'review_token' => $review->json('data.review_token'),
        'discrepancy_reason' => 'Physical recount',
    ])->assertRedirect($show)
        ->assertSessionHasErrors(['shift' => 'A monetary amount cannot have more than six decimal places.']);
    $this->get($show)->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('shift.status', 'open')
        ->where('shift.exact.opening_balance', '0.30')
        ->where('shift.exact.closing_balance', null)
        ->where('shift.exact.expected_closing', null)
        ->where('shift.exact.difference', null)
        ->where('shift.discrepancy_reason', null)
        ->where('shift.closed_at', null));

    $confirmation = ['closing_balance' => 0.3, 'review_token' => $review->json('data.review_token')];
    if ($status === CashRegisterShiftStatus::FORCED_CLOSE) {
        $confirmation['discrepancy_reason'] = 'Cashier unavailable; physical recount.';
    }
    $this->patchJson($url, $confirmation)->assertRedirect(route('shifts'))->assertSessionHasNoErrors();
    $this->get($show)->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('shift.status', $status->value)
        ->where('shift.exact.expected_closing', '0.30')
        ->where('shift.exact.closing_balance', '0.30')
        ->where('shift.exact.difference', '0.00'));
})->with([
    ['shifts.close', CashRegisterShiftStatus::CLOSED],
    ['shifts.force-close', CashRegisterShiftStatus::FORCED_CLOSE],
]);

it('preserves JSON monetary input for opening a shift and adding a movement', function () {
    $cashier = User::factory()->create()->assignRole(RolesEnum::ADMIN);
    $register = CashRegister::factory()->for(Store::factory()->state(['status' => 'active']))->create();
    $list = route('shifts');
    $open = route('shifts.open');

    $this->actingAs($cashier)->from($list)->postJson($open, [
        'cash_register_id' => $register->id,
        'opening_balance' => 0.1 + 0.2,
    ])->assertRedirect($list)
        ->assertSessionHasErrors(['shift' => 'A monetary amount cannot have more than six decimal places.']);
    $this->get($list)->assertOk()->assertInertia(fn (Assert $page) => $page
        ->has('shifts.data', 0));

    $this->postJson($open, ['cash_register_id' => $register->id, 'opening_balance' => 0.3])
        ->assertRedirect($list)->assertSessionHasNoErrors();
    $shift = $register->currentShift()->firstOrFail();
    $show = route('shifts.show', $shift);
    $move = route('shifts.movements.store', $shift);

    $this->from($show)->postJson($move, [
        'type' => 'cash_in',
        'amount' => 0.1 + 0.2,
        'reason' => 'Float top-up',
    ])->assertRedirect($show)
        ->assertSessionHasErrors(['movement' => 'A monetary amount cannot have more than six decimal places.']);
    $this->get($show)->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('shift.exact.opening_balance', '0.30')
        ->has('shift.movements', 0));
    reviewShiftCount($shift, '0.30')->assertJsonPath('data.exact.expected_closing', '0.30');

    $this->postJson($move, ['type' => 'cash_in', 'amount' => 0.3, 'reason' => 'Float top-up'])
        ->assertRedirect($show)->assertSessionHasNoErrors();
    $this->get($show)->assertOk()->assertInertia(fn (Assert $page) => $page
        ->has('shift.movements', 1));
    reviewShiftCount($shift, '0.60')
        ->assertJsonPath('data.exact.cash_in', '0.30')
        ->assertJsonPath('data.exact.expected_closing', '0.60');
});

it('preserves decimal strings and the exact discrepancy when closing through POS', function () {
    $cashier = User::factory()->create()->assignRole(RolesEnum::ADMIN);
    $register = CashRegister::factory()->for(Store::factory()->state(['status' => 'active']))->create();
    $shift = CashRegisterShift::factory()->create([
        'cash_register_id' => $register->id,
        'user_id' => $cashier->id,
        'status' => CashRegisterShiftStatus::OPEN,
        'opening_balance' => '1.000001',
    ]);
    SalesOrderPayment::factory()->create([
        'cash_register_shift_id' => $shift->id,
        'payment_method' => PaymentMethod::CASH,
        'amount' => '10.125',
        'received_amount' => '10.13',
    ]);
    SalesOrderPayment::factory()->create([
        'cash_register_shift_id' => $shift->id,
        'payment_method' => PaymentMethod::CASH,
        'amount' => '2.125',
        'received_amount' => null,
    ]);

    $url = route('api.v1.pos.session.shift.close');
    $this->actingAs($cashier, 'sanctum');
    $review = reviewShiftCount($shift, '13.255002', exceptional: true, pos: true)
        ->assertJsonPath('data.exact.cash_sales', '12.255')
        ->assertJsonPath('data.exact.expected_closing', '13.255001')
        ->assertJsonPath('data.has_missing_receipt_evidence', true);

    $confirmation = ['exceptional' => true, 'closing_balance' => '13.255002', 'review_token' => $review->json('data.review_token')];
    $this->patchJson($url, $confirmation)
        ->assertUnprocessable()
        ->assertExactJson(['message' => 'A reason is required for exceptional closure.']);
    $this->patchJson($url, [
        'closing_balance' => '13.25500200000000001',
        'discrepancy_reason' => 'Counted amount recorded',
    ] + $confirmation)->assertUnprocessable()
        ->assertExactJson(['message' => 'A monetary amount cannot have more than six decimal places.']);
    $this->getJson(route('api.v1.pos.session'))->assertOk()
        ->assertJsonPath('shift.id', $shift->id)
        ->assertJsonPath('shift.status', 'open')
        ->assertJsonPath('shift.exact.closing_balance', null)
        ->assertJsonPath('shift.exact.expected_closing', null)
        ->assertJsonPath('shift.exact.difference', null)
        ->assertJsonPath('shift.closed_at', null);

    $this->patchJson($url, $confirmation + ['discrepancy_reason' => 'Counted amount recorded'])->assertOk()
        ->assertJsonPath('shift.status', 'forced_close')
        ->assertJsonPath('shift.exact.closing_balance', '13.255002')
        ->assertJsonPath('shift.exact.expected_closing', '13.255001')
        ->assertJsonPath('shift.exact.difference', '0.000001')
        ->assertJsonPath('shift.discrepancy_reason', 'Counted amount recorded')
        ->assertJsonPath('summary.counted_cash', 13.255002)
        ->assertJsonPath('summary.difference', 0.000001);
});

it('shows missing receipt evidence without rewriting a saved historical close', function () {
    $cashier = User::factory()->create()->assignRole(RolesEnum::ADMIN);
    $shift = CashRegisterShift::factory()->create([
        'user_id' => $cashier->id,
        'status' => CashRegisterShiftStatus::CLOSED,
        'business_date' => null,
        'business_timezone' => null,
        'opening_balance' => '1.00',
        'closing_balance' => '11.13',
        'expected_closing' => '11.13',
        'difference' => '0.00',
        'closed_at' => now(),
    ]);
    $payment = SalesOrderPayment::factory()->create([
        'cash_register_shift_id' => $shift->id,
        'payment_method' => PaymentMethod::CASH,
        'amount' => '10.125',
        'received_amount' => null,
    ]);

    $this->actingAs($cashier)->get(route('shifts.show', $shift))->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('shift.status', 'closed')
        ->where('shift.closed_by', null)
        ->where('shift.business_date', null)
        ->where('shift.business_timezone', null)
        ->where('shift.closure_timing', 'unknown')
        ->where('shift.exact.closing_balance', '11.13')
        ->where('shift.exact.expected_closing', '11.13')
        ->where('shift.exact.difference', '0.00')
        ->where('reconciliation.exact.cash_sales', '10.125')
        ->where('reconciliation.has_missing_receipt_evidence', true));

    expect($shift->refresh()->expected_closing)->toBe('11.13')
        ->and($shift->difference)->toBe('0.00')
        ->and($payment->refresh()->received_amount)->toBeNull();
});
