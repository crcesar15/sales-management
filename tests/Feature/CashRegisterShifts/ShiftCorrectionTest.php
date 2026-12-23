<?php

declare(strict_types=1);

/**
 * @pest-property \App\Models\CashRegister $register
 * @pest-property \App\Models\User $cashier
 * @pest-property \App\Models\CashRegisterShift $shift
 */

use App\Enums\PermissionsEnum as Grant;
use App\Http\Middleware\HandleInertiaRequests;
use App\Models\CashRegister;
use App\Models\CashRegisterMovement;
use App\Models\CashRegisterShift;
use App\Models\SalesOrder;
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

function correctionViewer(Store $store, Grant ...$grants): User
{
    $actor = User::factory()->create()->givePermissionTo($grants);
    $actor->stores()->attach($store);

    return $actor;
}

/** @return array<string, string> */
function correctionInertia(): array
{
    return ['X-Inertia' => 'true', 'X-Inertia-Version' => (string) app(HandleInertiaRequests::class)->version(request())];
}

/** @return TestResponse<Response> */
function correctionDetail(CashRegisterShift $shift): TestResponse
{
    return get(route('shifts.show', $shift), correctionInertia())->assertOk();
}

/**
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function correctionIntent(array $overrides = []): array
{
    return $overrides + [
        'request_id' => (string) Str::uuid(), 'mode' => 'open', 'movement_id' => null,
        'previous_id' => null, 'action' => 'replace', 'amount' => '30.00', 'reason' => 'Signed cash evidence',
    ];
}

/**
 * @param  array<string, mixed>  $intent
 * @return TestResponse<Response>
 */
function submitCorrection(CashRegisterShift $shift, array $intent): TestResponse
{
    return post(route('shifts.corrections.store', $shift), $intent, ['Referer' => route('shifts.show', $shift)]);
}

/** @return array<string, mixed> */
function correctionProtectedState(CashRegisterShift $shift): array
{
    return Arr::only(correctionDetail($shift)->json('props'), ['shift', 'reconciliation', 'corrections', 'comparison']);
}

function recordCorrectionMovement(CashRegisterShift $shift, string $type, string $amount): int
{
    post(route('shifts.movements.store', $shift), ['type' => $type, 'amount' => $amount, 'reason' => 'Original drawer entry'])
        ->assertRedirect(route('shifts.show', $shift))->assertSessionHasNoErrors();

    return correctionDetail($shift)->json('props.shift.movements.0.id');
}

beforeEach(function () {
    $this->withoutVite();
    Setting::factory()->create(['key' => 'decimal_precision', 'value' => '2', 'group' => 'finance']);
    $this->register = CashRegister::factory()->for(Store::factory()->create(['status' => 'active']))->create();
    $this->cashier = correctionViewer($this->register->store, Grant::SHIFTS_VIEW, Grant::SHIFTS_MANAGE,
        Grant::SHIFTS_OPEN, Grant::SHIFTS_CLOSE, Grant::CASH_MOVEMENTS_CREATE, Grant::POS_ACCESS);
    $this->actingAs($this->cashier)->post(route('shifts.open'), [
        'cash_register_id' => $this->register->id, 'opening_balance' => '300.00',
    ])->assertRedirect(route('shifts'))->assertSessionHasNoErrors();
    $this->shift = $this->register->currentShift()->sole();
});

