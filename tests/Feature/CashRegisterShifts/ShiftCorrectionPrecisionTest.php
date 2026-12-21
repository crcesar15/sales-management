<?php

declare(strict_types=1);

/**
 * @pest-property \App\Models\CashRegister $register
 * @pest-property \App\Models\User $cashier
 */

use App\Enums\PermissionsEnum as Grant;
use App\Http\Middleware\HandleInertiaRequests;
use App\Models\CashRegister;
use App\Models\CashRegisterMovement;
use App\Models\CashRegisterShift;
use App\Models\SalesOrderPayment;
use App\Models\Setting;
use App\Models\Store;
use App\Models\User;
use Illuminate\Http\Response;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;

use function Pest\Laravel\get;
use function Pest\Laravel\post;

/** @return TestResponse<Response> */
function precisionCorrectionDetail(CashRegisterShift $shift): TestResponse
{
    return get(route('shifts.show', $shift), [
        'X-Inertia' => 'true',
        'X-Inertia-Version' => (string) app(HandleInertiaRequests::class)->version(request()),
    ])->assertOk();
}

/**
 * @param  array<string, mixed>  $intent
 * @return TestResponse<Response>
 */
function submitPrecisionCorrection(CashRegisterShift $shift, array $intent): TestResponse
{
    return post(route('shifts.corrections.store', $shift), $intent + [
        'request_id' => (string) Str::uuid(), 'mode' => 'open', 'action' => 'replace',
        'movement_id' => null, 'previous_id' => null, 'reason' => 'Checked original cash documentation',
    ], ['Referer' => route('shifts.show', $shift)]);
}

/** @return array<string, mixed> */
function precisionCorrectionState(CashRegisterShift $shift): array
{
    return Arr::only(precisionCorrectionDetail($shift)->json('props'), ['shift', 'corrections', 'reconciliation', 'comparison']);
}

beforeEach(function () {
    $this->withoutVite();
    $this->register = CashRegister::factory()->for(Store::factory()->create(['status' => 'active']))->create();
    $this->cashier = User::factory()->create()->givePermissionTo(Grant::SHIFTS_VIEW, Grant::SHIFTS_OPEN,
        Grant::SHIFTS_MANAGE, Grant::SHIFTS_CLOSE, Grant::CASH_MOVEMENTS_CREATE, Grant::POS_ACCESS);
    $this->cashier->stores()->attach($this->register->store);
    $this->actingAs($this->cashier);
});

