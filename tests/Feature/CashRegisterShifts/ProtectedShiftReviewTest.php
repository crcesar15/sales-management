<?php

declare(strict_types=1);

/**
 * @pest-property \App\Models\CashRegisterShift $shift
 * @pest-property \App\Models\User $cashier
 */

use App\Enums\PermissionsEnum as Grant;
use App\Http\Middleware\HandleInertiaRequests;
use App\Models\CashRegister;
use App\Models\CashRegisterMovement;
use App\Models\CashRegisterShift;
use App\Models\SalesOrder;
use App\Models\SalesOrderPayment;
use App\Models\Store;
use App\Models\User;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;
use Inertia\Testing\AssertableInertia as Assert;

/** @return array<string, string> */
function protectedShiftReviewInertiaHeaders(): array
{
    return ['X-Inertia' => 'true', 'X-Inertia-Version' => (string) app(HandleInertiaRequests::class)->version(request())];
}

beforeEach(function () {
    $this->withoutVite();
    $this->travelTo(Carbon::parse('2026-06-08 12:00:00', 'UTC'));
    $register = CashRegister::factory()->for(Store::factory()->create(['status' => 'active']))->create();
    $this->cashier = User::factory()->create()->givePermissionTo(Grant::SHIFTS_VIEW, Grant::SHIFTS_CLOSE);
    $this->cashier->stores()->attach($register->store_id);
    $this->shift = CashRegisterShift::factory()->create([
        'cash_register_id' => $register->id, 'user_id' => $this->cashier->id, 'opening_balance' => '100.00',
    ]);
});

it('does not return expected cash or a review token in the initial closure props', function (bool $pos) {
    if ($pos) {
        $this->cashier->givePermissionTo(Grant::POS_ACCESS);
        $this->actingAs($this->cashier, 'sanctum')->getJson(route('api.v1.pos.session'))->assertOk()
            ->assertJsonPath('shift.id', $this->shift->id)
            ->assertJsonPath('shift.expected_closing', null)
            ->assertJsonPath('shift.exact.expected_closing', null)
            ->assertJsonMissingPaths(['summary', 'review_token', 'shift.review_token']);
    } else {
        $this->actingAs($this->cashier)->get(route('shifts.show', $this->shift))->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('shift.id', $this->shift->id)
                ->where('shift.exact.expected_closing', null)
                ->missing('reconciliation.expected_closing')
                ->missing('reconciliation.exact.expected_closing')
                ->missing('reconciliation.review_token'));
    }
})->with(['Web' => [false], 'POS' => [true]]);

it('only discloses server reconciliation after a valid count and allows a recount without closing', function (bool $pos) {
    if ($pos) {
        $this->cashier->givePermissionTo(Grant::POS_ACCESS);
    }
    $this->actingAs($this->cashier, $pos ? 'sanctum' : 'web');
    $url = $pos ? route('api.v1.pos.session.shift.closing-summary') : '/shifts/' . $this->shift->id . '/closing-summary';
    $before = $this->shift->refresh()->getRawOriginal();
    $this->getJson($url)->assertMethodNotAllowed()->assertJsonMissingPath('data');
    foreach ([[], ['closing_balance' => 0], ['closing_balance' => '-0.000001'], ['closing_balance' => 'not a count']] as $invalid) {
        $this->postJson($url, $invalid + ['exceptional' => false])->assertUnprocessable()
            ->assertJsonValidationErrors('closing_balance')->assertJsonMissingPath('data');
        expect($this->shift->refresh()->getRawOriginal())->toBe($before);
    }
    $this->postJson($url, ['closing_balance' => '0.00'])->assertUnprocessable()
        ->assertJsonValidationErrors('exceptional')->assertJsonMissingPath('data');

    $review = $this->postJson($url, ['closing_balance' => '0.00', 'exceptional' => false, 'expected_closing' => '0.00'])
        ->assertOk()->assertJsonPath('data.expected_closing', 100)
        ->assertJsonPath('data.exact.expected_closing', '100.00')
        ->assertJsonPath('data.exact.closing_balance', '0.00')
        ->assertJsonPath('data.exact.difference', '-100.00');
    $recount = reviewShiftCount($this->shift, '100.00', pos: $pos)
        ->assertJsonPath('data.exact.expected_closing', '100.00')
        ->assertJsonPath('data.exact.closing_balance', '100.00')
        ->assertJsonPath('data.exact.difference', '0.00');
    expect($review->json('data.review_token'))->toBeString()->not->toBeEmpty()
        ->and($recount->json('data.review_token'))->toBeString()->not->toBeEmpty()->not->toBe($review->json('data.review_token'))
        ->and($this->shift->refresh()->getRawOriginal())->toBe($before);
})->with(['Web' => [false], 'POS' => [true]]);

