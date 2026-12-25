<?php

declare(strict_types=1);

use App\Enums\CashRegisterShiftStatus;
use App\Enums\PaymentMethod;
use App\Enums\PermissionsEnum as Grant;
use App\Enums\SalesOrderPaymentStatus;
use App\Enums\SalesOrderStatus;
use App\Models\CashRegister;
use App\Models\CashRegisterShift;
use App\Models\SalesOrder;
use App\Models\SalesOrderPayment;
use App\Models\SalesReceipt;
use App\Models\Setting;
use App\Models\Store;
use App\Models\User;
use App\Services\CashRegisterShiftService;
use App\Services\ReceiptReassignmentService;
use App\Services\SalesOrderService;
use Carbon\CarbonImmutable;
use Database\Seeders\SettingsSeeder;
use Illuminate\Support\Str;
use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function foundationReceiptInput(array $overrides = []): array
{
    return array_replace([
        'operation_id' => (string) Str::uuid(),
        'payment_method' => 'qr',
        'received_amount' => '80.00',
        'effective_business_date' => '2026-06-16',
        'qr_confirmed' => true,
    ], $overrides);
}

/** @return array<string, mixed> */
function foundationSaleState(SalesOrder $sale, CashRegisterShift $shift): array
{
    $sale = $sale->refresh();

    return [
        'total' => $sale->total,
        'balance' => $sale->exactOutstandingBalance()->toString(),
        'status' => $sale->status,
        'payment_status' => $sale->payment_status,
        'paid_at' => $sale->paid_at?->toISOString(),
        'fulfilled_at' => $sale->fulfilled_at?->toISOString(),
        'completed_at' => $sale->completed_at?->toISOString(),
        'payments' => $sale->payments()->orderBy('id')->get()->map(fn (SalesOrderPayment $payment) => [
            $payment->id, $payment->payment_method, $payment->amount, $payment->received_amount,
            $payment->settlement_rounding, $payment->excess_amount, $payment->cash_register_shift_id,
        ])->all(),
        'receivable_entries' => $sale->receivableEntries()->orderBy('id')->get()->map(fn ($entry) => [
            $entry->id, $entry->type, $entry->amount, $entry->sales_order_payment_id,
        ])->all(),
        'drawer' => app(CashRegisterShiftService::class)->reconciliation($shift->refresh()),
        'movements' => $shift->movements()->count(),
    ];
}

/** @return array<string, mixed> */
function foundationReceiptEvidence(SalesReceipt $receipt): array
{
    return $receipt->only([
        'id', 'sales_order_payment_id', 'received_amount', 'settlement_rounding', 'excess_amount',
        'monetary_precision', 'effective_at', 'effective_business_date', 'registered_at',
        'user_id', 'cash_register_shift_id', 'receiving_store_id',
    ]);
}

/**
 * @pest-property User $collector
 * @pest-property Store $receivingStore
 * @pest-property CashRegisterShift $receivingShift
 * @pest-property SalesOrder $sale
 */
beforeEach(function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-06-16T04:30:00Z'));
    $this->seed(SettingsSeeder::class);
    $this->collector = User::factory()->create()->givePermissionTo(Grant::SALES_VIEW, Grant::SALES_MANAGE);
    $this->receivingStore = Store::factory()->create(['status' => 'active']);
    $this->collector->stores()->attach($this->receivingStore);
    $this->receivingShift = CashRegisterShift::factory()->for($this->collector, 'cashier')
        ->for(CashRegister::factory()->for($this->receivingStore), 'register')
        ->create(['opening_balance' => '50.00', 'opened_at' => '2026-06-16 04:05:00']);
    $this->sale = SalesOrder::factory()->for($this->collector)->for($this->receivingStore)->create([
        'status' => SalesOrderStatus::FULFILLED,
        'fulfilled_at' => '2026-06-15 20:00:00',
        'sub_total' => '90.00',
        'total' => '90.00',
        'monetary_precision' => 3,
    ]);
});