it('corrects the opening without recording a cash out and shows the result to administration and POS', function () {
    $shift = $this->shift;
    $intent = correctionIntent();
    submitCorrection($shift, $intent)->assertRedirect(route('shifts.show', $shift))->assertSessionHasNoErrors();
    correctionDetail($shift)->assertJsonPath('props.shift.exact.opening_balance', '300.00')
        ->assertJsonPath('props.shift.cash_register_id', $this->register->id)
        ->assertJsonPath('props.shift.user_id', $this->cashier->id)
        ->assertJsonCount(0, 'props.shift.movements')
        ->assertJsonCount(1, 'props.corrections')
        ->assertJsonPath('props.corrections.0.movement_id', null)
        ->assertJsonPath('props.corrections.0.previous_id', null)
        ->assertJsonPath('props.corrections.0.amount', '30.00')
        ->assertJsonPath('props.corrections.0.action', 'replace')
        ->assertJsonPath('props.corrections.0.mode', 'open')
        ->assertJsonPath('props.corrections.0.actor.id', $this->cashier->id)
        ->assertJsonPath('props.corrections.0.reason', $intent['reason']);
    $this->get(route('home'), correctionInertia())->assertOk()
        ->assertJsonPath('props.dashboard.shifts.open.0.id', $shift->id)
        ->assertJsonPath('props.dashboard.shifts.open.0.exact.expected_cash', '30');
    reviewShiftCount($shift, '30.00')->assertJsonPath('data.exact.opening_balance', '30.00')
        ->assertJsonPath('data.exact.expected_closing', '30.00');
    $this->actingAs($this->cashier, 'sanctum');
    reviewShiftCount($shift, '30.00', pos: true)->assertJsonPath('data.exact.expected_closing', '30.00');
});

it('keeps the original exit and its ordered correction chain across authorized actors', function () {
    $shift = $this->shift;
    $movement = recordCorrectionMovement($shift, 'cash_out', '200.00');
    reviewShiftCount($shift, '100.00')->assertJsonPath('data.exact.expected_closing', '100.00');
    $first = correctionIntent(['movement_id' => $movement, 'type' => 'cash_out', 'amount' => '20.00', 'reason' => 'Counted again']);
    submitCorrection($shift, $first)->assertRedirect(route('shifts.show', $shift))->assertSessionHasNoErrors();
    reviewShiftCount($shift, '280.00')->assertJsonPath('data.exact.expected_closing', '280.00');
    $firstId = correctionDetail($shift)->json('props.corrections.0.id');

    $peer = correctionViewer($this->register->store, Grant::SHIFTS_VIEW, Grant::SHIFTS_VIEW_ALL, Grant::SHIFTS_MANAGE, Grant::CASH_MOVEMENTS_CREATE);
    $this->actingAs($peer);
    $second = correctionIntent(['movement_id' => $movement, 'previous_id' => $firstId, 'type' => 'cash_out', 'amount' => '25.00', 'reason' => 'Receipt located']);
    submitCorrection($shift, $second)->assertRedirect(route('shifts.show', $shift))->assertSessionHasNoErrors();
    reviewShiftCount($shift, '275.00', exceptional: true)->assertJsonPath('data.exact.cash_out', '25.00')
        ->assertJsonPath('data.exact.expected_closing', '275.00');
    $this->cashier->delete();
    $peer->delete();
    $reader = correctionViewer($this->register->store, Grant::SHIFTS_VIEW, Grant::SHIFTS_VIEW_ALL);
    $this->actingAs($reader);
    $page = correctionDetail($shift)->assertJsonPath('props.shift.user.full_name', $this->cashier->full_name)
        ->assertJsonCount(1, 'props.shift.movements')
        ->assertJsonPath('props.shift.movements.0.id', $movement)
        ->assertJsonPath('props.shift.movements.0.amount', '200.00')
        ->assertJsonPath('props.shift.movements.0.user.full_name', $this->cashier->full_name)
        ->assertJsonCount(2, 'props.corrections')
        ->assertJsonPath('props.corrections.0.id', $firstId)
        ->assertJsonPath('props.corrections.0.movement_id', $movement)
        ->assertJsonPath('props.corrections.0.amount', '20.00')
        ->assertJsonPath('props.corrections.0.actor.full_name', $this->cashier->full_name)
        ->assertJsonPath('props.corrections.0.reason', $first['reason'])
        ->assertJsonPath('props.corrections.1.movement_id', $movement)
        ->assertJsonPath('props.corrections.1.previous_id', $firstId)
        ->assertJsonPath('props.corrections.1.amount', '25.00')
        ->assertJsonPath('props.corrections.1.actor.id', $peer->id)
        ->assertJsonPath('props.corrections.1.actor.full_name', $peer->full_name)
        ->assertJsonPath('props.corrections.1.reason', $second['reason']);
    expect($page->json('props.corrections.1.created_at'))->toBeString()->not->toBeEmpty();
});

