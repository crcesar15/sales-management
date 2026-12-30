<?php

declare(strict_types=1);

use App\Enums\PaymentMethod;
use App\Enums\PermissionsEnum as Grant;
use App\Enums\SalesOrderOrigin;
use App\Enums\SalesOrderPaymentStatus;
use App\Enums\SalesOrderStatus;
use App\Http\Middleware\HandleInertiaRequests;
use App\Models\CashRegister;
use App\Models\CashRegisterShift;
use App\Models\SalesOrder;
use App\Models\SalesOrderPayment;
use App\Models\SalesReceipt;
use App\Models\Store;
use App\Models\User;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

beforeEach(function () {
    $this->withoutVite();
    $this->travelTo(Carbon::parse('2026-06-08 12:00:00', 'UTC'));
});

it('counts before disclosure and requires authority and a reason to close with an exact ten-cent shortage', function (bool $pos) {
    $cashier = User::factory()->create()->givePermissionTo(Grant::SHIFTS_VIEW, Grant::SHIFTS_CLOSE);
    $store = Store::factory()->create(['status' => 'active']);
    $cashier->stores()->attach($store);
    $shift = CashRegisterShift::factory()->for(CashRegister::factory()->for($store), 'register')
        ->for($cashier, 'cashier')->create(['opening_balance' => '100.00']);
    if ($pos) {
        $cashier->givePermissionTo(Grant::POS_ACCESS);
    }
    $this->actingAs($cashier, $pos ? 'sanctum' : 'web');
    $page = fn () => $this->get(route('shifts.show', $shift), [
        'X-Inertia' => 'true', 'X-Inertia-Version' => (string) app(HandleInertiaRequests::class)->version(request()),
    ])->assertOk();
    $initial = $pos ? $this->getJson(route('api.v1.pos.session'))->assertOk() : $page();
    $prefix = $pos ? 'shift' : 'props.shift';
    $initial->assertJsonPath("$prefix.id", $shift->id)->assertJsonPath("$prefix.exact.expected_closing", null)
        ->assertJsonMissingPaths(['props.reconciliation.expected_closing', 'props.reconciliation.exact.expected_closing', 'summary', 'review_token']);
    $state = fn () => Arr::only($page()->json('props'), ['shift', 'reconciliation', 'cancellationCashOutflows']);
    $before = $state();
    expect($before['shift']['status'])->toBe('open')->and($before['shift']['movements'])->toBe([]);

    $preview = fn (bool $exceptional) => reviewShiftCount($shift, '99.90', exceptional: $exceptional, pos: $pos)
        ->assertJsonPath('data.exact.expected_closing', '100.00')->assertJsonPath('data.exact.closing_balance', '99.90')
        ->assertJsonPath('data.exact.difference', '-0.10')->json('data.review_token');
    $ordinary = $pos ? route('api.v1.pos.session.shift.close') : route('shifts.close', $shift);
    $exceptional = $pos ? $ordinary : route('shifts.force-close', $shift);
    $headers = ['Prefer' => 'return=representation'];
    $reason = 'Second count confirmed the ten-cent shortage.';
    $count = ['closing_balance' => '99.90'];
    $this->patchJson($ordinary, $count + ['review_token' => $preview(false)], $headers)
        ->assertUnprocessable()->assertExactJson(['message' => 'Ordinary closure requires the counted cash to match the expected closing.']);
    expect($state())->toBe($before);

    $force = $count + ($pos ? ['exceptional' => true] : []);
    $this->patchJson($exceptional, $force + ['discrepancy_reason' => $reason], $headers)->assertForbidden();
    expect($state())->toBe($before);
    $cashier->givePermissionTo(Grant::SHIFTS_MANAGE);
    $force += ['review_token' => $preview(true)];
    $this->patchJson($exceptional, $force, $headers)->assertUnprocessable()
        ->assertExactJson(['message' => 'A reason is required for exceptional closure.']);
    expect($state())->toBe($before);

    $this->patchJson($exceptional, $force + ['discrepancy_reason' => $reason], $headers)->assertOk()
        ->assertJsonPath($pos ? 'shift.status' : 'data.status', 'forced_close')
        ->assertJsonPath($pos ? 'shift.exact.difference' : 'data.exact.difference', '-0.10');
    $page()->assertJsonPath('props.shift.discrepancy_reason', $reason)->assertJsonPath('props.shift.closed_by.id', $cashier->id)
        ->assertJsonPath('props.shift.exact.expected_closing', '100.00')->assertJsonPath('props.shift.exact.closing_balance', '99.90')
        ->assertJsonPath('props.shift.exact.difference', '-0.10')->assertJsonPath('props.shift.movements', [])
        ->assertJsonPath('props.cancellationCashOutflows', []);
})->with(['Web' => [false], 'POS' => [true]]);

