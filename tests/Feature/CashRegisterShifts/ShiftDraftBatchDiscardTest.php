<?php

declare(strict_types=1);

use App\Enums\PaymentMethod;
use App\Enums\PermissionsEnum as Grant;
use App\Enums\SalesOrderOrigin;
use App\Enums\SalesOrderPaymentStatus;
use App\Http\Middleware\HandleInertiaRequests;
use App\Models\CashRegister;
use App\Models\CashRegisterShift;
use App\Models\SalesOrder;
use App\Models\SalesOrderPayment;
use App\Models\Store;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;

/**
 * @pest-property \App\Models\CashRegisterShift $shift
 * @pest-property \App\Models\User $cashier
 */
beforeEach(function () {
    $this->withoutVite();
    $this->travelTo(Carbon::parse('2026-06-08 12:00:00', 'UTC'));
    $store = Store::factory()->create(['status' => 'active']);
    $this->cashier = User::factory()->create()->givePermissionTo(Grant::POS_ACCESS, Grant::SHIFTS_CLOSE, Grant::SHIFTS_VIEW, Grant::SALES_VIEW);
    $this->cashier->stores()->attach($store);
    $this->shift = CashRegisterShift::factory()->for(CashRegister::factory()->for($store), 'register')
        ->for($this->cashier, 'cashier')->create(['opening_balance' => '100.00']);
});

/** @return Collection<int, SalesOrder> */
function closingBatchDrafts(CashRegisterShift $shift, int $count): Collection
{
    return SalesOrder::factory()->count($count)->create([
        'origin' => SalesOrderOrigin::POS, 'user_id' => $shift->user_id, 'store_id' => $shift->register()->firstOrFail()->store_id,
        'cash_register_shift_id' => $shift->id, 'sub_total' => '10.00', 'total' => '10.00',
    ]);
}

