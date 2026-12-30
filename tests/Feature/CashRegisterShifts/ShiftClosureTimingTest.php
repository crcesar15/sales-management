<?php

declare(strict_types=1);

/**
 * @pest-property \App\Models\CashRegister $register
 * @pest-property \App\Models\User $cashier
 */

use App\Enums\PermissionsEnum as Grant;
use App\Http\Middleware\HandleInertiaRequests;
use App\Models\CashRegister;
use App\Models\CashRegisterShift;
use App\Models\Setting;
use App\Models\Store;
use App\Models\User;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;

beforeEach(function () {
    $this->withoutVite();
    $this->travelTo(Carbon::parse('2026-06-09 02:00:00', 'UTC'));
    Setting::factory()->create(['key' => 'timezone', 'value' => 'America/La_Paz', 'group' => 'general']);
    $this->register = CashRegister::factory()->for(Store::factory()->create(['status' => 'active']))->create();
    $this->cashier = User::factory()->create()->givePermissionTo(Grant::SHIFTS_VIEW, Grant::SHIFTS_OPEN, Grant::SHIFTS_CLOSE);
    $this->cashier->stores()->attach($this->register->store_id);
});

it('records the actual closure timing without bypassing close guards', function (bool $pos, string $confirmationUtc, ?bool $priorExceptional, string $timing, bool $exceptional = false) {
    $cashier = $this->cashier;
    if ($pos) {
        $cashier->givePermissionTo(Grant::POS_ACCESS);
        if ($exceptional) {
            $cashier->givePermissionTo(Grant::SHIFTS_MANAGE);
        }
    }
    $guard = $pos ? 'sanctum' : 'web';
    $this->actingAs($cashier, $guard);
    $opening = now()->toISOString();
    $legacy = $timing === 'unknown';
    $date = $legacy ? null : '2026-06-08';
    $zone = $legacy ? null : 'America/La_Paz';
    $headers = ['X-Inertia' => 'true', 'X-Inertia-Version' => (string) app(HandleInertiaRequests::class)->version(request())];

    if ($legacy) {
        $originalEvidence = ['business_date' => null, 'business_timezone' => null];
        $history = CashRegisterShift::factory()->for($this->register, 'register')->create($originalEvidence + [
            'user_id' => $cashier->id, 'status' => 'closed', 'opening_balance' => '100.00',
            'opened_at' => now()->subDays(2), 'closed_at' => now()->subDay(),
            'closing_balance' => '99.90', 'expected_closing' => '100.00', 'difference' => '-0.10',
        ]);
        $readHistory = fn () => $this->get(route('shifts.show', $history), $headers)->assertOk()
            ->assertJsonPath('props.shift.business_date', null)
            ->assertJsonPath('props.shift.business_timezone', null)
            ->assertJsonPath('props.shift.closure_timing', 'unknown')
            ->assertJsonPath('props.shift.closed_at', '2026-06-08T02:00:00.000000Z')
            ->assertJsonPath('props.shift.exact.difference', '-0.10')->json('props.shift');
        $beforeHistory = $readHistory();
        $shiftId = CashRegisterShift::factory()->for($this->register, 'register')->create($originalEvidence + [
            'user_id' => $cashier->id, 'opened_at' => now(), 'opening_balance' => '100.00',
        ])->id;
    } elseif ($pos) {
        $shiftId = $this->postJson(route('api.v1.pos.session.shift.open'), [
            'register_id' => $this->register->id, 'opening_balance' => '100.00',
        ])->assertCreated()->assertJsonPath('shift.business_date', $date)
            ->assertJsonPath('shift.business_timezone', $zone)->json('shift.id');
    } else {
        $this->post(route('shifts.open'), [
            'cash_register_id' => $this->register->id, 'opening_balance' => '100.00',
        ])->assertRedirect(route('shifts'))->assertSessionHasNoErrors();
        $shiftId = $this->get(route('shifts.current-close'), $headers)->assertOk()->json('props.shift.id');
    }

    expect($shiftId)->toBeInt();
    $show = route('shifts.show', $shiftId);
    $detail = fn () => $this->get($show, $headers)->assertOk();
    $session = fn () => $this->getJson(route('api.v1.pos.session'))->assertOk();
    $detail()->assertJsonPath('props.shift.status', 'open')->assertJsonPath('props.shift.opened_at', $opening)
        ->assertJsonPath('props.shift.business_date', $date)->assertJsonPath('props.shift.business_timezone', $zone)
        ->assertJsonMissingPath('props.reconciliation.expected_closing');
    if ($pos) {
        $session()->assertJsonPath('shift.id', $shiftId)->assertJsonPath('shift.exact.expected_closing', null);
    }

    $closer = $cashier;
    if (! $pos && $exceptional) {
        $closer = User::factory()->create()->givePermissionTo(Grant::SHIFTS_VIEW, Grant::SHIFTS_VIEW_ALL, Grant::SHIFTS_MANAGE);
        $closer->stores()->attach($this->register->store_id);
    }
    $exact = ['closing_balance' => '100.00', 'expected_closing' => '100.00', 'difference' => '0.00'];
    $summary = $pos ? route('api.v1.pos.session.shift.closing-summary') : route('shifts.closing-summary', $shiftId);
    $review = function (bool $force, string $reviewTiming, array $amounts) use ($summary, $date, $zone): string {
        $response = $this->postJson($summary, ['closing_balance' => $amounts['closing_balance'], 'exceptional' => $force])->assertOk()
            ->assertJsonPath('data.business_date', $date)->assertJsonPath('data.business_timezone', $zone)
            ->assertJsonPath('data.closure_timing', $reviewTiming);
        expect(Arr::only($response->json('data.exact'), array_keys($amounts)))->toEqual($amounts);
        $token = $response->json('data.review_token');
        expect($token)->toBeString()->not->toBeEmpty();

        return $token;
    };
    $confirm = function (bool $force, string $token, ?string $reason = null, string $count = '100.00') use ($pos, $shiftId) {
        $payload = ['closing_balance' => $count, 'review_token' => $token, 'discrepancy_reason' => $reason];

        return $pos
            ? $this->patchJson(route('api.v1.pos.session.shift.close'), $payload + ['exceptional' => $force])
            : $this->patchJson(route($force ? 'shifts.force-close' : 'shifts.close', $shiftId), $payload, ['Prefer' => 'return=representation']);
    };
    $readState = fn () => [
        Arr::only($detail()->json('props'), ['shift', 'reconciliation', 'corrections', 'comparison']),
        $pos ? $session()->json() : null,
    ];
    $reject = function (bool $force, string $token, ?string $reason, string $message, string $count = '100.00') use ($confirm, $readState): void {
        $before = $readState();
        $confirm($force, $token, $reason, $count)->assertUnprocessable()->assertExactJson(['message' => $message]);
        expect($readState())->toBe($before);
    };
    $reason = $legacy ? 'Original day is unavailable; drawer recounted.' : 'Delay after midnight; drawer recounted.';

    if ($priorExceptional !== null) {
        $this->travelTo(Carbon::parse('2026-06-09 03:59:45', 'UTC'));
        $this->actingAs($priorExceptional ? $closer : $cashier, $guard);
        $priorToken = $review($priorExceptional, 'on_time', $exact);
    }
    $instant = Carbon::parse("2026-06-09 $confirmationUtc", 'UTC');
    $this->travelTo($instant);
    if ($priorExceptional !== null) {
        $reject($priorExceptional, $priorToken, $priorExceptional ? $reason : null,
            'The cash breakdown changed or has not been reviewed. Refresh it and confirm the close again.');
    }
    if ($legacy) {
        $this->actingAs($cashier, $guard);
        $reject(false, $review(false, $timing, $exact), $reason, 'Ordinary closure requires a known opening business day.');
    }

    $this->actingAs($closer, $guard);
    if ($timing === 'late' && ! $exceptional) {
        $short = ['closing_balance' => '99.90', 'difference' => '-0.10'] + $exact;
        $shortToken = $review(false, $timing, $short);
        $reject(false, $shortToken, null, 'Ordinary closure requires the counted cash to match the expected closing.', '99.90');
        $before = $readState();
        $confirm(true, $shortToken, $reason, '99.90')->assertForbidden()->assertJsonMissingPaths(['data', 'shift']);
        expect($readState())->toBe($before);
    }
    $token = $review($exceptional, $timing, $exact);
    if ($exceptional) {
        $reject(true, $token, " \t ", 'A reason is required for exceptional closure.');
    }
    $prefix = $pos ? 'shift' : 'data';
    $cashierIdentity = ['id' => $cashier->id, 'full_name' => $cashier->full_name];
    $closerIdentity = ['id' => $closer->id, 'full_name' => $closer->full_name];
    $status = $exceptional ? 'forced_close' : 'closed';
    $result = $confirm($exceptional, $token, $exceptional ? $reason : null)->assertOk()
        ->assertJsonPath("$prefix.id", $shiftId)->assertJsonPath("$prefix.status", $status)
        ->assertJsonPath("$prefix.business_date", $date)->assertJsonPath("$prefix.business_timezone", $zone)
        ->assertJsonPath("$prefix.closure_timing", $timing)->assertJsonPath("$prefix.closed_at", $instant->toISOString())
        ->assertJsonPath("$prefix.user", $cashierIdentity)->assertJsonPath("$prefix.closed_by", $closerIdentity);
    expect(Arr::only($result->json("$prefix.exact"), array_keys($exact)))->toEqual($exact);

    $detail()->assertJsonPath('props.shift.user_id', $cashier->id)->assertJsonPath('props.shift.user', $cashierIdentity)
        ->assertJsonPath('props.shift.closed_by', $closerIdentity)->assertJsonPath('props.shift.status', $status)
        ->assertJsonPath('props.shift.opened_at', $opening)->assertJsonPath('props.shift.closed_at', $instant->toISOString())
        ->assertJsonPath('props.shift.business_date', $date)->assertJsonPath('props.shift.business_timezone', $zone)
        ->assertJsonPath('props.shift.closure_timing', $timing)
        ->assertJsonPath('props.shift.discrepancy_reason', $exceptional ? $reason : null);
    if ($pos) {
        $session()->assertExactJson(['store' => null, 'register' => null, 'shift' => null]);
    }
    if ($legacy) {
        expect($readHistory())->toBe($beforeHistory);
    }
})->with(['Web' => [false], 'POS' => [true]])->with([
    'Monday 23:59 ordinary' => ['03:59:45', null, 'on_time'],
    'Tuesday 00:15 ordinary after stale pre-midnight review' => ['04:15:17', false, 'late'],
    'Tuesday 00:15 exceptional after stale pre-midnight review' => ['04:15:17', true, 'late', true],
    'unknown legacy opening day' => ['04:15:17', null, 'unknown', true],
]);