it('records late date-only QR as a partial application with independent receiving custody', function (): void {
    $origin = Store::factory()->create(['status' => 'active']);
    $seller = User::factory()->create();
    $originalShift = CashRegisterShift::factory()->for($seller, 'cashier')
        ->for(CashRegister::factory()->for($origin), 'register')->create([
            'status' => CashRegisterShiftStatus::CLOSED,
            'opened_at' => '2026-06-15 20:00:00',
            'closed_at' => '2026-06-16 03:55:00',
        ]);
    $this->collector->givePermissionTo(Grant::SALES_VIEW_ALL)->stores()->attach($origin);
    $customer = $this->sale->customer()->firstOrFail();
    $customer->update(['status' => 'inactive']);
    $this->sale->update(['user_id' => $seller->id, 'store_id' => $origin->id, 'cash_register_shift_id' => $originalShift->id]);
    $origin->delete();
    $drawer = app(CashRegisterShiftService::class)->reconciliation($this->receivingShift);
    $originalDrawer = app(CashRegisterShiftService::class)->reconciliation($originalShift);

    $receipt = app(SalesOrderService::class)->recordReceipt($this->sale, $this->receivingShift, $this->collector, foundationReceiptInput([
        'effective_business_date' => '2026-06-15',
    ]));

    $payment = $this->sale->payments()->sole();
    expect($receipt)->toBeInstanceOf(SalesReceipt::class)
        ->and($receipt->sales_order_payment_id)->toBe($payment->id)
        ->and($receipt->effective_business_date)->toBe('2026-06-15')
        ->and($receipt->registered_at->toISOString())->toBe('2026-06-16T04:30:00.000000Z')
        ->and($receipt->effective_at)->toBeNull()
        ->and($receipt->user_id)->toBe($this->collector->id)
        ->and($receipt->cash_register_shift_id)->toBe($this->receivingShift->id)
        ->and($receipt->receiving_store_id)->toBe($this->receivingStore->id)
        ->and($receipt->received_amount)->toBe('80.00')
        ->and($receipt->settlement_rounding)->toBe('0.00')
        ->and($receipt->excess_amount)->toBe('0.00')
        ->and($payment->payment_method)->toBe(PaymentMethod::QR)
        ->and($payment->amount)->toBe('80.00')
        ->and($this->sale->receivableEntries()->sole()->amount)->toBe('80.00');
    $sale = $this->sale->refresh();
    expect($sale->exactOutstandingBalance()->toString())->toBe('10.00')
        ->and($sale->payment_status)->toBe(SalesOrderPaymentStatus::PARTIALLY_PAID)
        ->and($sale->status)->toBe(SalesOrderStatus::FULFILLED)
        ->and($sale->paid_at)->toBeNull()
        ->and($sale->completed_at)->toBeNull()
        ->and($sale->fulfilled_at?->toISOString())->toBe('2026-06-15T20:00:00.000000Z')
        ->and($sale->user_id)->toBe($seller->id)
        ->and($sale->store_id)->toBe($origin->id)
        ->and($sale->cash_register_shift_id)->toBe($originalShift->id)
        ->and($customer->refresh()->status)->toBe('inactive')
        ->and($origin->refresh()->trashed())->toBeTrue()
        ->and($originalShift->refresh()->status)->toBe(CashRegisterShiftStatus::CLOSED)
        ->and(app(CashRegisterShiftService::class)->reconciliation($originalShift))->toBe($originalDrawer)
        ->and(app(CashRegisterShiftService::class)->reconciliation($this->receivingShift->refresh()))->toBe($drawer);
});