it('annuls a nonexistent exit and links a rectification without restoring the original', function () {
    $shift = $this->shift;
    $movement = recordCorrectionMovement($shift, 'cash_out', '200.00');
    submitCorrection($shift, correctionIntent(['movement_id' => $movement, 'action' => 'annul', 'amount' => null]))
        ->assertRedirect(route('shifts.show', $shift))->assertSessionHasNoErrors();
    $annulled = correctionDetail($shift)->assertJsonPath('props.corrections.0.action', 'annul')
        ->assertJsonPath('props.corrections.0.amount', null);
    reviewShiftCount($shift, '300.00')->assertJsonPath('data.exact.cash_out', '0.00')
        ->assertJsonPath('data.exact.expected_closing', '300.00');
    $prior = $annulled->json('props.corrections.0.id');

    submitCorrection($shift, correctionIntent(['movement_id' => $movement, 'previous_id' => $prior, 'amount' => '20.00', 'type' => 'cash_out']))
        ->assertRedirect(route('shifts.show', $shift))->assertSessionHasNoErrors();
    correctionDetail($shift)->assertJsonCount(1, 'props.shift.movements')
        ->assertJsonPath('props.shift.movements.0.amount', '200.00')
        ->assertJsonCount(2, 'props.corrections')->assertJsonPath('props.corrections.0.action', 'annul')
        ->assertJsonPath('props.corrections.1.previous_id', $prior);
    reviewShiftCount($shift, '280.00')->assertJsonPath('data.exact.cash_out', '20.00')
        ->assertJsonPath('data.exact.expected_closing', '280.00');
});

it('replaces an entry with an exit atomically and retains expected cash when replacement is rejected', function () {
    $shift = $this->shift;
    $movement = recordCorrectionMovement($shift, 'cash_in', '20.00');
    reviewShiftCount($shift, '320.00')->assertJsonPath('data.exact.expected_closing', '320.00');
    $before = correctionProtectedState($shift);
    $intent = correctionIntent(['movement_id' => $movement, 'type' => 'cash_out', 'amount' => '20.125']);
    submitCorrection($shift, $intent)->assertRedirect(route('shifts.show', $shift))->assertSessionHasErrors();
    expect(correctionProtectedState($shift))->toBe($before);
    reviewShiftCount($shift, '320.00')->assertJsonPath('data.exact.expected_closing', '320.00');

    submitCorrection($shift, correctionIntent(['movement_id' => $movement, 'type' => 'cash_out', 'amount' => '20.00']))
        ->assertRedirect(route('shifts.show', $shift))->assertSessionHasNoErrors();
    correctionDetail($shift)->assertJsonCount(1, 'props.shift.movements')
        ->assertJsonPath('props.shift.movements.0.type', 'cash_in')
        ->assertJsonPath('props.shift.movements.0.amount', '20.00')
        ->assertJsonCount(1, 'props.corrections')->assertJsonPath('props.corrections.0.type', 'cash_out');
    reviewShiftCount($shift, '280.00')->assertJsonPath('data.exact.cash_in', '0.00')
        ->assertJsonPath('data.exact.cash_out', '20.00')
        ->assertJsonPath('data.exact.expected_closing', '280.00');
});

