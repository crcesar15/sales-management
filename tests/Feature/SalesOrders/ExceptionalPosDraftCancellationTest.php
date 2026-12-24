<?php

declare(strict_types=1);

/**
 * @pest-property \App\Models\Store $store
 * @pest-property \App\Models\User $cashier
 * @pest-property \App\Models\User $manager
 * @pest-property \App\Models\CashRegisterShift $shift
 * @pest-property \App\Models\SalesOrder $draft
 * @pest-property \App\Models\ProductVariant $variant
 */

use App\Enums\PermissionsEnum as Grant;
use App\Http\Middleware\HandleInertiaRequests;
use App\Models\Batch;
use App\Models\CashRegister;
use App\Models\CashRegisterShift;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\SalesOrder;
use App\Models\SalesOrderItem;
use App\Models\SalesOrderPayment;
use App\Models\Store;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/** @return array<string, list<object>> */
function exceptionalDraftFinancialAndStockState(): array
{
    $state = [];
    foreach ([
        'sales_order_items', 'sales_order_payments', 'cash_register_movements', 'customer_receivable_entries',
        'batches', 'sales_order_stock_allocations', 'stock_adjustments',
    ] as $table) {
        $state[$table] = array_values(DB::table($table)->orderBy('id')->get()->all());
    }

    return $state;
}

/** @return array<string, string> */
function exceptionalDraftInertiaHeaders(): array
{
    return ['X-Inertia' => 'true', 'X-Inertia-Version' => (string) app(HandleInertiaRequests::class)->version(request())];
}

beforeEach(function (): void {
    $this->store = Store::factory()->create(['status' => 'active']);
    $this->cashier = User::factory()->create()->givePermissionTo(Grant::SHIFTS_CLOSE, Grant::POS_ACCESS);
    $this->manager = User::factory()->create()->givePermissionTo(
        Grant::SHIFTS_MANAGE, Grant::SHIFTS_VIEW, Grant::SHIFTS_VIEW_ALL, Grant::SALES_VIEW, Grant::SALES_VIEW_ALL,
    );
    $this->cashier->stores()->attach($this->store);
    $this->manager->stores()->attach($this->store);
    $register = CashRegister::factory()->for($this->store)->create(['status' => 'active']);
    $this->shift = CashRegisterShift::factory()->for($register, 'register')->for($this->cashier, 'cashier')->create([
        'opening_balance' => '100.00',
    ]);
    $this->variant = ProductVariant::factory()->for(Product::factory())->create();
    Batch::factory()->for($this->variant)->for($this->store)->create([
        'initial_quantity' => 10, 'remaining_quantity' => 10, 'sold_quantity' => 0, 'status' => 'active', 'expiry_date' => null,
    ]);
    $this->draft = SalesOrder::factory()->for($this->cashier)->for($this->store)->for($this->shift)->create([
        'origin' => 'pos', 'sub_total' => '25.00', 'total' => '25.00',
    ]);
    SalesOrderItem::factory()->for($this->draft)->for($this->variant)->create([
        'quantity' => 1, 'unit_price' => '25.00', 'line_total' => '25.00',
    ]);
});