it('rejects POS closing review for a shift replaced by another active shift', function (bool $exceptional) {
    $this->cashier->givePermissionTo(Grant::POS_ACCESS, Grant::SHIFTS_OPEN, Grant::SHIFTS_MANAGE);
    $this->actingAs($this->cashier, 'sanctum');
    $shift = $this->shift;
    $review = reviewShiftCount($shift, '100.00', pos: true)->assertJsonPath('data.exact.expected_closing', '100.00');
    $this->patchJson(route('api.v1.pos.session.shift.close'), [
        'closing_balance' => '100.00',
        'review_token' => $review->json('data.review_token'),
    ])->assertOk()->assertJsonPath('shift.id', $shift->id)->assertJsonPath('shift.status', 'closed');

    $replacementId = $this->postJson(route('api.v1.pos.session.shift.open'), [
        'register_id' => $shift->cash_register_id,
        'opening_balance' => 200,
    ])->assertCreated()->json('shift.id');
    expect($replacementId)->toBeInt()->not->toBe($shift->id);
    $session = route('api.v1.pos.session');
    $before = $this->getJson($session)->assertOk()
        ->assertJsonPath('shift.id', $replacementId)->assertJsonPath('shift.status', 'open')->json('shift');
    $summary = route('api.v1.pos.session.shift.closing-summary');
    $count = ['closing_balance' => '100.00', 'exceptional' => $exceptional];

    $this->postJson($summary, $count + ['shift_id' => $shift->id])->assertUnprocessable()
        ->assertExactJson(['message' => 'The active shift has changed. Reopen the shift before reviewing the close.']);
    expect($this->getJson($session)->assertOk()->json('shift'))->toBe($before);

    $replacementReview = $this->postJson($summary, $count + ['shift_id' => $replacementId])->assertOk()
        ->assertJsonPath('data.exact.expected_closing', '200.00')
        ->assertJsonPath('data.exact.difference', '-100.00');
    expect($replacementReview->json('data.review_token'))->toBeString()->not->toBeEmpty();
})->with(['ordinary' => [false], 'exceptional' => [true]]);

it('rejects unreviewed confirmations and tokens for another count, path or cash composition', function (bool $pos) {
    $this->cashier->givePermissionTo(Grant::SHIFTS_MANAGE);
    if ($pos) {
        $this->cashier->givePermissionTo(Grant::POS_ACCESS);
    }
    $this->actingAs($this->cashier, $pos ? 'sanctum' : 'web');
    $shift = $this->shift;
    $show = route('shifts.show', $shift);
    $close = $pos ? route('api.v1.pos.session.shift.close') : route('shifts.close', $shift);
    $force = $pos ? $close : route('shifts.force-close', $shift);
    $message = 'The cash breakdown changed or has not been reviewed. Refresh it and confirm the close again.';
    $count = ['closing_balance' => '100.00', 'discrepancy_reason' => 'Physical drawer recounted'];
    $reject = function (string $url, array $data) use ($pos, $show, $shift, $message) {
        $before = $shift->refresh()->getRawOriginal();
        $movements = $shift->movements()->count();
        $response = $this->from($show)->patchJson($url, $data);
        $pos ? $response->assertUnprocessable()->assertExactJson(['message' => $message])
            : $response->assertRedirect($show)->assertSessionHasErrors(['shift' => $message]);
        expect($shift->refresh()->getRawOriginal())->toBe($before)
            ->and($shift->movements()->count())->toBe($movements)
            ->and(SalesOrder::count())->toBe(0)->and(SalesOrderPayment::count())->toBe(0);
    };

    $reject($close, $count);
    $review = reviewShiftCount($shift, '100.00', pos: $pos);
    $confirmation = $count + ['review_token' => $review->json('data.review_token')];
    $reject($close, ['closing_balance' => '99.99'] + $confirmation);
    $reject($force, $pos ? ['exceptional' => true] + $confirmation : $confirmation);
    CashRegisterMovement::factory()->create([
        'cash_register_shift_id' => $shift->id, 'user_id' => $this->cashier->id, 'type' => 'cash_in', 'amount' => '1.00',
    ]);
    $reject($close, $confirmation);

    $fresh = reviewShiftCount($shift, '101.00', pos: $pos)->assertJsonPath('data.exact.expected_closing', '101.00');
    $response = $this->patchJson($close, ['closing_balance' => '101.00', 'review_token' => $fresh->json('data.review_token')]);
    $pos ? $response->assertOk()->assertJsonPath('shift.status', 'closed')
        : $response->assertRedirect(route('shifts'))->assertSessionHasNoErrors();
    expect($shift->refresh()->closing_balance)->toBe('101.00');
})->with(['Web' => [false], 'POS' => [true]]);