it('clarifies an old opening next to the original close without affecting today or double counting receipts', function () {
    $shift = $this->shift;
    submitCorrection($shift, correctionIntent())->assertRedirect(route('shifts.show', $shift))->assertSessionHasNoErrors();
    $payment = ['cash_register_shift_id' => $shift->id, 'payment_method' => 'cash'];
    SalesOrderPayment::factory()->create($payment + [
        'amount' => '10.125', 'received_amount' => '10.13', 'change_amount' => '9.87', 'settlement_rounding' => '0.005',
    ]);
    SalesOrderPayment::factory()->create($payment + ['amount' => '59.87', 'received_amount' => '59.87']);
    $review = reviewShiftCount($shift, '105.00', exceptional: true)->assertJsonPath('data.exact.cash_sales', '70.00')
        ->assertJsonPath('data.exact.expected_closing', '100.00');
    $this->patch(route('shifts.force-close', $shift), [
        'review_token' => $review->json('data.review_token'),
        'closing_balance' => '105.00', 'discrepancy_reason' => 'Original cash count',
    ])->assertRedirect(route('shifts'))->assertSessionHasNoErrors();
    $closed = correctionProtectedState($shift);
    $this->travel(6)->months();
    $this->post(route('shifts.open'), ['cash_register_id' => $this->register->id, 'opening_balance' => '30.00'])
        ->assertRedirect(route('shifts'))->assertSessionHasNoErrors();
    $today = $this->register->currentShift()->sole();
    $todayBefore = correctionProtectedState($today);
    submitCorrection($shift, correctionIntent(['mode' => 'historical', 'amount' => '35.00', 'previous_id' => $closed['corrections'][0]['id']]))
        ->assertRedirect(route('shifts.show', $shift))->assertSessionHasNoErrors();

    correctionDetail($shift)->assertJsonPath('props.shift.status', 'forced_close')
        ->assertJsonPath('props.shift.exact.expected_closing', '100.00')
        ->assertJsonPath('props.shift.exact.closing_balance', '105.00')
        ->assertJsonPath('props.shift.exact.difference', '5.00')
        ->assertJsonPath('props.shift.closed_at', $closed['shift']['closed_at'])
        ->assertJsonPath('props.shift.discrepancy_reason', 'Original cash count')
        ->assertJsonPath('props.reconciliation.exact', $closed['reconciliation']['exact'])
        ->assertJsonPath('props.comparison', ['expected_closing' => '105.00', 'difference' => '0.00']);
    expect(correctionProtectedState($today))->toBe($todayBefore);
});

it('rejects unscoped and unauthorized corrections even with operational grants', function () {
    $shift = $this->shift;
    $movement = recordCorrectionMovement($shift, 'cash_out', '20.00');
    $before = correctionProtectedState($shift);
    $intent = correctionIntent(['movement_id' => $movement, 'type' => 'cash_out', 'amount' => '19.00']);
    submitCorrection($shift, array_diff_key($intent, ['reason' => true]))
        ->assertRedirect(route('shifts.show', $shift))->assertSessionHasErrors('reason');
    $other = CashRegisterShift::factory()->for($this->register, 'register')->create([
        'user_id' => $this->cashier->id, 'status' => 'closed', 'opened_at' => now()->subDays(2), 'closed_at' => now()->subDay(),
    ]);
    $otherMovement = CashRegisterMovement::factory()->create(['cash_register_shift_id' => $other->id]);
    $otherBefore = correctionProtectedState($other);
    submitCorrection($shift, ['movement_id' => $otherMovement->id] + $intent)
        ->assertRedirect(route('shifts.show', $shift))->assertSessionHasErrors();
    expect(correctionProtectedState($other))->toBe($otherBefore);

    $this->cashier->revokePermissionTo(Grant::SHIFTS_MANAGE);
    submitCorrection($shift, $intent)->assertForbidden(); // Own movement and contextual close grants are insufficient.
    $this->cashier->givePermissionTo(Grant::SHIFTS_MANAGE)->revokePermissionTo(Grant::CASH_MOVEMENTS_CREATE);
    submitCorrection($shift, $intent)->assertForbidden();
    $this->cashier->givePermissionTo(Grant::CASH_MOVEMENTS_CREATE);
    $peer = correctionViewer($this->register->store, Grant::SHIFTS_VIEW, Grant::SHIFTS_MANAGE, Grant::CASH_MOVEMENTS_CREATE);
    $this->actingAs($peer)->getJson(route('shifts.show', $shift))->assertForbidden();
    submitCorrection($shift, correctionIntent())->assertForbidden();
    $peer->givePermissionTo(Grant::SHIFTS_VIEW_ALL)->stores()->detach($this->register->store);
    $this->getJson(route('shifts.show', $shift))->assertForbidden();
    submitCorrection($shift, correctionIntent())->assertForbidden();
    $this->actingAs($this->cashier);
    expect(correctionProtectedState($shift))->toBe($before);
});