it('discards only the confirmed draft group and discards none when the group has become stale', function (bool $pos) {
    $shift = $this->shift;
    $cashier = $this->cashier;
    [$first, $second, $stale, $omitted] = closingBatchDrafts($shift, 4)->all();
    $consultation = [Grant::SHIFTS_VIEW, Grant::SHIFTS_VIEW_ALL, Grant::SALES_VIEW, Grant::SALES_VIEW_ALL];
    $unauthorized = User::factory()->create()->givePermissionTo(...$consultation);
    $unauthorized->stores()->attach($first->store_id);
    $actor = $cashier;
    if (! $pos) {
        $actor = User::factory()->create()->givePermissionTo(...[...$consultation, Grant::SHIFTS_MANAGE]);
        $actor->stores()->attach($first->store_id);
    }
    $guard = $pos ? 'sanctum' : 'web';
    $this->actingAs($actor, $guard);
    $inertia = ['X-Inertia' => 'true', 'X-Inertia-Version' => (string) app(HandleInertiaRequests::class)->version(request())];
    $salePage = fn (SalesOrder $sale) => $this->get(route('sales-orders.show', $sale), $inertia)->assertOk();
    $page = fn () => $this->get(route('shifts.show', $shift), $inertia)->assertOk();
    $orders = fn () => array_map(fn (SalesOrder $sale) => $salePage($sale)->json('props.order'), [$first, $second, $stale, $omitted]);
    $state = fn () => [Arr::only($page()->json('props'), ['shift', 'reconciliation', 'cancellationCashOutflows']), $orders()];
    $review = fn (int $drafts) => reviewShiftCount($shift, '100.00', exceptional: ! $pos, pos: $pos)
        ->assertJsonPath('data.open_drafts_count', $drafts)->assertJsonPath('data.exact.difference', '0.00');
    $close = function (string $token) use ($shift, $pos) {
        return $this->patchJson($pos ? route('api.v1.pos.session.shift.close') : route('shifts.force-close', $shift), [
            'closing_balance' => '100.00', 'review_token' => $token, 'discrepancy_reason' => $pos ? null : 'Cashier unavailable.',
        ], ['Prefer' => 'return=representation']);
    };
    $reason = 'Cashier unavailable; reviewed the selected unpaid drafts.';
    $discard = fn (array $ids) => $pos
        ? $this->deleteJson(route('api.v1.pos.session.shift.drafts.discard'), ['sale_ids' => $ids])
        : $this->patchJson("/shifts/{$shift->id}/drafts/discard", ['sale_ids' => $ids, 'reason' => $reason]);
    $blocked = ['message' => 'Complete or discard the active POS sale before closing this shift.'];
    if (! $pos) {
        $salePage($stale)->assertJsonPath('props.canExceptionallyCancel', true);
    }
    $reviewed = $review(4);
    $initial = $state();
    $close($reviewed->json('data.review_token'))->assertUnprocessable()->assertExactJson($blocked);
    expect($state())->toBe($initial);

    // Simulate a collection recorded after the operator saw the eligible group.
    SalesOrderPayment::factory()->for($stale, 'salesOrder')->for($cashier, 'user')->create([
        'cash_register_shift_id' => $shift->id, 'payment_method' => PaymentMethod::QR, 'amount' => '10.00',
    ]);
    $stale->update(['payment_status' => SalesOrderPaymentStatus::PAID, 'paid_at' => now()]);
    $before = $state();
    $salePage($stale)->assertJsonPath('props.order.status', 'draft')->assertJsonPath('props.order.payment_status', 'paid')
        ->assertJsonCount(1, 'props.order.payments');
    if (! $pos) {
        $salePage($stale)->assertJsonPath('props.canExceptionallyCancel', false);
    }
    $selected = [$first->id, $second->id];
    $this->actingAs($unauthorized, $guard);
    $denied = $discard($selected);
    $this->actingAs($actor, $guard);
    expect($state())->toBe($before);
    $denied->assertForbidden();

    $attempt = $discard([$first->id, $stale->id]);
    $attempt->assertUnprocessable();
    expect($state())->toBe($before);
    $review(4);

    $success = $discard($selected)->assertOk()->assertHeader('Content-Type', 'application/json');
    if ($pos) {
        $success->assertJsonPath('discarded_count', 2);
    }
    foreach ([$first, $second] as $sale) {
        $cancelled = $salePage($sale)->assertJsonPath('props.order.id', $sale->id)
            ->assertJsonPath('props.order.user_id', $cashier->id)->assertJsonPath('props.order.cancelled_by.id', $actor->id)
            ->assertJsonPath('props.order.status', 'cancelled')->assertJsonPath('props.order.payment_status', 'voided')
            ->assertJsonPath('props.order.payments', []);
        if (! $pos) {
            $cancelled->assertJsonPath('props.order.cancellation_reason', $reason);
        }
    }
    $after = $state();
    expect(array_slice($after[1], 2))->toBe(array_slice($before[1], 2));
    $page()->assertJsonPath('props.shift.status', 'open')->assertJsonPath('props.shift.closed_at', null)
        ->assertJsonPath('props.shift.movements', [])->assertJsonPath('props.cancellationCashOutflows', []);
    $fresh = $review(2);
    $close($fresh->json('data.review_token'))->assertUnprocessable()->assertExactJson($blocked);
    expect($state())->toBe($after);
})->with(['Web' => [false], 'POS' => [true]]);

it('preserves POS discard-all when no explicit sale IDs are supplied', function () {
    $drafts = closingBatchDrafts($this->shift, 2);
    $this->actingAs($this->cashier, 'sanctum');
    reviewShiftCount($this->shift, '100.00', pos: true)->assertJsonPath('data.open_drafts_count', 2);
    $this->deleteJson(route('api.v1.pos.session.shift.drafts.discard'))->assertOk()->assertExactJson(['discarded_count' => 2]);
    reviewShiftCount($this->shift, '100.00', pos: true)->assertJsonPath('data.open_drafts_count', 0);
    foreach ($drafts as $draft) {
        $this->get(route('sales-orders.show', $draft), [
            'X-Inertia' => 'true', 'X-Inertia-Version' => (string) app(HandleInertiaRequests::class)->version(request()),
        ])->assertOk()->assertJsonPath('props.order.status', 'cancelled')->assertJsonPath('props.order.payment_status', 'voided');
    }
    $this->getJson(route('api.v1.pos.session'))->assertOk()->assertJsonPath('shift.status', 'open');
});
