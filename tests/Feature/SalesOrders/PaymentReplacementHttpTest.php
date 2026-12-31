<?php

declare(strict_types=1);

use App\Enums\PermissionsEnum as Grant;
use App\Enums\SalesOrderOrigin;
use App\Enums\SalesOrderStatus;
use App\Models\Batch;
use App\Models\CashRegister;
use App\Models\CashRegisterShift;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\SalesOrder;
use App\Models\SalesOrderItem;
use App\Models\SalesOrderPayment;
use App\Models\SalesPaymentReplacement;
use App\Models\Setting;
use App\Models\Store;
use App\Models\User;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use Database\Seeders\SettingsSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Spatie\Activitylog\Models\Activity;

use function Pest\Laravel\get;
use function Pest\Laravel\post;

function replacementUrl(SalesOrder $sale, SalesOrderPayment $root): string
{
    // Use the actual HTTP path while the A3 base has no named A1 route.
    return "/sales-orders/{$sale->id}/payments/{$root->id}/replacement";
}

/** @return array{operation_id: string, expected_version: int, mode: string, reason: string, received_amount: string, evidence: string} */
function replacementInput(string $mode = 'open', int $version = 0, string $amount = '40.00'): array
{
    return [
        'operation_id' => (string) Str::uuid(), 'expected_version' => $version, 'mode' => $mode,
        'reason' => 'The receipt amount was entered incorrectly.', 'received_amount' => $amount,
        'evidence' => "Verified {$amount} against the signed receiving record A1-{$version} for the original receipt.",
    ];
}

/** @return TestResponse<Illuminate\Http\Response> */
function replacementSalePage(SalesOrder $sale): TestResponse
{
    return get(route('sales-orders.show', $sale))->assertOk()->assertInertia();
}

/** @return TestResponse<Illuminate\Http\Response> */
function replacementShiftPage(CashRegisterShift $shift): TestResponse
{
    return get(route('shifts.show', $shift))->assertOk()->assertInertia();
}

function replacementCollect(SalesOrder $sale, ?UploadedFile $qrProof = null): SalesOrderPayment
{
    post(route('sales-orders.pay', $sale), [
        'operation_id' => (string) Str::uuid(), 'effective_business_date' => '2026-12-22',
        'amount' => '60.00', 'payment_method' => $qrProof === null ? 'cash' : 'qr',
        ...($qrProof === null ? ['tendered_amount' => '60.00'] : [
            'qr_confirmed' => true, 'reference' => 'Provider confirmation A1-QR', 'proof' => $qrProof,
        ]),
    ])->assertRedirect(route('sales-orders.show', $sale))->assertSessionHasNoErrors();

    $root = $sale->payments()->sole();
    $order = replacementSalePage($sale)->inertiaProps('order');
    expect($order['exact'])->toMatchArray(['total' => '150.00', 'applied_amount' => '60.00', 'outstanding_balance' => '90.00'])
        ->and($order['payment_status'])->toBe('partially_paid')->and($order['status'])->toBe('fulfilled')
        ->and($order['payments'])->toHaveCount(1)
        ->and($order['payments'][0]['exact'])->toMatchArray([
            'received_amount' => '60.00', 'change_amount' => '0.00', 'excess_amount' => '0.00', 'monetary_precision' => 2,
        ]);

    return $root;
}

