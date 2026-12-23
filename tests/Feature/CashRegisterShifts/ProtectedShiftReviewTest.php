<?php

declare(strict_types=1);

/**
 * @pest-property \App\Models\CashRegisterShift $shift
 * @pest-property \App\Models\User $cashier
 */

use App\Enums\PermissionsEnum as Grant;
use App\Models\CashRegister;
use App\Models\CashRegisterMovement;
use App\Models\CashRegisterShift;
use App\Models\SalesOrder;
use App\Models\SalesOrderPayment;
use App\Models\Store;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->withoutVite();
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