it('rejects invalid reviewed cash close decisions without changing the public shift or reconciliation', function (
    bool $pos, bool $exceptional, string $count, string $difference, ?string $reason,
) {
    $this->cashier->givePermissionTo(Grant::SHIFTS_MANAGE);
    if ($pos) {
        $this->cashier->givePermissionTo(Grant::POS_ACCESS);
    }
    $this->actingAs($this->cashier, $pos ? 'sanctum' : 'web');
    $shift = $this->shift;
    $show = route('shifts.show', $shift);
    $close = $pos ? route('api.v1.pos.session.shift.close') : route($exceptional ? 'shifts.force-close' : 'shifts.close', $shift);
    $readShift = fn () => $pos
        ? $this->getJson(route('api.v1.pos.session'))->assertOk()->json('shift')
        : $this->get($show, protectedShiftReviewInertiaHeaders())->assertOk()->json('props.shift');
    $before = $readShift();
    expect($before['id'])->toBe($shift->id)->and($before['status'])->toBe('open');
    $review = reviewShiftCount($shift, $count, $exceptional, $pos)
        ->assertJsonPath('data.exact.expected_closing', '100.00')
        ->assertJsonPath('data.exact.closing_balance', $count)
        ->assertJsonPath('data.exact.difference', $difference);
    $confirmation = [
        'closing_balance' => $count,
        'review_token' => $review->json('data.review_token'),
        'closing_notes' => 'Drawer counted twice.',
    ];
    if ($reason !== null) {
        $confirmation['discrepancy_reason'] = $reason;
    }
    $message = $exceptional
        ? 'A reason is required for exceptional closure.'
        : 'Ordinary closure requires the counted cash to match the expected closing.';

    if ($pos) {
        $this->patchJson($close, $confirmation + ['exceptional' => $exceptional])
            ->assertUnprocessable()->assertExactJson(['message' => $message]);
    } else {
        $this->from($show)->patch($close, $confirmation)
            ->assertStatus(302)->assertRedirect($show)->assertSessionHasErrors(['shift' => $message]);
    }

    expect($readShift())->toBe($before);
    $afterReview = reviewShiftCount($shift, $count, $exceptional, $pos);
    expect(Arr::except($afterReview->json('data'), ['review_token']))
        ->toBe(Arr::except($review->json('data'), ['review_token']));
})->with(['Web' => [false], 'POS' => [true]])->with([
    'ordinary shortage with reason' => [false, '99.999999', '-0.000001', 'Physical recount confirmed a shortage.'],
    'ordinary overage with reason' => [false, '100.000001', '0.000001', 'Physical recount confirmed an overage.'],
    'balanced exceptional without reason' => [true, '100.00', '0.00', null],
    'balanced exceptional with empty reason' => [true, '100.00', '0.00', ''],
    'balanced exceptional with whitespace reason' => [true, '100.00', '0.00', " \t\n "],
]);