/** @param array{operation_id: string, expected_version: int, mode: string, reason: string, received_amount: string, evidence: string} $input */
function seedLegacyReplacement(SalesOrder $sale, SalesOrderPayment $root, User $actor, array $input, ?SalesOrderPayment $predecessor = null): void
{
    $predecessor ??= $root;
    $receipt = $root->collectionReceipt()->sole();
    $replacement = $sale->payments()->create(Arr::only($root->getAttributes(), [
        'user_id', 'cash_register_shift_id', 'receiving_store_id', 'payment_method',
        'effective_business_date', 'effective_at', 'reference', 'monetary_precision',
    ]) + [
        'amount' => $input['received_amount'], 'received_amount' => $input['received_amount'],
        'settlement_rounding' => '0.00', 'excess_amount' => '0.00', 'change_amount' => '0.00',
    ]);
    $link = SalesPaymentReplacement::query()->create([
        'root_payment_id' => $root->id, 'predecessor_payment_id' => $predecessor->id, 'replacement_payment_id' => $replacement->id,
        'sales_receipt_id' => $receipt->id, 'cash_register_shift_id' => $receipt->cash_register_shift_id,
        'actor_id' => $actor->id, 'version' => $input['expected_version'] + 1,
        ...Arr::only($input, ['operation_id', 'mode', 'reason', 'evidence']),
    ]);
    foreach (['charge' => $predecessor, 'payment' => $replacement] as $type => $payment) {
        $sale->receivableEntries()->create([
            'customer_id' => $sale->customer_id, 'user_id' => $actor->id, 'type' => $type,
            'amount' => $payment->amount, 'sales_order_payment_id' => $payment->id, 'sales_payment_replacement_id' => $link->id,
        ]);
    }
}

/** @return array<string, mixed> */
function replacementPhysicalState(): array
{
    $state = [];
    foreach (['cash_register_movements', 'batches', 'sales_order_items', 'sales_order_stock_allocations', 'stock_adjustments'] as $table) {
        $state[$table] = DB::table($table)->orderBy('id')->get()->map(fn (object $row): array => (array) $row)->all();
    }

    return $state;
}

/** @return array<string, mixed> */
function replacementFinancialState(SalesOrder $sale): array
{
    // Supplement public output with persistence checks for side effects that have no public counter.
    return replacementPhysicalState() + [
        'sale' => $sale->refresh()->getRawOriginal(),
        'payments' => $sale->payments()->orderBy('id')->get()->map->getRawOriginal()->all(),
        'receipts' => $sale->receipts()->orderBy('id')->get()->map->getRawOriginal()->all(),
        'ledger' => $sale->customer()->sole()->receivableEntries()->orderBy('id')->get()->map->getRawOriginal()->all(),
        'shifts' => CashRegisterShift::query()->orderBy('id')->get()->map->getRawOriginal()->all(),
        'audit_count' => Activity::query()->count(),
        'proof_files' => Storage::disk('local')->allFiles(),
    ];
}

/** @return array<string, mixed> */
function replacementPublicState(SalesOrder $sale, CashRegisterShift $shift): array
{
    $page = replacementSalePage($sale);
    $shiftPage = replacementShiftPage($shift);

    return [
        'order' => $page->inertiaProps('order'),
        'A3' => $page->inertiaProps('paymentAnnulments'),
        'QR evidence' => $page->inertiaProps('receiptDocumentation'),
        'reassignment' => $page->inertiaProps('reassignable_receipt_ids'),
        'shift' => $shiftPage->inertiaProps('shift'),
        'reconciliation' => $shiftPage->inertiaProps('reconciliation'),
        'shift corrections' => $shiftPage->inertiaProps('receipt_corrections'),
    ];
}

/** @return array<array-key, mixed> */
function replacementRows(mixed $rows): array
{
    if (! is_array($rows)) {
        throw new LogicException('Expected rows in the Inertia response.');
    }

    return $rows;
}

/**
 * @param  array<string, mixed>  $before
 * @param  list<string>  $amounts
 */