it('enforces the configured significant fractional digits for new openings and movements', function (bool $pos, string $precision, string $accepted, string $rejected, string $saved, string $expected) {
    Setting::factory()->create(['key' => 'decimal_precision', 'value' => $precision, 'group' => 'finance']);
    $registerKey = $pos ? 'register_id' : 'cash_register_id';
    $open = route($pos ? 'api.v1.pos.session.shift.open' : 'shifts.open');
    $payload = [$registerKey => $this->register->id];
    if ($pos) {
        $this->actingAs($this->cashier, 'sanctum')->postJson($open, $payload + ['opening_balance' => $rejected])->assertUnprocessable();
        $this->getJson(route('api.v1.pos.session'))->assertOk()->assertJsonPath('shift', null);
    } else {
        $this->from(route('shifts'))->post($open, $payload + ['opening_balance' => $rejected])
            ->assertRedirect(route('shifts'))->assertSessionHasErrors();
        expect($this->register->currentShift()->exists())->toBeFalse();
    }
    expect(CashRegisterShift::query()->count())->toBe(0);

    if ($pos) {
        $this->postJson($open, $payload + ['opening_balance' => $accepted])->assertCreated()
            ->assertJsonPath('shift.exact.opening_balance', $saved);
        $this->actingAs($this->cashier, 'web');
    } else {
        $this->post($open, $payload + ['opening_balance' => $accepted])->assertRedirect(route('shifts'))->assertSessionHasNoErrors();
    }
    $shift = $this->register->currentShift()->sole();
    precisionCorrectionDetail($shift)->assertJsonPath('props.shift.exact.opening_balance', $saved)
        ->assertJsonPath('props.reconciliation.exact.expected_closing', $saved)->assertJsonCount(0, 'props.shift.movements');
    $before = precisionCorrectionState($shift);
    $move = $pos ? route('api.v1.pos.session.shift.movements.store') : route('shifts.movements.store', $shift);
    $movement = ['type' => 'cash_in', 'reason' => 'Physical drawer top-up'];
    if ($pos) {
        $this->actingAs($this->cashier, 'sanctum')->postJson($move, $movement + ['amount' => $rejected])->assertUnprocessable();
        $this->actingAs($this->cashier, 'web');
    } else {
        $this->from(route('shifts.show', $shift))->post($move, $movement + ['amount' => $rejected])
            ->assertRedirect(route('shifts.show', $shift))->assertSessionHasErrors();
    }
    expect(precisionCorrectionState($shift))->toBe($before);

    if ($pos) {
        $this->actingAs($this->cashier, 'sanctum')->postJson($move, $movement + ['amount' => $accepted])->assertCreated();
        $this->getJson(route('api.v1.pos.session.shift.closing-summary'))->assertOk()
            ->assertJsonPath('data.exact.cash_in', $saved)->assertJsonPath('data.exact.expected_closing', $expected);
        $this->actingAs($this->cashier, 'web');
    } else {
        $this->post($move, $movement + ['amount' => $accepted])->assertRedirect(route('shifts.show', $shift))->assertSessionHasNoErrors();
    }
    precisionCorrectionDetail($shift)->assertJsonCount(1, 'props.shift.movements')->assertJsonPath('props.shift.movements.0.amount', $saved)
        ->assertJsonPath('props.reconciliation.exact.cash_in', $saved)->assertJsonPath('props.reconciliation.exact.expected_closing', $expected);
})->with(['administration' => [false], 'POS' => [true]])->with([
    'precision 0' => ['0', '20.00', '20.1', '20.00', '40.00'],
    'precision 2' => ['2', '20.120', '20.125', '20.12', '40.24'],
    'precision 6' => ['6', '20.000001', '20.0000001', '20.000001', '40.000002'],
]);

it('uses independent opening and POS movement precision through a closed correction chain', function () {
    Setting::factory()->create(['key' => 'decimal_precision', 'value' => '2', 'group' => 'finance']);
    $this->post(route('shifts.open'), ['cash_register_id' => $this->register->id, 'opening_balance' => '30.00'])
        ->assertRedirect(route('shifts'))->assertSessionHasNoErrors();
    $shift = $this->register->currentShift()->sole();
    Setting::set('decimal_precision', '3');
    $this->actingAs($this->cashier, 'sanctum')->postJson(route('api.v1.pos.session.shift.movements.store'), [
        'type' => 'cash_out', 'amount' => '20.125', 'reason' => 'Physical cash removed',
    ])->assertCreated();
    $this->actingAs($this->cashier, 'web');
    $before = precisionCorrectionState($shift);
    $movement = $before['shift']['movements'][0]['id'];
    expect($before['reconciliation']['exact']['expected_closing'])->toBe('9.875');
    Setting::set('decimal_precision', '2');
    expect(precisionCorrectionDetail($shift)->json('props.reconciliation.exact'))->toBe($before['reconciliation']['exact']);
    $before = precisionCorrectionState($shift);
    submitPrecisionCorrection($shift, ['amount' => '30.125'])->assertRedirect(route('shifts.show', $shift))->assertSessionHasErrors();
    expect(precisionCorrectionState($shift))->toBe($before);

    submitPrecisionCorrection($shift, ['movement_id' => $movement, 'amount' => '20.126', 'type' => 'cash_out'])
        ->assertRedirect(route('shifts.show', $shift))->assertSessionHasNoErrors();
    $review = precisionCorrectionDetail($shift)->assertJsonPath('props.shift.movements.0.amount', '20.125')
        ->assertJsonPath('props.corrections.0.original_precision', 3)
        ->assertJsonPath('props.reconciliation.exact.expected_closing', '9.874');
    $this->patch(route('shifts.close', $shift), [
        'review_token' => $review->json('props.reconciliation.review_token'), 'closing_balance' => '9.874',
    ])->assertRedirect(route('shifts'))->assertSessionHasNoErrors();
    $closed = precisionCorrectionState($shift);
    $this->getJson(route('api.v1.pos.session'))->assertOk()->assertJsonPath('shift', null);
    submitPrecisionCorrection($shift, [
        'mode' => 'historical', 'movement_id' => $movement, 'amount' => '20.127', 'type' => 'cash_out',
        'previous_id' => $closed['corrections'][0]['id'], 'reason' => 'Later documentary clarification',
    ])->assertRedirect(route('shifts.show', $shift))->assertSessionHasNoErrors();
    precisionCorrectionDetail($shift)->assertJsonPath('props.shift.status', 'closed')
        ->assertJsonPath('props.shift.exact', $closed['shift']['exact'])
        ->assertJsonCount(1, 'props.shift.movements')->assertJsonPath('props.shift.movements.0.amount', '20.125')
        ->assertJsonPath('props.reconciliation.exact', $closed['reconciliation']['exact'])
        ->assertJsonPath('props.corrections.1.original_precision', 3)
        ->assertJsonPath('props.comparison', ['expected_closing' => '9.873', 'difference' => '0.001']);
});