it('does not expose corrected cash or correction history through unrelated authorized reads', function () {
    $shift = $this->shift;
    $intent = correctionIntent(['reason' => 'Confidential synthetic correction evidence']);
    submitCorrection($shift, $intent)->assertRedirect(route('shifts.show', $shift))->assertSessionHasNoErrors();
    $viewer = correctionViewer($this->register->store, Grant::CASH_REGISTERS_VIEW, Grant::SALES_VIEW, Grant::SHIFTS_VIEW);
    $order = SalesOrder::factory()->create([
        'user_id' => $viewer->id, 'store_id' => $this->register->store_id, 'cash_register_shift_id' => $shift->id,
        'status' => 'completed', 'payment_status' => 'paid',
    ]);
    $this->actingAs($viewer)->getJson(route('shifts.show', $shift))->assertForbidden();
    $register = $this->get(route('cash-registers'), correctionInertia())->assertOk()
        ->assertDontSee($intent['reason'])->json('props.registers.data.0');
    $occupancy = $register['current_shift'] ?? $register['currentShift'] ?? [];
    expect(array_intersect(['exact', 'has_missing_receipt_evidence', 'corrections', 'opening_balance', 'expected_closing'], array_keys($occupancy)))->toBeEmpty();
    $this->get(route('sales-orders.show', $order), correctionInertia())->assertOk()
        ->assertJsonPath('props.order.id', $order->id)->assertJsonPath('props.order.cash_register_shift', null)->assertDontSee($intent['reason']);
    $this->get(route('home'), correctionInertia())->assertOk()
        ->assertJsonPath('props.dashboard.shifts.open_count', 0)->assertJsonCount(0, 'props.dashboard.shifts.open')
        ->assertDontSee($intent['reason']);
});

it('rejects a stale or missing review after a net-zero correction and freezes the refreshed close', function (string $channel, string $status) {
    $shift = $this->shift;
    $movement = recordCorrectionMovement($shift, 'cash_out', '20.00');
    $pos = $channel === 'POS';
    $exceptional = $channel === 'shifts.force-close';
    $count = ['closing_balance' => '280.00'];
    if ($exceptional) {
        $count['discrepancy_reason'] = 'Cashier unavailable; drawer recounted.';
    }
    if ($pos) {
        $this->actingAs($this->cashier, 'sanctum');
    }
    $review = reviewShiftCount($shift, $count['closing_balance'], $exceptional, $pos)
        ->assertJsonPath('data.exact.expected_closing', '280.00');
    $token = $review->json('data.review_token');
    expect($token)->toBeString()->not->toBeEmpty();
    $this->actingAs($this->cashier, 'web');
    submitCorrection($shift, correctionIntent(['movement_id' => $movement, 'amount' => '19.00', 'type' => 'cash_out']))
        ->assertRedirect(route('shifts.show', $shift))->assertSessionHasNoErrors();
    submitCorrection($shift, correctionIntent(['amount' => '299.00']))
        ->assertRedirect(route('shifts.show', $shift))->assertSessionHasNoErrors();
    $before = correctionProtectedState($shift);
    $url = $pos ? route('api.v1.pos.session.shift.close') : route($channel, $shift);
    if ($pos) {
        $this->actingAs($this->cashier, 'sanctum');
    }
    $refreshed = reviewShiftCount($shift, $count['closing_balance'], $exceptional, $pos)
        ->assertJsonPath('data.exact.expected_closing', '280.00')
        ->assertJsonPath('data.exact.opening_balance', '299.00')
        ->assertJsonPath('data.exact.cash_out', '19.00');
    expect($refreshed->json('data.review_token'))->toBeString()->not->toBeEmpty()->not->toBe($token);
    foreach ([$count + ['review_token' => $token], $count] as $rejected) {
        if ($pos) {
            $this->actingAs($this->cashier, 'sanctum')->patchJson($url, $rejected)->assertUnprocessable();
            $this->actingAs($this->cashier, 'web');
        } else {
            $this->from(route('shifts.show', $shift))->patch($url, $rejected)
                ->assertRedirect(route('shifts.show', $shift))->assertSessionHasErrors();
        }
        expect(correctionProtectedState($shift))->toBe($before);
    }
    $fresh = $count + ['review_token' => $refreshed->json('data.review_token')];
    if ($pos) {
        $this->actingAs($this->cashier, 'sanctum')->patchJson($url, $fresh)->assertOk();
        $this->actingAs($this->cashier, 'web');
    } else {
        $this->patch($url, $fresh)->assertRedirect(route('shifts'))->assertSessionHasNoErrors();
    }
    $closed = correctionDetail($shift)->assertJsonPath('props.shift.status', $status)
        ->assertJsonPath('props.shift.exact.closing_balance', '280.00')
        ->assertJsonPath('props.reconciliation.exact', Arr::except($refreshed->json('data.exact'), ['closing_balance', 'difference']));
    submitCorrection($shift, correctionIntent([
        'mode' => 'historical', 'movement_id' => $movement, 'previous_id' => $closed->json('props.corrections.0.id'),
        'amount' => '18.00', 'type' => 'cash_out',
    ]))->assertRedirect(route('shifts.show', $shift))->assertSessionHasNoErrors();
    correctionDetail($shift)->assertJsonPath('props.reconciliation.exact', $closed->json('props.reconciliation.exact'))
        ->assertJsonPath('props.comparison.expected_closing', '281.00');
})->with(['normal Web' => ['shifts.close', 'closed'], 'forced Web' => ['shifts.force-close', 'forced_close'], 'normal POS' => ['POS', 'closed']]);