function assertReplacementSale(SalesOrder $sale, array $before, array $amounts, string $balance): int
{
    $order = replacementSalePage($sale)->inertiaProps('order');
    $payments = collect(replacementRows($order['payments']));
    $active = $payments->where('application_status', 'active')->sole();
    $root = $before['payments'][0];
    $original = $payments->firstWhere('id', $root['id']);
    $commercial = ['status', 'customer_id', 'store_id', 'fulfilled_at', 'fulfilled_by', 'completed_at', 'items'];
    $custody = ['user_id', 'cash_register_shift_id', 'receiving_store_id', 'effective_business_date', 'effective_at', 'payment_method'];
    $ledger = $sale->receivableEntries()->get()->reduce(
        function (BigDecimal $sum, $entry): BigDecimal {
            $amount = $entry->amount ?? throw new LogicException('A receivable entry must have an amount.');

            return $entry->type === 'charge' ? $sum->plus($amount) : $sum->minus($amount);
        },
        BigDecimal::zero(),
    );
    expect($order['exact'])->toMatchArray([
        'total' => '150.00', 'applied_amount' => end($amounts), 'outstanding_balance' => $balance,
    ])->and($order['payment_status'])->toBe('partially_paid')
        ->and(Arr::only($order, $commercial))->toBe(Arr::only($before, $commercial))
        ->and($ledger->toScale(2)->toString())->toBe($balance)
        ->and($payments->count())->toBe(count($amounts))
        ->and($payments->where('application_status', 'annulled')->pluck('exact.received_amount')->sort()->values()->all())
        ->toBe(collect(array_slice($amounts, 0, -1))->sort()->values()->all())
        ->and($original)->toMatchArray(Arr::only($root, [...$custody, 'created_at', 'reference', 'exact']))
        ->and(Arr::only($active, $custody))->toBe(Arr::only($root, $custody))
        ->and($active['exact'])->toMatchArray([
            'received_amount' => end($amounts), 'amount' => end($amounts), 'change_amount' => '0.00',
            'settlement_rounding' => '0.00', 'excess_amount' => '0.00', 'monetary_precision' => 2,
        ]);
    foreach ($before['receipts'] as $receipt) {
        expect(collect(replacementRows($order['receipts']))->firstWhere('id', $receipt['id']))->toBe($receipt);
    }

    return $active['id'];
}

/** @param array<string, mixed> $input */
function assertReplacementLink(mixed $history, array $input, int $predecessor, int $successor, User $actor): void
{
    expect(collect(replacementRows($history))->where('operation_id', $input['operation_id'])->sole())->toMatchArray([
        'payment_id' => $predecessor, 'replacement_payment_id' => $successor, 'actor_id' => $actor->id,
        'reason' => $input['reason'], 'evidence' => $input['evidence'], 'registered_at' => now()->toISOString(),
    ]);
}

/**
 * @pest-property Store $store
 * @pest-property User $collector
 * @pest-property User $corrector
 * @pest-property CashRegisterShift $shift
 * @pest-property SalesOrder $sale
 */
beforeEach(function (): void {
    config(['app.key' => 'base64:' . base64_encode(str_repeat('t', 32))]);
    $this->withoutVite();
    $this->seed(SettingsSeeder::class);
    Storage::fake('local');
    Setting::set('decimal_precision', '2');
    Setting::set('timezone', 'America/La_Paz');
    $this->travelTo(CarbonImmutable::parse('2026-12-22T13:05:00Z'));

    $this->store = Store::factory()->create(['status' => 'active']);
    $this->collector = User::factory()->create()->givePermissionTo(
        Grant::SALES_VIEW, Grant::SALES_MANAGE, Grant::SHIFTS_VIEW, Grant::SHIFTS_OPEN, Grant::SHIFTS_CLOSE, Grant::SHIFTS_MANAGE,
    );
    $this->collector->stores()->attach($this->store);
    $this->corrector = User::factory()->create()->givePermissionTo(
        Grant::SALES_MANAGE, Grant::SALES_CORRECT_RECEIPT, Grant::SALES_VIEW, Grant::SALES_VIEW_ALL,
        Grant::SHIFTS_VIEW, Grant::SHIFTS_VIEW_ALL,
    );
    $this->corrector->stores()->attach($this->store);
    $register = CashRegister::factory()->for($this->store)->create();
    $this->actingAs($this->collector)->post(route('shifts.open'), [
        'cash_register_id' => $register->id, 'opening_balance' => '50.00',
    ])->assertRedirect(route('shifts'))->assertSessionHasNoErrors();
    $this->shift = $register->currentShift()->sole();

    $this->sale = SalesOrder::factory()->for($this->collector)->for($this->store)->create([
        'origin' => SalesOrderOrigin::ADMINISTRATION, 'status' => SalesOrderStatus::FULFILLED,
        'fulfilled_at' => '2026-12-21 20:00:00', 'fulfilled_by' => $this->collector->id,
        'sub_total' => '150.00', 'total' => '150.00', 'monetary_precision' => 2,
    ]);
    $item = SalesOrderItem::factory()->for($this->sale)->for(ProductVariant::factory()->for(Product::factory()))->create([
        'quantity' => 1, 'conversion_factor' => 1, 'unit_price' => '150.00', 'line_total' => '150.00',
    ]);
    $batch = Batch::factory()->for($this->store)->for($item->productVariant()->sole())->create([
        'initial_quantity' => 10, 'remaining_quantity' => 9, 'sold_quantity' => 1,
    ]);
    $item->stockAllocations()->create(['batch_id' => $batch->id, 'quantity' => 1, 'unit_cost' => '2.00']);
    $this->sale->receivableEntries()->create([
        'customer_id' => $this->sale->customer_id, 'user_id' => $this->collector->id, 'type' => 'charge', 'amount' => '150.00',
    ]);
});