it('settles at current precision without repricing and computes change against net cash', function (string $debt, int $precision, string $input, string $net, string $rounding, string $change): void {
    Setting::set('decimal_precision', (string) $precision);
    $this->sale->update(['sub_total' => $debt, 'total' => $debt, 'monetary_precision' => $precision === 2 ? 3 : 2]);
    $salePrecision = $this->sale->monetary_precision;
    $receipt = app(SalesOrderService::class)->recordReceipt($this->sale, $this->receivingShift, $this->collector, foundationReceiptInput([
        'payment_method' => 'cash', 'received_amount' => $input, 'tendered_amount' => '20.00', 'qr_confirmed' => false,
        'effective_at' => '2026-06-16T00:29:00-04:00',
    ]));

    $payment = $this->sale->payments()->sole();
    $entry = $this->sale->receivableEntries()->sole();
    $sale = $this->sale->refresh();
    expect($receipt->effective_at?->toISOString())->toBe('2026-06-16T04:29:00.000000Z')
        ->and($receipt->effective_business_date)->toBe('2026-06-16')
        ->and($receipt->received_amount)->toBe($net)
        ->and($receipt->settlement_rounding)->toBe($rounding)
        ->and($receipt->excess_amount)->toBe('0.00')
        ->and($receipt->monetary_precision)->toBe($precision)
        ->and($receipt->sales_order_payment_id)->toBe($payment->id)
        ->and($payment->payment_method)->toBe(PaymentMethod::CASH)
        ->and($payment->tendered_amount)->toBe('20.00')
        ->and($payment->change_amount)->toBe($change)
        ->and($payment->amount)->toBe($debt)
        ->and($entry->amount)->toBe($debt)
        ->and($entry->sales_order_payment_id)->toBe($payment->id)
        ->and($sale->total)->toBe($debt)
        ->and($sale->monetary_precision)->toBe($salePrecision)
        ->and($sale->exactOutstandingBalance()->isZero())->toBeTrue()
        ->and($sale->payment_status)->toBe(SalesOrderPaymentStatus::PAID);
})->with([
    'precision increase' => ['10.12', 3, '10.120', '10.12', '0.00', '9.88'],
    'precision decrease, only zero discarded' => ['10.12', 2, '10.12', '10.12', '0.00', '9.88'],
    'precision decrease, nonzero discarded' => ['10.121', 2, '10.13', '10.13', '0.009', '9.87'],
    'historical 10.125 debt' => ['10.125', 2, '10.13', '10.13', '0.005', '9.87'],
]);

it('accepts the opening business date for cash actually received on a shift crossing midnight', function (): void {
    $this->receivingShift->update(['opened_at' => '2026-06-16 03:00:00', 'business_date' => '2026-06-15']);
    $receipt = app(SalesOrderService::class)->recordReceipt($this->sale, $this->receivingShift, $this->collector, foundationReceiptInput([
        'payment_method' => 'cash', 'received_amount' => '40.00', 'qr_confirmed' => false,
        'effective_business_date' => '2026-06-15', 'effective_at' => '2026-06-15T23:59:00-04:00',
    ]));

    expect($receipt->cash_register_shift_id)->toBe($this->receivingShift->id)
        ->and($receipt->effective_at?->toISOString())->toBe('2026-06-16T03:59:00.000000Z')
        ->and($receipt->effective_business_date)->toBe('2026-06-15')
        ->and($receipt->received_amount)->toBe('40.00')
        ->and($this->sale->refresh()->exactOutstandingBalance()->toString())->toBe('50.00');
});

it('retains the opening business date for cash received in the same overnight shift without a known time', function (): void {
    $this->receivingShift->update(['opened_at' => '2026-06-16 03:00:00', 'business_date' => '2026-06-15']);
    $receipt = app(SalesOrderService::class)->recordReceipt($this->sale, $this->receivingShift, $this->collector, foundationReceiptInput([
        'payment_method' => 'cash', 'received_amount' => '40.00', 'qr_confirmed' => false,
        'effective_business_date' => '2026-06-15',
    ]))->refresh();

    $payment = $this->sale->payments()->sole();
    expect($receipt->cash_register_shift_id)->toBe($this->receivingShift->id)
        ->and($receipt->effective_business_date)->toBe('2026-06-15')
        ->and($receipt->effective_at)->toBeNull()
        ->and($receipt->registered_at->toISOString())->toBe('2026-06-16T04:30:00.000000Z')
        ->and($receipt->received_amount)->toBe('40.00')
        ->and($receipt->sales_order_payment_id)->toBe($payment->id)
        ->and($payment->amount)->toBe('40.00')
        ->and($this->sale->refresh()->exactOutstandingBalance()->toString())->toBe('50.00');
});