it('replays a committed intent before and after close but rejects competing or stale intents', function () {
    $shift = $this->shift;
    $intent = correctionIntent();
    $conflict = ['amount' => '35.00'] + $intent;
    $competing = correctionIntent(['amount' => '36.00']);
    submitCorrection($shift, $intent)->assertRedirect(route('shifts.show', $shift))->assertSessionHasNoErrors();
    $committed = correctionProtectedState($shift);
    submitCorrection($shift, $intent)->assertRedirect(route('shifts.show', $shift))->assertSessionHasNoErrors();
    foreach ([$conflict, $competing] as $rejected) {
        submitCorrection($shift, $rejected)->assertRedirect(route('shifts.show', $shift))->assertSessionHasErrors('correction');
    }
    expect(correctionProtectedState($shift))->toBe($committed);

    $pending = correctionIntent(['previous_id' => $committed['corrections'][0]['id'], 'amount' => '35.00']);
    $review = reviewShiftCount($shift, '30.00');
    $this->patch(route('shifts.close', $shift), [
        'closing_balance' => '30.00', 'review_token' => $review->json('data.review_token'),
    ])->assertRedirect(route('shifts'))->assertSessionHasNoErrors();
    $closed = correctionProtectedState($shift);
    $this->cashier->revokePermissionTo(Grant::SHIFTS_VIEW);
    submitCorrection($shift, $intent)->assertForbidden();
    $this->cashier->givePermissionTo(Grant::SHIFTS_VIEW);
    submitCorrection($shift, $intent)->assertRedirect(route('shifts.show', $shift))->assertSessionHasNoErrors();
    foreach ([$conflict, $pending] as $rejected) {
        submitCorrection($shift, $rejected)->assertRedirect(route('shifts.show', $shift))->assertSessionHasErrors('correction');
    }
    expect(correctionProtectedState($shift))->toBe($closed);

    submitCorrection($shift, ['request_id' => (string) Str::uuid(), 'mode' => 'historical'] + $pending)
        ->assertRedirect(route('shifts.show', $shift))->assertSessionHasNoErrors();
    correctionDetail($shift)->assertJsonPath('props.shift.status', 'closed')
        ->assertJsonPath('props.reconciliation.exact', $closed['reconciliation']['exact'])
        ->assertJsonCount(2, 'props.corrections')
        ->assertJsonPath('props.corrections.1.mode', 'historical')
        ->assertJsonPath('props.comparison', ['expected_closing' => '35.00', 'difference' => '-5.00']);
});