it('does not expose the dedicated amount replacement write to an authorized corrector', function (): void {
    $root = replacementCollect($this->sale);
    $show = route('sales-orders.show', $this->sale);
    $this->actingAs($this->corrector);
    $before = replacementFinancialState($this->sale);
    $public = replacementPublicState($this->sale, $this->shift);

    $this->from($show)->post(replacementUrl($this->sale, $root), replacementInput())->assertNotFound();
    expect(replacementFinancialState($this->sale))->toBe($before)
        ->and(replacementPublicState($this->sale, $this->shift))->toBe($public);
});

it('reads every legacy cash replacement version with exact historical amounts and review totals', function (): void {
    $sale = $this->sale;
    $root = replacementCollect($sale);
    $this->travel(10)->minutes();
    $oldReview = reviewShiftCount($this->shift, '110.00')->assertJsonPath('data.exact.cash_sales', '60.00')
        ->assertJsonPath('data.cash_sales_count', 1);
    $reportedBefore = $this->get(route('home'))->assertOk()->assertInertia()->inertiaProps('dashboard.collections');
    expect($reportedBefore['exact']['total'])->toBe('60')
        ->and($reportedBefore['methods'])->toHaveCount(1)
        ->and($reportedBefore['methods'][0]['method'])->toBe('cash');
    Setting::set('decimal_precision', '4');
    $this->actingAs($this->corrector);
    expect($this->corrector->shifts()->exists())->toBeFalse();
    $before = replacementSalePage($sale)->inertiaProps('order');
    $physical = replacementPhysicalState();
    $first = replacementInput();

    seedLegacyReplacement($sale, $root, $this->corrector, $first);
    $forty = assertReplacementSale($sale, $before, ['60.00', '40.00'], '110.00');
    assertReplacementLink(replacementSalePage($sale)->inertiaProps('order.receipt_corrections'), $first, $root->id, $forty, $this->corrector);
    expect(replacementPhysicalState())->toBe($physical);

    $this->actingAs($this->collector);
    $this->patchJson(route('shifts.close', $this->shift), [
        'closing_balance' => '110.00', 'review_token' => $oldReview->json('data.review_token'),
    ], ['Prefer' => 'return=representation'])->assertUnprocessable()->assertExactJson([
        'message' => 'The cash breakdown changed or has not been reviewed. Refresh it and confirm the close again.',
    ]);
    $review40 = reviewShiftCount($this->shift, '90.00')->assertJsonPath('data.exact.expected_closing', '90.00')
        ->assertJsonPath('data.exact.cash_sales', '40.00')->assertJsonPath('data.cash_sales_count', 1);
    $reportedAfter = $this->get(route('home'))->assertOk()->assertInertia()->inertiaProps('dashboard.collections');
    expect($reportedAfter['exact']['total'])->toBe('40')
        ->and($reportedAfter['methods'])->toHaveCount(1)
        ->and($reportedAfter['methods'][0]['method'])->toBe('cash')
        ->and($reportedAfter['methods'][0]['exact']['amount'])->toBe('40');

    $this->actingAs($this->corrector);
    $second = replacementInput(version: 1, amount: '35.00');
    seedLegacyReplacement($sale, $root, $this->corrector, $second, $sale->payments()->whereKey($forty)->sole());
    $thirtyFive = assertReplacementSale($sale, $before, ['60.00', '40.00', '35.00'], '115.00');
    assertReplacementLink(replacementSalePage($sale)->inertiaProps('order.receipt_corrections'), $second, $forty, $thirtyFive, $this->corrector);
    expect(replacementPhysicalState())->toBe($physical);
    $this->actingAs($this->collector);
    $fresh = reviewShiftCount($this->shift, '85.00')->assertJsonPath('data.exact.expected_closing', '85.00')
        ->assertJsonPath('data.exact.cash_sales', '35.00')->assertJsonPath('data.cash_sales_count', 1);
    expect($fresh->json('data.review_token'))->not->toBe($review40->json('data.review_token'));
});