it('allows an ordinary close after exact equality without an exceptional reason', function (bool $pos) {
    if ($pos) {
        $this->cashier->givePermissionTo(Grant::POS_ACCESS);
    }
    $this->actingAs($this->cashier, $pos ? 'sanctum' : 'web');
    $shift = $this->shift;
    $review = reviewShiftCount($shift, '100.00', pos: $pos)->assertJsonPath('data.exact.difference', '0.00');
    $confirmation = ['closing_balance' => '100.00', 'review_token' => $review->json('data.review_token')];

    if ($pos) {
        $this->patchJson(route('api.v1.pos.session.shift.close'), $confirmation)->assertOk()
            ->assertJsonPath('shift.status', 'closed')
            ->assertJsonPath('shift.exact.expected_closing', '100.00')
            ->assertJsonPath('shift.exact.closing_balance', '100.00')
            ->assertJsonPath('shift.exact.difference', '0.00')
            ->assertJsonPath('shift.discrepancy_reason', null);
    } else {
        $this->patch(route('shifts.close', $shift), $confirmation)->assertRedirect(route('shifts'))->assertSessionHasNoErrors();
        $this->get(route('shifts.show', $shift))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('shift.status', 'closed')
            ->where('shift.exact.expected_closing', '100.00')
            ->where('shift.exact.closing_balance', '100.00')
            ->where('shift.exact.difference', '0.00')
            ->where('shift.discrepancy_reason', null));
    }
})->with(['Web' => [false], 'POS' => [true]]);

it('returns only the committed ordinary Web close result to an own closer without history access', function () {
    $this->travelTo(now()->startOfSecond());
    $cashier = $this->cashier;
    $cashier->revokePermissionTo(Grant::SHIFTS_VIEW);
    $shift = $this->shift;
    $entry = route('shifts.current-close');
    $show = route('shifts.show', $shift);
    $identity = ['id' => $cashier->id, 'full_name' => $cashier->full_name];
    $this->actingAs($cashier)->get($entry, protectedShiftReviewInertiaHeaders())->assertOk()
        ->assertJsonPath('props.shift.id', $shift->id);
    $this->getJson($show)->assertForbidden();
    $review = reviewShiftCount($shift, '100.00');

    $this->patchJson(route('shifts.close', $shift), [
        'closing_balance' => '100.00',
        'review_token' => $review->json('data.review_token'),
    ], ['Accept' => 'application/json', 'Prefer' => 'return=representation'])->assertOk()->assertExactJson(['data' => [
        'id' => $shift->id,
        'status' => 'closed',
        'user' => $identity,
        'closed_by' => $identity,
        'closed_at' => now()->toISOString(),
        'business_date' => '2026-06-08',
        'business_timezone' => 'UTC',
        'closure_timing' => 'on_time',
        'exact' => ['closing_balance' => '100.00', 'expected_closing' => '100.00', 'difference' => '0.00'],
        'can_view_history' => false,
    ]]);

    $this->get($entry, protectedShiftReviewInertiaHeaders())->assertNotFound();
    $this->getJson(route('shifts'))->assertForbidden();
    $this->getJson($show)->assertForbidden();
});