it('does not accept three digits for two-digit evidence after settings change', function () {
    Setting::factory()->create(['key' => 'decimal_precision', 'value' => '2', 'group' => 'finance']);
    $this->post(route('shifts.open'), ['cash_register_id' => $this->register->id, 'opening_balance' => '30.00'])
        ->assertRedirect(route('shifts'))->assertSessionHasNoErrors();
    $shift = $this->register->currentShift()->sole();
    $this->post(route('shifts.movements.store', $shift), ['amount' => '20.00', 'type' => 'cash_out', 'reason' => 'Original exit'])
        ->assertRedirect(route('shifts.show', $shift))->assertSessionHasNoErrors();
    $review = precisionCorrectionDetail($shift);
    $this->patch(route('shifts.close', $shift), [
        'closing_balance' => '10.00', 'review_token' => $review->json('props.reconciliation.review_token'),
    ])->assertRedirect(route('shifts'))->assertSessionHasNoErrors();
    Setting::set('decimal_precision', '3');
    $before = precisionCorrectionState($shift);
    submitPrecisionCorrection($shift, [
        'mode' => 'historical', 'movement_id' => $before['shift']['movements'][0]['id'], 'amount' => '20.125', 'type' => 'cash_out',
    ])->assertRedirect(route('shifts.show', $shift))->assertSessionHasErrors();
    expect(precisionCorrectionState($shift))->toBe($before);

    submitPrecisionCorrection($shift, [
        'mode' => 'historical', 'movement_id' => $before['shift']['movements'][0]['id'], 'amount' => '19.00', 'type' => 'cash_out',
    ])->assertRedirect(route('shifts.show', $shift))->assertSessionHasNoErrors();
    precisionCorrectionDetail($shift)->assertJsonPath('props.shift.status', 'closed')
        ->assertJsonPath('props.shift.exact', $before['shift']['exact'])
        ->assertJsonPath('props.reconciliation.exact', $before['reconciliation']['exact'])
        ->assertJsonPath('props.comparison', ['expected_closing' => '11.00', 'difference' => '-1.00']);
    $this->getJson(route('api.v1.pos.session'))->assertOk()->assertJsonPath('shift', null);
});