it('reads a legacy QR replacement in its original review without cash or proof changes', function (): void {
    $proof = UploadedFile::fake()->image('a1-confirmed-qr.png', 3, 3);
    $root = replacementCollect($this->sale, $proof);
    $receipt = $this->sale->receipts()->sole();
    expect($receipt->confirmed_at)->not->toBeNull();
    expect($this->get(route('sales-orders.receipts.proof', [$this->sale, $receipt]))->assertOk()->streamedContent())->toBe($proof->get());
    $oldReview = reviewShiftCount($this->shift, '50.00')->assertJsonPath('data.exact.cash_sales', '0.00')
        ->assertJsonPath('data.cash_sales_count', 0)
        ->assertJsonPath('data.qr_receipts', [['receipt_id' => $receipt->id, 'received_amount' => '60.00']]);
    $before = replacementSalePage($this->sale)->inertiaProps('order');
    $physical = replacementPhysicalState();
    $this->collector->givePermissionTo(Grant::SALES_CORRECT_RECEIPT); // Own sale and own receiving shift; no colleague grants.
    $this->travel(10)->minutes();
    $input = array_replace(replacementInput(), ['evidence' => 'Verified 40.00 against the provider transaction statement for confirmation A1-QR.']);

    seedLegacyReplacement($this->sale, $root, $this->collector, $input);
    assertReplacementSale($this->sale, $before, ['60.00', '40.00'], '110.00');
    expect($this->get(route('sales-orders.receipts.proof', [$this->sale, $receipt]))->assertOk()->streamedContent())->toBe($proof->get());
    $this->patchJson(route('shifts.close', $this->shift), [
        'closing_balance' => '50.00', 'review_token' => $oldReview->json('data.review_token'),
        'qr_review' => ['attested' => true, 'pending' => []],
    ], ['Prefer' => 'return=representation'])->assertUnprocessable()->assertExactJson([
        'message' => 'The cash breakdown changed or has not been reviewed. Refresh it and confirm the close again.',
    ]);
    $fresh = reviewShiftCount($this->shift, '50.00')->assertJsonPath('data.exact.expected_closing', '50.00')
        ->assertJsonPath('data.exact.cash_sales', '0.00')->assertJsonPath('data.cash_sales_count', 0);
    expect(array_column($fresh->json('data.qr_receipts'), 'received_amount'))->toBe(['40.00'])
        ->and($fresh->json('data.review_token'))->not->toBe($oldReview->json('data.review_token'))
        ->and(replacementPhysicalState())->toBe($physical);
});