it('resolves two exceptional POS drafts individually before a separate reasoned close and retains archived actors', function (): void {
    $second = SalesOrder::factory()->for($this->cashier)->for($this->store)->for($this->shift)->create([
        'origin' => 'pos', 'sub_total' => '25.00', 'total' => '25.00',
    ]);
    SalesOrderItem::factory()->for($second)->for($this->variant)->create([
        'quantity' => 1, 'unit_price' => '25.00', 'line_total' => '25.00',
    ]);
    $secondBefore = $second->refresh()->getRawOriginal();
    $shiftBefore = $this->shift->refresh()->getRawOriginal();
    $financialAndStock = exceptionalDraftFinancialAndStockState();
    $headers = exceptionalDraftInertiaHeaders();
    $representation = ['Prefer' => 'return=representation'];
    $count = ['closing_balance' => '100.00'];
    $closeReason = 'Drawer counted independently before closing the shift.';
    $blocked = 'Complete or discard the active POS sale before closing this shift.';
    $cancellations = [
        [$this->draft, 'ausente', 'Cashier left before resolving this order.', now()->addSecond()->startOfSecond()],
        [$second, 'bloqueado', 'Cashier cannot access the checkout account.', now()->addSeconds(2)->startOfSecond()],
    ];

    foreach ($cancellations as $index => [$draft, $status, $reason, $instant]) {
        $this->travelTo($instant);
        $this->actingAs($this->manager)
            ->patch("/sales-orders/{$draft->id}/exceptional-cancel", ['cashier_status' => $status, 'reason' => $reason])
            ->assertRedirect(route('sales-orders.show', $draft))->assertSessionHasNoErrors()
            ->assertSessionHas('success', 'Sales order cancelled successfully.');
        expect($draft->refresh()->status->value)->toBe('cancelled')
            ->and($draft->payment_status->value)->toBe('voided')
            ->and($draft->user_id)->toBe($this->cashier->id)
            ->and($draft->cash_register_shift_id)->toBe($this->shift->id)
            ->and($draft->store_id)->toBe($this->store->id)
            ->and($draft->origin?->value)->toBe('pos')
            ->and($this->shift->refresh()->getRawOriginal())->toBe($shiftBefore)
            ->and(exceptionalDraftFinancialAndStockState())->toEqual($financialAndStock);
        if ($index === 0) {
            foreach ([false, true] as $exceptional) {
                $this->actingAs($exceptional ? $this->manager : $this->cashier);
                $review = reviewShiftCount($this->shift, '100.00', exceptional: $exceptional)
                    ->assertJsonPath('data.open_drafts_count', 1);
                $this->patchJson(route($exceptional ? 'shifts.force-close' : 'shifts.close', $this->shift), $count + [
                    'review_token' => $review->json('data.review_token'),
                    'discrepancy_reason' => $closeReason,
                ], $representation)->assertUnprocessable()->assertExactJson(['message' => $blocked]);
                expect($second->refresh()->getRawOriginal())->toBe($secondBefore)
                    ->and($this->shift->refresh()->getRawOriginal())->toBe($shiftBefore)
                    ->and(exceptionalDraftFinancialAndStockState())->toEqual($financialAndStock);
            }
        }
    }

    $closedAt = now()->addSecond();
    $this->travelTo($closedAt);
    $review = reviewShiftCount($this->shift, '100.00', exceptional: true)->assertJsonPath('data.open_drafts_count', 0);
    $confirmation = $count + ['review_token' => $review->json('data.review_token')];
    $forceClose = route('shifts.force-close', $this->shift);
    $this->patchJson($forceClose, $confirmation, $representation)->assertUnprocessable()
        ->assertExactJson(['message' => 'A reason is required for exceptional closure.']);
    expect($this->shift->refresh()->getRawOriginal())->toBe($shiftBefore);
    $this->patchJson($forceClose, $confirmation + ['discrepancy_reason' => $closeReason], $representation)
        ->assertOk()->assertJsonPath('data.status', 'forced_close');
    expect(exceptionalDraftFinancialAndStockState())->toEqual($financialAndStock);

    $viewer = User::factory()->create()->givePermissionTo(Grant::SALES_VIEW, Grant::SALES_VIEW_ALL, Grant::SHIFTS_VIEW, Grant::SHIFTS_VIEW_ALL);
    $viewer->stores()->attach($this->store);
    $this->manager->update(['first_name' => 'Updated canceller']);
    $this->manager->delete();
    $this->cashier->delete();
    $closer = ['id' => $this->manager->id, 'full_name' => $this->manager->full_name];
    $this->actingAs($viewer)->get(route('shifts.show', $this->shift), $headers)->assertOk()
        ->assertJsonPath('props.shift.user.id', $this->cashier->id)
        ->assertJsonPath('props.shift.user.full_name', $this->cashier->full_name)
        ->assertJsonPath('props.shift.closed_by', $closer)
        ->assertJsonPath('props.shift.closed_at', $closedAt->toISOString())
        ->assertJsonPath('props.shift.discrepancy_reason', $closeReason);
    foreach ($cancellations as [$draft, $status, $reason, $instant]) {
        $this->get(route('sales-orders.show', $draft), $headers)->assertOk()
            ->assertJsonPath('props.order.id', $draft->id)
            ->assertJsonPath('props.order.status', 'cancelled')
            ->assertJsonPath('props.order.user.id', $this->cashier->id)
            ->assertJsonPath('props.order.user.full_name', $this->cashier->full_name)
            ->assertJsonPath('props.order.cash_register_shift_id', $this->shift->id)
            ->assertJsonPath('props.order.cancelled_by', $closer)
            ->assertJsonPath('props.order.cancelled_at', $instant->toISOString())
            ->assertJsonPath('props.order.cancellation_cashier_status', $status)
            ->assertJsonPath('props.order.cancellation_reason', $reason);
    }
});