it('records real QR excess, recovers the settled operation, and distinguishes a second identical confirmed QR', function (): void {
    $service = app(SalesOrderService::class);
    $input = foundationReceiptInput(['received_amount' => '100.00']);
    $drawer = app(CashRegisterShiftService::class)->reconciliation($this->receivingShift);
    $first = $service->recordReceipt($this->sale, $this->receivingShift, $this->collector, $input);
    $payment = $this->sale->payments()->sole();
    $entry = $this->sale->receivableEntries()->sole();
    expect($first->received_amount)->toBe('100.00')
        ->and($first->sales_order_payment_id)->toBe($payment->id)
        ->and($first->settlement_rounding)->toBe('0.00')
        ->and($first->excess_amount)->toBe('10.00')
        ->and($payment->amount)->toBe('90.00')
        ->and($entry->amount)->toBe('90.00')
        ->and($entry->sales_order_payment_id)->toBe($payment->id)
        ->and($this->sale->refresh()->exactOutstandingBalance()->isZero())->toBeTrue();
    $settled = foundationSaleState($this->sale, $this->receivingShift);
    expect($settled['drawer'])->toBe($drawer);

    $this->travel(5)->minutes();
    Setting::set('decimal_precision', '3');
    $recovered = $service->recordReceipt($this->sale->refresh(), $this->receivingShift, $this->collector, $input);
    expect(foundationReceiptEvidence($recovered))->toEqual(foundationReceiptEvidence($first))
        ->and(foundationSaleState($this->sale, $this->receivingShift))->toBe($settled);

    expect(fn () => $service->recordReceipt($this->sale->refresh(), $this->receivingShift, $this->collector, array_replace($input, [
        'received_amount' => '101.00',
    ])))->toThrow(InvalidArgumentException::class);
    expect(foundationSaleState($this->sale, $this->receivingShift))->toBe($settled)
        ->and(foundationReceiptEvidence($service->recordReceipt($this->sale->refresh(), $this->receivingShift, $this->collector, $input)))
        ->toEqual(foundationReceiptEvidence($first));

    $secondInput = array_replace($input, ['operation_id' => (string) Str::uuid()]);
    $second = $service->recordReceipt($this->sale->refresh(), $this->receivingShift, $this->collector, $secondInput);
    expect($second->id)->not->toBe($first->id)
        ->and($second->received_amount)->toBe('100.00')
        ->and($second->settlement_rounding)->toBe('0.00')
        ->and($second->excess_amount)->toBe('100.00')
        ->and($second->monetary_precision)->toBe(3)
        ->and($second->sales_order_payment_id)->toBeNull()
        ->and($second->cash_register_shift_id)->toBe($this->receivingShift->id)
        ->and(foundationReceiptEvidence($service->recordReceipt($this->sale->refresh(), $this->receivingShift, $this->collector, $secondInput)))
        ->toEqual(foundationReceiptEvidence($second))
        ->and(foundationSaleState($this->sale, $this->receivingShift))->toBe($settled);
});

it('rejects invalid receipt evidence without changing the sale or drawer', function (array $overrides): void {
    $before = foundationSaleState($this->sale, $this->receivingShift);
    expect(fn () => app(SalesOrderService::class)->recordReceipt(
        $this->sale, $this->receivingShift, $this->collector, foundationReceiptInput($overrides),
    ))->toThrow(InvalidArgumentException::class);
    expect(foundationSaleState($this->sale, $this->receivingShift))->toBe($before);
})->with([
    'card' => [['payment_method' => 'credit_card']],
    'transfer' => [['payment_method' => 'transfer']],
    'unconfirmed QR with reference' => [['qr_confirmed' => false, 'reference' => 'not evidence of confirmation']],
    'invalid operation identity' => [['operation_id' => 'not-a-uuid']],
    'zero amount' => [['received_amount' => '0.00']],
    'negative amount' => [['received_amount' => '-10.00']],
    'numeric instead of exact string' => [['received_amount' => 80]],
    'exponent instead of plain decimal' => [['received_amount' => '8e1']],
    'overprecise amount' => [['received_amount' => '10.126']],
    'overflow' => [['received_amount' => '10000000000.00']],
    'missing date' => [['effective_business_date' => null]],
    'invalid civil date' => [['effective_business_date' => '2026-06-31']],
    'future date' => [['effective_business_date' => '2026-06-17']],
    'future time on the current date' => [['effective_at' => '2026-06-16T00:30:01-04:00']],
    'time without offset' => [['effective_at' => '2026-06-16T00:20:00']],
    'cash received before current shift, on same business day' => [[
        'payment_method' => 'cash', 'effective_at' => '2026-06-16T00:04:59-04:00', 'tendered_amount' => '80.00',
    ]],
    'insufficient tender' => [['payment_method' => 'cash', 'tendered_amount' => '79.99']],
    'cash excess' => [['payment_method' => 'cash', 'received_amount' => '100.00', 'tendered_amount' => '100.00']],
]);