it('reads an existing historical replacement without changing either shift', function (): void {
    $sale = $this->sale;
    $root = replacementCollect($sale);
    $this->travel(10)->minutes();
    $review = reviewShiftCount($this->shift, '110.00')->assertJsonPath('data.exact.expected_closing', '110.00');
    $this->patchJson(route('shifts.close', $this->shift), [
        'closing_balance' => '110.00', 'review_token' => $review->json('data.review_token'),
    ], ['Prefer' => 'return=representation'])->assertOk()->assertJsonPath('data.status', 'closed');
    $this->travel(1)->days();
    $this->post(route('shifts.open'), [
        'cash_register_id' => $this->shift->cash_register_id, 'opening_balance' => '25.00',
    ])->assertRedirect(route('shifts'))->assertSessionHasNoErrors();
    $current = $this->shift->register()->sole()->currentShift()->sole();
    reviewShiftCount($current, '25.00')->assertJsonPath('data.exact.expected_closing', '25.00')->assertJsonPath('data.cash_sales_count', 0);
    $this->actingAs($this->corrector);
    expect($this->corrector->shifts()->exists())->toBeFalse();
    $public = replacementPublicState($sale, $this->shift);
    expect($public['reconciliation']['has_frozen_breakdown'])->toBeTrue()
        ->and($public['reconciliation']['exact']['cash_sales'])->toBe('60.00');
    $before = replacementFinancialState($sale);

    $historical = replacementInput('historical');
    seedLegacyReplacement($sale, $root, $this->corrector, $historical);
    $forty = assertReplacementSale($sale, $public['order'], ['60.00', '40.00'], '110.00');
    $frozen = replacementShiftPage($this->shift);
    expect($frozen->inertiaProps('shift'))->toBe($public['shift'])
        ->and($frozen->inertiaProps('reconciliation'))->toBe($public['reconciliation'])
        ->and(replacementFinancialState($sale)['shifts'])->toBe($before['shifts'])
        ->and(replacementPhysicalState())->toBe(Arr::only($before, array_keys(replacementPhysicalState())));
    assertReplacementLink($frozen->inertiaProps('receipt_corrections'), $historical, $root->id, $forty, $this->corrector);
    expect(collect(replacementRows(replacementShiftPage($current)->inertiaProps('receipt_corrections')))->firstWhere('operation_id', $historical['operation_id']))->toBeNull();
    $this->actingAs($this->collector);
    reviewShiftCount($current, '25.00')->assertJsonPath('data.exact.expected_closing', '25.00')->assertJsonPath('data.cash_sales_count', 0);
});

it('keeps only the current application active in Detail when Edit redirects a delivered sale', function (): void {
    $root = replacementCollect($this->sale);
    $edit = route('sales-orders.edit', $this->sale);
    $show = route('sales-orders.show', $this->sale);
    get($edit)->assertRedirect($show)->assertSessionHasNoErrors();
    $before = get($show)->assertOk()->assertInertia()->inertiaProps('order');
    expect(collect(replacementRows($before['payments']))->sole())->toMatchArray([
        'id' => $root->id, 'application_status' => 'active',
    ])->and($before['exact']['outstanding_balance'])->toBe('90.00');

    seedLegacyReplacement($this->sale, $root, $this->corrector, replacementInput());

    $this->actingAs($this->collector)->get($edit)->assertRedirect($show)->assertSessionHasNoErrors();
    $order = get($show)->assertOk()->assertInertia()->inertiaProps('order');
    $payments = collect(replacementRows($order['payments']));
    expect($payments)->toHaveCount(2)
        ->and($payments->firstWhere('id', $root->id))->toMatchArray(['application_status' => 'annulled'])
        ->and($payments->where('application_status', 'active')->sole()['exact']['received_amount'])->toBe('40.00')
        ->and($order['exact']['outstanding_balance'])->toBe('110.00');
});

it('preserves proof and amount for an unconfirmed legacy QR without adding it to close review', function (): void {
    $proof = UploadedFile::fake()->image('a1-unverified.png', 3, 3);
    $root = replacementCollect($this->sale, $proof);
    $receipt = $this->sale->receipts()->sole();
    $receipt->forceFill(['confirmed_at' => null])->save();
    $before = replacementFinancialState($this->sale);
    $this->actingAs($this->corrector);
    $page = replacementSalePage($this->sale);
    expect($page->inertiaProps('order.receipts.0'))->toMatchArray([
        'id' => $receipt->id, 'sales_order_payment_id' => $root->id,
        'received_amount' => '60.00', 'confirmed_at' => null,
    ])->and($page->inertiaProps('order.exact.outstanding_balance'))->toBe('90.00');
    expect($this->get(route('sales-orders.receipts.proof', [$this->sale, $receipt]))->assertOk()->streamedContent())->toBe($proof->get());
    $this->actingAs($this->collector);
    $review = reviewShiftCount($this->shift, '50.00');
    expect($review->json('data.qr_receipts') ?? [])->toBeArray()->toBeEmpty()
        ->and(replacementFinancialState($this->sale))->toBe($before);
});