it('denies exceptional POS draft cancellation without every current grant and store assignment', function (Grant|string $missing): void {
    $this->actingAs($this->manager)->get(route('sales-orders.show', $this->draft), exceptionalDraftInertiaHeaders())->assertOk();
    if ($missing instanceof Grant) {
        $this->manager->revokePermissionTo($missing);
    } elseif ($missing === 'store') {
        $this->manager->stores()->detach($this->store);
    } else {
        $this->manager->update(['status' => 'inactive']);
    }
    $draftBefore = $this->draft->refresh()->getRawOriginal();
    $shiftBefore = $this->shift->refresh()->getRawOriginal();
    $state = exceptionalDraftFinancialAndStockState();

    $response = $this->patchJson("/sales-orders/{$this->draft->id}/exceptional-cancel", ['cashier_status' => 'ausente', 'reason' => 'Cashier left.']);
    if ($missing === 'account') {
        $response->assertUnauthorized()->assertExactJson(['message' => 'Unauthenticated.']);
    } else {
        $response->assertForbidden()->assertJsonMissingPaths(['data', 'props.order']);
    }
    expect($this->draft->refresh()->getRawOriginal())->toBe($draftBefore)
        ->and($this->shift->refresh()->getRawOriginal())->toBe($shiftBefore)
        ->and(exceptionalDraftFinancialAndStockState())->toEqual($state);
})->with([
    'shift management' => Grant::SHIFTS_MANAGE,
    'shift consultation' => Grant::SHIFTS_VIEW,
    'peer shift consultation' => Grant::SHIFTS_VIEW_ALL,
    'sale consultation' => Grant::SALES_VIEW,
    'peer sale consultation' => Grant::SALES_VIEW_ALL,
    'revoked only assignment' => 'store',
    'ineligible manager account' => 'account',
]);

it('requires a separate declaration and reason for exceptional POS draft cancellation', /** @param array<string, string> $payload */ function (array $payload, string $field): void {
    $draftBefore = $this->draft->refresh()->getRawOriginal();
    $shiftBefore = $this->shift->refresh()->getRawOriginal();
    $state = exceptionalDraftFinancialAndStockState();

    $this->actingAs($this->manager)->patchJson("/sales-orders/{$this->draft->id}/exceptional-cancel", $payload)
        ->assertUnprocessable()->assertOnlyJsonValidationErrors($field);
    expect($this->draft->refresh()->getRawOriginal())->toBe($draftBefore)
        ->and($this->shift->refresh()->getRawOriginal())->toBe($shiftBefore)
        ->and(exceptionalDraftFinancialAndStockState())->toEqual($state);
})->with([
    'missing reason' => [['cashier_status' => 'ausente'], 'reason'],
    'blank reason' => [['cashier_status' => 'bloqueado', 'reason' => '   '], 'reason'],
    'missing declaration' => [['reason' => 'Cashier left.'], 'cashier_status'],
    'unsupported declaration' => [['cashier_status' => 'available', 'reason' => 'Cashier left.'], 'cashier_status'],
]);