it('rejects future civil dates before local midnight even when UTC has crossed midnight', function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-06-16T03:59:59Z'));
    $this->receivingShift->update(['opened_at' => '2026-06-16 03:00:00', 'business_date' => '2026-06-15']);
    $before = foundationSaleState($this->sale, $this->receivingShift);
    $service = app(SalesOrderService::class);
    $input = foundationReceiptInput();
    expect(fn () => $service->recordReceipt($this->sale, $this->receivingShift, $this->collector, $input))
        ->toThrow(InvalidArgumentException::class);
    expect(foundationSaleState($this->sale, $this->receivingShift))->toBe($before);

    $this->travelTo(CarbonImmutable::parse('2026-06-16T04:00:00Z'));
    $receipt = $service->recordReceipt($this->sale, $this->receivingShift, $this->collector, $input);
    expect($receipt->effective_business_date)->toBe('2026-06-16')
        ->and($receipt->effective_at)->toBeNull()
        ->and($receipt->registered_at->toISOString())->toBe('2026-06-16T04:00:00.000000Z')
        ->and($this->sale->payments()->sole()->amount)->toBe('80.00');
});

it('enforces sale and receiving shift eligibility even for a direct collection call', function (string $guard, string $method): void {
    match ($guard) {
        'consultation only' => $this->collector->revokePermissionTo(Grant::SALES_MANAGE),
        'management without consultation' => $this->collector->revokePermissionTo(Grant::SALES_VIEW),
        'colleague sale without view all' => $this->sale->update(['user_id' => User::factory()->create()->id]),
        'unassigned sale store' => $this->sale->update(['store_id' => Store::factory()->create()->id]),
        'closed shift' => $this->receivingShift->update([
            'status' => CashRegisterShiftStatus::CLOSED, 'closed_at' => '2026-06-16 04:20:00',
        ]),
        'other collector shift' => $this->receivingShift->update(['user_id' => User::factory()->create()->id]),
        'unassigned receiving store' => $this->receivingShift->register()->firstOrFail()->update(['store_id' => Store::factory()->create()->id]),
        'inactive receiving store' => $this->receivingStore->update(['status' => 'inactive']),
        'draft sale' => $this->sale->update(['status' => SalesOrderStatus::DRAFT, 'fulfilled_at' => null]),
        'cancelled sale' => $this->sale->update(['status' => SalesOrderStatus::CANCELLED]),
        default => throw new LogicException("Unknown receipt eligibility fixture: {$guard}"),
    };
    $before = foundationSaleState($this->sale, $this->receivingShift);

    try {
        app(SalesOrderService::class)->recordReceipt($this->sale, $this->receivingShift, $this->collector, foundationReceiptInput([
            'payment_method' => $method, 'tendered_amount' => $method === 'cash' ? '80.00' : null,
        ]));
        $this->fail('The direct receipt call accepted an ineligible sale or shift.');
    } catch (HttpException $e) {
        expect($e->getStatusCode())->toBe(403);
    } catch (InvalidArgumentException $e) {
        expect($e->getMessage())->not->toBeEmpty();
    }
    expect(foundationSaleState($this->sale, $this->receivingShift))->toBe($before);
})->with([
    ['consultation only', 'qr'],
    ['management without consultation', 'cash'],
    ['colleague sale without view all', 'qr'],
    ['unassigned sale store', 'cash'],
    ['closed shift', 'cash'],
    ['closed shift', 'qr'],
    ['other collector shift', 'cash'],
    ['other collector shift', 'qr'],
    ['unassigned receiving store', 'qr'],
    ['inactive receiving store', 'cash'],
    ['draft sale', 'qr'],
    ['cancelled sale', 'cash'],
]);