it('returns and records the exact exceptional Web close with the original cashier and authenticated peer', function () {
    $this->travelTo(now()->startOfSecond());
    $shift = $this->shift;
    $cashier = $this->cashier;
    $cashier->update(['status' => 'inactive']);
    $peer = User::factory()->create()->givePermissionTo(Grant::SHIFTS_VIEW, Grant::SHIFTS_VIEW_ALL, Grant::SHIFTS_MANAGE);
    $peer->stores()->attach($shift->register()->firstOrFail()->store_id);
    $this->actingAs($peer);
    $review = reviewShiftCount($shift, '99.999999', exceptional: true);
    $close = route('shifts.force-close', $shift);
    $show = route('shifts.show', $shift);
    $confirmation = [
        'closing_balance' => '99.999999',
        'discrepancy_reason' => 'Cashier unavailable; physical recount confirmed a shortage.',
        'review_token' => $review->json('data.review_token'),
    ];
    $headers = ['Accept' => 'application/json', 'Prefer' => 'return=representation'];
    $before = $this->get($show, protectedShiftReviewInertiaHeaders())->assertOk()->json('props.shift');
    $peer->revokePermissionTo(Grant::SHIFTS_MANAGE);
    $this->patchJson($close, $confirmation, $headers)->assertForbidden()->assertJsonMissingPath('data');
    expect($this->get($show, protectedShiftReviewInertiaHeaders())->assertOk()->json('props.shift'))->toBe($before);
    $peer->givePermissionTo(Grant::SHIFTS_MANAGE);

    $result = $this->patchJson($close, $confirmation, $headers)->assertOk()->assertExactJson(['data' => [
        'id' => $shift->id,
        'status' => 'forced_close',
        'user' => ['id' => $cashier->id, 'full_name' => $cashier->full_name],
        'closed_by' => ['id' => $peer->id, 'full_name' => $peer->full_name],
        'closed_at' => now()->toISOString(),
        'business_date' => '2026-06-08',
        'business_timezone' => 'UTC',
        'closure_timing' => 'on_time',
        'exact' => ['closing_balance' => '99.999999', 'expected_closing' => '100.00', 'difference' => '-0.000001'],
        'can_view_history' => true,
    ]])->json('data');

    $history = $this->get($show, protectedShiftReviewInertiaHeaders())->assertOk()
        ->assertJsonPath('props.shift.user_id', $cashier->id)->json('props.shift');
    $historyKeys = ['id', 'status', 'user', 'closed_by', 'closed_at', 'business_date', 'business_timezone', 'closure_timing'];
    expect(Arr::only($history, $historyKeys))
        ->toEqual(Arr::only($result, $historyKeys))
        ->and(Arr::only($history['exact'], ['closing_balance', 'expected_closing', 'difference']))->toEqual($result['exact']);
});

it('returns only a 422 business error for a rejected Web close when both opt-in headers are present', function () {
    $this->actingAs($this->cashier);
    $shift = $this->shift;
    $show = route('shifts.show', $shift);
    $close = route('shifts.close', $shift);
    $readShift = fn () => $this->get($show, protectedShiftReviewInertiaHeaders())->assertOk()->json('props.shift');
    $before = $readShift();
    $review = reviewShiftCount($shift, '100.00');
    $confirmation = ['closing_balance' => '99.99', 'review_token' => $review->json('data.review_token')];
    $message = 'The cash breakdown changed or has not been reviewed. Refresh it and confirm the close again.';
    $prefer = ['Prefer' => 'return=representation'];

    $this->from($show)->patch($close, $confirmation, $prefer)
        ->assertRedirect($show)->assertSessionHasErrors(['shift' => $message]);
    $this->from($show)->patchJson($close, $confirmation)
        ->assertRedirect($show)->assertSessionHasErrors(['shift' => $message]);
    $this->patchJson($close, $confirmation, $prefer + ['Accept' => 'application/json'])
        ->assertUnprocessable()->assertExactJson(['message' => $message]);

    expect($readShift())->toBe($before);
});

it('does not transfer a Web exceptional review to another authorized actor or shift', function () {
    $shift = $this->shift;
    $store = $shift->register()->firstOrFail()->store()->firstOrFail();
    $other = CashRegisterShift::factory()->create([
        'cash_register_id' => CashRegister::factory()->for($store), 'opening_balance' => '100.00',
    ]);
    $grantPeerClose = function () use ($store): User {
        $actor = User::factory()->create()->givePermissionTo(Grant::SHIFTS_VIEW, Grant::SHIFTS_VIEW_ALL, Grant::SHIFTS_MANAGE);
        $actor->stores()->attach($store);

        return $actor;
    };
    $first = $grantPeerClose();
    $second = $grantPeerClose();
    $this->actingAs($first);
    $review = reviewShiftCount($shift, '100.00', exceptional: true);
    $data = ['closing_balance' => '100.00', 'review_token' => $review->json('data.review_token'), 'discrepancy_reason' => 'Cashier absent'];

    foreach ([[$first, $other], [$second, $shift]] as [$actor, $target]) {
        $before = $target->refresh()->getRawOriginal();
        $show = route('shifts.show', $target);
        $this->actingAs($actor)->from($show)->patch(route('shifts.force-close', $target), $data)->assertRedirect($show)
            ->assertSessionHasErrors(['shift' => 'The cash breakdown changed or has not been reviewed. Refresh it and confirm the close again.']);
        expect($target->refresh()->getRawOriginal())->toBe($before);
    }
});