it('rejects exceptional cancellation for adverse POS draft and shift states without mutation', function (string $state): void {
    match ($state) {
        'partial payment' => SalesOrderPayment::factory()->for($this->draft)->for($this->cashier)->for($this->shift)->create([
            'payment_method' => 'qr', 'amount' => '5.00',
        ]),
        'delivery evidence' => $this->draft->update(['fulfilled_at' => now(), 'fulfilled_by' => $this->cashier->id]),
        'closed shift' => $this->shift->update(['status' => 'closed', 'closed_at' => now()]),
        'unknown origin' => $this->draft->forceFill(['origin' => null])->save(),
        'not a draft' => $this->draft->update(['status' => 'validated']),
        default => throw new LogicException('Unexpected fixture state.'),
    };
    $draftBefore = $this->draft->refresh()->getRawOriginal();
    if ($state === 'unknown origin') {
        expect($draftBefore['origin'])->toBeNull();
    }
    $shiftBefore = $this->shift->refresh()->getRawOriginal();
    $financialAndStock = exceptionalDraftFinancialAndStockState();

    $this->actingAs($this->manager);
    $response = $this->from(route('sales-orders.show', $this->draft))
        ->patch("/sales-orders/{$this->draft->id}/exceptional-cancel", ['cashier_status' => 'bloqueado', 'reason' => 'Cashier cannot use checkout.']);
    if ($state === 'unknown origin') {
        $response->assertForbidden();
    } else {
        $response->assertRedirect(route('sales-orders.show', $this->draft))->assertSessionHasErrors('cancellation');
    }

    if ($state === 'partial payment') {
        foreach ([false, true] as $exceptional) {
            $this->actingAs($exceptional ? $this->manager : $this->cashier);
            $review = reviewShiftCount($this->shift, '100.00', exceptional: $exceptional)->assertJsonPath('data.open_drafts_count', 1);
            $this->patchJson(route($exceptional ? 'shifts.force-close' : 'shifts.close', $this->shift), [
                'closing_balance' => '100.00', 'review_token' => $review->json('data.review_token'), 'discrepancy_reason' => 'Drawer recounted.',
            ], ['Prefer' => 'return=representation'])->assertUnprocessable()
                ->assertExactJson(['message' => 'Complete or discard the active POS sale before closing this shift.']);
        }
    }
    expect($this->draft->refresh()->getRawOriginal())->toBe($draftBefore)
        ->and($this->shift->refresh()->getRawOriginal())->toBe($shiftBefore)
        ->and(exceptionalDraftFinancialAndStockState())->toEqual($financialAndStock);
})->with(['partial payment', 'delivery evidence', 'closed shift', 'unknown origin', 'not a draft']);

it('preserves own POS discard and denies a manager checkout takeover in either channel', function (): void {
    $this->manager->givePermissionTo(Grant::SALES_MANAGE, Grant::POS_ACCESS);
    $register = CashRegister::factory()->for($this->store)->create(['status' => 'active']);
    $ownShift = CashRegisterShift::factory()->for($register, 'register')->for($this->manager, 'cashier')->create();
    $ownShiftBefore = $ownShift->refresh()->getRawOriginal();
    $shiftBefore = $this->shift->refresh()->getRawOriginal();
    $draftBefore = $this->draft->refresh()->getRawOriginal();
    $state = exceptionalDraftFinancialAndStockState();

    $this->actingAs($this->manager)->getJson(route('sales-orders.edit', $this->draft))->assertForbidden();
    $this->get(route('pos.sales.edit', $this->draft))->assertRedirect(route('pos'))
        ->assertSessionHas('error', 'This POS draft is not available for the current shift.');
    expect($this->draft->refresh()->getRawOriginal())->toBe($draftBefore)
        ->and($ownShift->refresh()->getRawOriginal())->toBe($ownShiftBefore);

    $this->actingAs($this->cashier)->get(route('pos.sales.edit', $this->draft), exceptionalDraftInertiaHeaders())->assertOk()
        ->assertJsonPath('props.draft.id', $this->draft->id);
    $this->delete(route('pos.sales.discard', $this->draft))->assertRedirect(route('pos'))->assertSessionHasNoErrors()
        ->assertSessionHas('success', 'Sale draft discarded.');
    expect($this->draft->refresh()->status->value)->toBe('cancelled')
        ->and($this->draft->cash_register_shift_id)->toBe($this->shift->id)
        ->and($this->draft->user_id)->toBe($this->cashier->id)
        ->and($this->shift->refresh()->getRawOriginal())->toBe($shiftBefore)
        ->and(exceptionalDraftFinancialAndStockState())->toEqual($state);
});