it('preserves unproven legacy QR application and the flagged legacy cash fallback without assigning new evidence', function (): void {
    $this->sale->update(['total' => '140.00', 'sub_total' => '140.00', 'cash_register_shift_id' => $this->receivingShift->id]);
    $qr = SalesOrderPayment::factory()->for($this->sale)->for($this->collector, 'user')->create([
        'payment_method' => PaymentMethod::QR, 'amount' => '100.00', 'created_at' => now(),
    ]);
    $cash = SalesOrderPayment::factory()->for($this->sale)->for($this->collector, 'user')->for($this->receivingShift)->create([
        'payment_method' => PaymentMethod::CASH, 'amount' => '20.00',
    ]);
    $reconciliation = app(CashRegisterShiftService::class)->reconciliation($this->receivingShift);

    expect($this->sale->refresh()->exactAppliedAmount()->toString())->toBe('120.00')
        ->and($this->sale->exactOutstandingBalance()->toString())->toBe('20.00')
        ->and($qr->refresh()->cash_register_shift_id)->toBeNull()
        ->and($qr->receiving_store_id)->toBeNull()
        ->and($qr->effective_at)->toBeNull()
        ->and($qr->effective_business_date)->toBeNull()
        ->and($cash->refresh()->received_amount)->toBeNull()
        ->and($this->receivingShift->salesOrderPayments()->sole()->id)->toBe($cash->id)
        ->and($reconciliation['has_missing_receipt_evidence'])->toBeTrue()
        ->and($reconciliation['cash_sales_count'])->toBe(1)
        ->and($reconciliation['exact']['cash_sales'])->toBe('20.00')
        ->and($reconciliation['exact']['expected_closing'])->toBe('70.00');
});

it('reassigns a proven Monday date-only QR registered on Tuesday without a new shift or cash effect', function (): void {
    $source = $this->sale;
    $target = SalesOrder::factory()->for($source->customer()->firstOrFail())->for($this->collector)->for($this->receivingStore)->create([
        'status' => SalesOrderStatus::VALIDATED, 'total' => '90.00', 'sub_total' => '90.00',
    ]);
    $receipt = app(SalesOrderService::class)->recordReceipt($source, $this->receivingShift, $this->collector, foundationReceiptInput([
        'received_amount' => '90.00', 'effective_business_date' => '2026-06-15',
    ]));
    $original = foundationReceiptEvidence($receipt);
    $this->receivingShift->update(['status' => CashRegisterShiftStatus::CLOSED, 'closed_at' => '2026-06-16 04:40:00']);
    $drawer = app(CashRegisterShiftService::class)->reconciliation($this->receivingShift->refresh());
    $corrector = User::factory()->create()->givePermissionTo(
        Grant::SALES_VIEW, Grant::SALES_VIEW_ALL, Grant::SALES_MANAGE, Grant::SALES_CORRECT_RECEIPT,
        Grant::SHIFTS_VIEW, Grant::SHIFTS_VIEW_ALL,
    );
    $corrector->stores()->attach($this->receivingStore);
    $this->travelTo(CarbonImmutable::parse('2026-06-16T04:50:00Z'));
    $service = app(ReceiptReassignmentService::class);
    $paymentId = $receipt->sales_order_payment_id ?? throw new LogicException('Expected a positive sale application for the QR receipt.');
    $service->reassign($corrector, $source, $paymentId, $target->id, 'QR was applied to the wrong sale.');

    $history = $service->saleHistory($corrector, $source->refresh());
    expect($source->exactOutstandingBalance()->toString())->toBe('90.00')
        ->and($source->fulfilled_at?->toISOString())->toBe('2026-06-15T20:00:00.000000Z')
        ->and($target->refresh()->exactOutstandingBalance()->isZero())->toBeTrue()
        ->and($source->payments()->sole()->id)->toBe($receipt->sales_order_payment_id)
        ->and($target->payments()->count())->toBe(0)
        ->and($history)->toHaveCount(1)
        ->and($history[0]['original']['status'])->toBe('annulled')
        ->and($history[0]['replacement']['sales_order_id'])->toBe($target->id)
        ->and($history[0]['replacement']['applied_amount'])->toBe('90.00')
        ->and($history[0]['actor_id'])->toBe($corrector->id)
        ->and($history[0]['receipt']['collector_id'])->toBe($this->collector->id)
        ->and($history[0]['receipt']['effective_business_date'])->toBe('2026-06-15')
        ->and($history[0]['receipt']['effective_at'])->toBeNull()
        ->and($history[0]['receipt']['registered_at'])->toBe('2026-06-16T04:30:00.000000Z')
        ->and($history[0]['registered_at'])->toBe('2026-06-16T04:50:00.000000Z')
        ->and(foundationReceiptEvidence($receipt->refresh()))->toEqual($original)
        ->and(app(CashRegisterShiftService::class)->reconciliation($this->receivingShift->refresh()))->toBe($drawer)
        ->and($this->receivingShift->movements()->count())->toBe(0);
});