it('keeps a set-level QR difference separate from a balanced drawer and the original receipts', function (bool $pos, bool $exceptional) {
    $cashier = User::factory()->create()->givePermissionTo(Grant::POS_ACCESS, Grant::SHIFTS_VIEW, Grant::SHIFTS_CLOSE);
    $store = Store::factory()->create(['status' => 'active']);
    $cashier->stores()->attach($store);
    if ($exceptional) {
        $cashier->givePermissionTo(Grant::SHIFTS_MANAGE);
    }
    $shift = CashRegisterShift::factory()->for(CashRegister::factory()->for($store), 'register')
        ->for($cashier, 'cashier')->create(['opening_balance' => '100.00']);
    $registerReceipt = function (string $amount) use ($cashier, $store, $shift): array {
        $sale = SalesOrder::factory()->for($cashier, 'user')->for($store)->create([
            'cash_register_shift_id' => $shift->id, 'origin' => SalesOrderOrigin::POS, 'status' => SalesOrderStatus::COMPLETED,
            'payment_status' => SalesOrderPaymentStatus::PAID, 'sub_total' => $amount, 'total' => $amount,
        ]);
        $payment = SalesOrderPayment::factory()->for($sale, 'salesOrder')->for($cashier, 'user')->create([
            'cash_register_shift_id' => $shift->id, 'payment_method' => PaymentMethod::QR, 'amount' => $amount,
        ]);
        $receipt = SalesReceipt::create([
            'operation_id' => (string) Str::uuid(), 'operation_fingerprint' => str_repeat('0', 64),
            'sales_order_id' => $sale->id, 'sales_order_payment_id' => $payment->id, 'user_id' => $cashier->id,
            'cash_register_shift_id' => $shift->id, 'receiving_store_id' => $store->id, 'payment_method' => PaymentMethod::QR,
            'received_amount' => $amount, 'excess_amount' => '0.00', 'settlement_rounding' => '0.00', 'monetary_precision' => 2,
            'effective_business_date' => '2026-06-08', 'registered_at' => now(), 'confirmed_at' => now(),
            'reference' => 'Synthetic receipt ' . $amount,
        ]);

        return [$sale, $receipt->id];
    };
    $this->actingAs($cashier, $pos ? 'sanctum' : 'web');
    $preview = fn () => reviewShiftCount($shift, '100.00', exceptional: $exceptional, pos: $pos)
        ->assertJsonPath('data.exact.expected_closing', '100.00')->assertJsonPath('data.exact.difference', '0.00');
    [$first, $firstReceipt] = $registerReceipt('40.25');
    $stale = $preview()->assertJsonPath('data.qr_receipts', [['receipt_id' => $firstReceipt, 'received_amount' => '40.25']]);
    [$second, $secondReceipt] = $registerReceipt('20.05');
    $review = $preview()->assertJsonPath('data.qr_receipts', [
        ['receipt_id' => $firstReceipt, 'received_amount' => '40.25'],
        ['receipt_id' => $secondReceipt, 'received_amount' => '20.05'],
    ]);
    $inertia = ['X-Inertia' => 'true', 'X-Inertia-Version' => (string) app(HandleInertiaRequests::class)->version(request())];
    $page = fn () => $this->get(route('shifts.show', $shift), $inertia)->assertOk();
    $readSales = fn () => array_map(fn (SalesOrder $sale) => $this->get(route('pos.sales.show', $sale), $inertia)->assertOk()
        ->assertJsonCount(1, 'props.order.receipts')->json('props.order'), [$first, $second]);
    $state = fn () => [Arr::only($page()->json('props'), ['shift', 'reconciliation', 'cancellationCashOutflows']), $readSales()];
    $before = $state();
    expect($before[0]['shift']['status'])->toBe('open')->and($before[0]['shift']['movements'])->toBe([]);

    $close = $pos ? route('api.v1.pos.session.shift.close') : route($exceptional ? 'shifts.force-close' : 'shifts.close', $shift);
    $headers = ['Prefer' => 'return=representation'];
    $reason = 'The provider total is short by ten cents; no individual receipt can be identified.';
    $count = ['closing_balance' => '100.00'] + ($pos ? ['exceptional' => $exceptional] : []);
    $attestation = ['attested' => true, 'pending' => []];
    $this->patchJson($close, $count + [
        'review_token' => $stale->json('data.review_token'), 'qr_review' => $attestation, 'discrepancy_reason' => $reason,
    ], $headers)->assertUnprocessable()->assertExactJson([
        'message' => 'The cash breakdown changed or has not been reviewed. Refresh it and confirm the close again.',
    ]);
    expect($state())->toBe($before);

    $payload = $count + [
        'review_token' => $review->json('data.review_token'), 'qr_review' => $attestation + ['confirmed_total' => '60.20'],
    ];
    if (! $exceptional) {
        $rejected = $this->patchJson($close, $payload, $headers)->assertUnprocessable();
        expect($state())->toBe($before);
        // A validation error for an unknown field is not a reviewed QR discrepancy.
        $rejected->assertJsonStructure(['message'])->assertJsonMissingPaths(['errors', 'data', 'shift']);

        return;
    }

    $aggregate = ['expected_total' => '60.30', 'confirmed_total' => '60.20', 'difference' => '-0.10'];
    $prefix = $pos ? 'summary' : 'data';
    $this->patchJson($close, $payload + ['discrepancy_reason' => $reason], $headers)->assertOk()
        ->assertJsonPath($pos ? 'shift.status' : 'data.status', 'forced_close')
        ->assertJsonPath("$prefix.exact.difference", '0.00')->assertJsonPath("$prefix.qr_review.attested", true)
        ->assertJsonPath("$prefix.qr_review.pending", [])->assertJsonPath("$prefix.qr_review.aggregate", $aggregate);
    $page()->assertJsonPath('props.shift.discrepancy_reason', $reason)->assertJsonPath('props.shift.movements', [])
        ->assertJsonPath('props.cancellationCashOutflows', [])->assertJsonPath('props.shift.exact.difference', '0.00')
        ->assertJsonPath('props.reconciliation.qr_review.attested', true)->assertJsonPath('props.reconciliation.qr_review.pending', [])
        ->assertJsonPath('props.reconciliation.qr_review.aggregate', $aggregate);
    foreach ($readSales() as $index => $sale) {
        $original = $before[1][$index];
        expect(Arr::except($sale, ['cash_register_shift']))->toBe(Arr::except($original, ['cash_register_shift']))
            ->and($original['cash_register_shift']['status'])->toBe('open')
            ->and($sale['cash_register_shift']['id'])->toBe($shift->id)
            ->and($sale['cash_register_shift']['opened_at'])->toBe($original['cash_register_shift']['opened_at'])
            ->and($sale['cash_register_shift']['status'])->toBe('forced_close')
            ->and($sale['cash_register_shift']['closed_at'])->toBe(now()->toISOString())
            ->and($sale['cash_register_shift']['discrepancy_reason'])->toBe($reason);
    }
})->with(['Web' => [false], 'POS' => [true]])->with(['ordinary' => [false], 'exceptional' => [true]]);