it('requires documentary precision for a legacy edit but permits independent work and never invents a comparison', function () {
    Setting::factory()->create(['key' => 'decimal_precision', 'value' => '3', 'group' => 'finance']);
    $old = CashRegisterShift::factory()->for($this->register, 'register')->create([
        'user_id' => $this->cashier->id, 'opening_balance' => '20.00', 'status' => 'closed',
        'opened_at' => now()->subMonths(8), 'closed_at' => now()->subMonths(8)->addHours(6),
        'expected_closing' => '100.00', 'closing_balance' => '105.00', 'difference' => '5.00',
    ]);
    $before = precisionCorrectionState($old);
    $base = ['mode' => 'historical', 'amount' => '20.125'];
    foreach ([$base, $base + ['original_precision' => 3]] as $incomplete) {
        submitPrecisionCorrection($old, $incomplete)->assertRedirect(route('shifts.show', $old))->assertSessionHasErrors();
        expect(precisionCorrectionState($old))->toBe($before);
    }
    $this->post(route('shifts.open'), ['cash_register_id' => $this->register->id, 'opening_balance' => '30.00'])
        ->assertRedirect(route('shifts'))->assertSessionHasNoErrors();
    $today = $this->register->currentShift()->sole();
    $todayBefore = precisionCorrectionState($today);
    $evidence = 'Register ledger page 12, signed precision record';
    submitPrecisionCorrection($old, $base + ['original_precision' => 3, 'precision_evidence' => $evidence])
        ->assertRedirect(route('shifts.show', $old))->assertSessionHasNoErrors();
    $page = precisionCorrectionDetail($old)->assertJsonPath('props.shift.exact', $before['shift']['exact'])
        ->assertJsonPath('props.comparison', null)
        ->assertJsonPath('props.corrections.0.original_precision', 3)
        ->assertJsonPath('props.corrections.0.precision_evidence', $evidence);
    submitPrecisionCorrection($old, [
        'mode' => 'historical', 'amount' => '20.126', 'previous_id' => $page->json('props.corrections.0.id'),
    ])->assertRedirect(route('shifts.show', $old))->assertSessionHasNoErrors();
    precisionCorrectionDetail($old)->assertJsonPath('props.shift.exact', $before['shift']['exact'])
        ->assertJsonPath('props.comparison', null)->assertJsonCount(2, 'props.corrections')
        ->assertJsonPath('props.corrections.1.original_precision', 3)
        ->assertJsonPath('props.corrections.1.precision_evidence', $evidence);
    expect(precisionCorrectionState($today))->toBe($todayBefore);
});

it('preserves the frozen missing-receipt warning and breakdown independently of movement precision evidence', function () {
    Setting::factory()->create(['key' => 'decimal_precision', 'value' => '2', 'group' => 'finance']);
    $this->post(route('shifts.open'), ['cash_register_id' => $this->register->id, 'opening_balance' => '30.00'])
        ->assertRedirect(route('shifts'))->assertSessionHasNoErrors();
    $shift = $this->register->currentShift()->sole();
    $movement = CashRegisterMovement::factory()->create([
        'cash_register_shift_id' => $shift->id, 'user_id' => $this->cashier->id, 'type' => 'cash_out', 'amount' => '20.00',
    ]);
    SalesOrderPayment::factory()->create([
        'cash_register_shift_id' => $shift->id, 'payment_method' => 'cash', 'amount' => '10.125', 'received_amount' => null,
    ]);
    $review = precisionCorrectionDetail($shift)->assertJsonPath('props.reconciliation.has_missing_receipt_evidence', true)
        ->assertJsonPath('props.reconciliation.exact.cash_sales', '10.125')
        ->assertJsonPath('props.reconciliation.exact.expected_closing', '20.125');
    $this->patch(route('shifts.close', $shift), [
        'closing_balance' => '20.125', 'review_token' => $review->json('props.reconciliation.review_token'),
    ])->assertRedirect(route('shifts'))->assertSessionHasNoErrors();
    $before = precisionCorrectionState($shift);
    Setting::set('decimal_precision', '3');
    submitPrecisionCorrection($shift, [
        'mode' => 'historical', 'movement_id' => $movement->id, 'type' => 'cash_out', 'amount' => '19.00',
    ])->assertRedirect(route('shifts.show', $shift))->assertSessionHasNoErrors();
    precisionCorrectionDetail($shift)->assertJsonPath('props.shift.exact', $before['shift']['exact'])
        ->assertJsonPath('props.reconciliation.exact', $before['reconciliation']['exact'])
        ->assertJsonPath('props.reconciliation.has_missing_receipt_evidence', true)
        ->assertJsonPath('props.corrections.0.original_precision', null);
});