it('reassigns a linked date-only receipt using proven custody without changing its receipt or drawer', function (
    string $method, string $effectiveDate, string $registeredAt, string $closedAt, string $cashSales,
): void {
    $source = $this->sale;
    $target = SalesOrder::factory()->for($source->customer()->firstOrFail())->for($this->collector)->for($this->receivingStore)->create([
        'status' => SalesOrderStatus::VALIDATED, 'total' => '90.00', 'sub_total' => '90.00',
    ]);
    $this->travelTo(CarbonImmutable::parse($registeredAt));
    $receipt = app(SalesOrderService::class)->recordReceipt($source, $this->receivingShift, $this->collector, foundationReceiptInput([
        'payment_method' => $method, 'received_amount' => '90.00', 'effective_business_date' => $effectiveDate,
        'qr_confirmed' => $method === 'qr',
    ]))->refresh();
    $original = foundationReceiptEvidence($receipt);
    $payment = $source->payments()->sole();
    $this->receivingShift->update(['status' => CashRegisterShiftStatus::CLOSED, 'closed_at' => CarbonImmutable::parse($closedAt)]);
    $shift = $this->receivingShift->refresh();
    $drawer = app(CashRegisterShiftService::class)->reconciliation($shift);
    expect($receipt->effective_at)->toBeNull()
        ->and($receipt->effective_business_date)->toBe($effectiveDate)
        ->and($receipt->registered_at->toISOString())->toBe($registeredAt)
        ->and($receipt->sales_order_payment_id)->toBe($payment->id)
        ->and($shift->closed_at?->toISOString())->toBe($closedAt)
        ->and($drawer['exact']['cash_sales'])->toBe($cashSales)
        ->and($source->refresh()->exactOutstandingBalance()->isZero())->toBeTrue()
        ->and($target->exactOutstandingBalance()->toString())->toBe('90.00');
    if ($method === 'qr') {
        expect($receipt->confirmed_at?->toISOString())->toBe($registeredAt);
    }

    $corrector = User::factory()->create()->givePermissionTo(
        Grant::SALES_VIEW, Grant::SALES_VIEW_ALL, Grant::SALES_MANAGE, Grant::SALES_CORRECT_RECEIPT,
        Grant::SHIFTS_VIEW, Grant::SHIFTS_VIEW_ALL,
    );
    $corrector->stores()->attach($this->receivingStore);
    $this->travelTo(CarbonImmutable::parse('2026-06-16T04:50:00Z'));
    app(ReceiptReassignmentService::class)->reassign($corrector, $source, $payment->id, $target->id, 'Receipt was applied to the wrong sale.');

    expect($source->refresh()->exactOutstandingBalance()->toString())->toBe('90.00')
        ->and($target->refresh()->exactOutstandingBalance()->isZero())->toBeTrue()
        ->and($source->payments()->sole()->id)->toBe($payment->id)
        ->and($target->payments()->count())->toBe(0)
        ->and(foundationReceiptEvidence($receipt->refresh()))->toEqual($original)
        ->and($shift->refresh()->closed_at?->toISOString())->toBe($closedAt)
        ->and(app(CashRegisterShiftService::class)->reconciliation($shift))->toBe($drawer)
        ->and($shift->movements()->count())->toBe(0);
})->with([
    'cash without a known hour' => ['cash', '2026-06-16', '2026-06-16T04:30:00.000000Z', '2026-06-16T04:40:00.000000Z', '90.00'],
    'QR registered in the same second as close' => ['qr', '2026-06-15', '2026-06-16T04:30:00.123456Z', '2026-06-16T04:30:00.000000Z', '0.00'],
]);
