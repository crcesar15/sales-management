<?php

declare(strict_types=1);

use App\Enums\PermissionsEnum as Grant;
use App\Enums\SalesOrderOrigin;
use App\Enums\SalesOrderPaymentStatus;
use App\Enums\SalesOrderStatus;
use App\Models\CashRegister;
use App\Models\CashRegisterShift;
use App\Models\Customer;
use App\Models\ReceiptReassignment;
use App\Models\SalesOrder;
use App\Models\SalesOrderPayment;
use App\Models\SalesPaymentReplacement;
use App\Models\Setting;
use App\Models\Store;
use App\Models\User;
use Carbon\CarbonImmutable;
use Database\Seeders\SettingsSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

use function Pest\Laravel\get;
use function Pest\Laravel\post;

function openReassignmentUrl(SalesOrder $sale, SalesOrderPayment $payment): string
{
    return "/sales-orders/{$sale->id}/payments/{$payment->id}/reassignment/open";
}

function openReassignmentCorrector(Store $store): User
{
    $actor = User::factory()->create()->givePermissionTo(
        Grant::SALES_VIEW, Grant::SALES_VIEW_ALL, Grant::SALES_MANAGE, Grant::SALES_CORRECT_RECEIPT,
        Grant::SHIFTS_VIEW, Grant::SHIFTS_VIEW_ALL,
    );
    $actor->stores()->attach($store);

    return $actor;
}

function openReassignmentSale(User $collector, Store $store, Customer $customer, string $total): SalesOrder
{
    $sale = SalesOrder::factory()->for($collector)->for($store)->for($customer)->create([
        'origin' => SalesOrderOrigin::ADMINISTRATION, 'status' => SalesOrderStatus::FULFILLED,
        'fulfilled_at' => '2026-12-21 19:00:00', 'fulfilled_by' => $collector->id,
        'sub_total' => $total, 'total' => $total, 'monetary_precision' => 2,
    ]);
    $sale->receivableEntries()->create([
        'customer_id' => $customer->id, 'user_id' => $collector->id, 'type' => 'charge', 'amount' => $total,
    ]);

    return $sale;
}

function collectForOpenReassignment(SalesOrder $sale, string $amount = '60.00', ?UploadedFile $proof = null): SalesOrderPayment
{
    post(route('sales-orders.pay', $sale), [
        'operation_id' => (string) Str::uuid(), 'effective_business_date' => '2026-12-22',
        'effective_at' => '2026-12-22T13:10:00Z', 'amount' => $amount, 'payment_method' => $proof === null ? 'cash' : 'qr',
        ...($proof === null ? ['tendered_amount' => $amount] : [
            'qr_confirmed' => true, 'reference' => 'Synthetic QR confirmation', 'proof' => $proof,
        ]),
    ])->assertFound()->assertRedirect(route('sales-orders.show', $sale))->assertSessionHasNoErrors();

    $payment = $sale->payments()->sole();
    expect($payment->collectionReceipt()->sole()->received_amount)->toBe($amount);

    return $payment;
}

/** @return array<string, mixed> */
function openReassignmentPublicState(SalesOrder $source, SalesOrder $target, CashRegisterShift $shift): array
{
    $sales = [];
    foreach ([$source, $target] as $sale) {
        $sales[] = get(route('sales-orders.show', $sale))->assertOk()->assertInertia()->inertiaProps();
    }
    $shiftPage = get(route('shifts.show', $shift))->assertOk()->assertInertia()->inertiaProps();

    return [
        'source' => $sales[0]['order'], 'target' => $sales[1]['order'],
        'documents' => array_column($sales, 'receiptDocumentation'),
        ...Arr::only($shiftPage, ['shift', 'reconciliation', 'receipt_corrections', 'corrections', 'comparison']),
    ];
}

/** @return array<string, mixed> */
function openReassignmentPhysicalState(): array
{
    $state = [];
    foreach (['sales_order_payments', 'sales_receipts', 'media', 'cash_register_movements', 'sales_order_items', 'sales_order_stock_allocations'] as $table) {
        $state[$table] = DB::table($table)->orderBy('id')->get()->all();
    }
    $disk = Storage::disk('local');
    foreach ($disk->allFiles() as $path) {
        $state['proof_files'][$path] = $disk->get($path);
    }

    return $state;
}

function openReassignmentDigest(): string
{
    // Public projections cannot expose all ledger, audit or evidence side effects of a rejected submission.
    $state = openReassignmentPhysicalState();
    foreach (['sales_orders', 'cash_register_shifts', 'customer_receivable_entries', 'receipt_reassignments', 'sales_payment_replacements', 'sales_payment_annulments', 'sales_receipt_document_corrections', 'activity_log'] as $table) {
        $state[$table] = DB::table($table)->orderBy('id')->get()->all();
    }

    return hash('sha256', serialize($state));
}

/** @param array<string, int|string> $balances */
function seedLegacyOpenReassignment(SalesOrder $source, SalesOrder $target, SalesOrderPayment $payment, User $actor, array $balances, SalesOrderPaymentStatus $targetStatus): void
{
    $receipt = $payment->collectionReceipt()->sole();
    $entry = new ReceiptReassignment([
        'receipt_id' => $payment->id, 'source_sales_order_id' => $source->id,
        'target_sales_order_id' => $target->id, 'actor_id' => $actor->id,
        'reason' => openReassignmentInput($target)['reason'],
    ]);
    $entry->recordOpenContext([
        'cash_register_shift_id' => $receipt->cash_register_shift_id, 'sales_receipt_id' => $receipt->id,
        ...$balances,
    ]);
    $entry->save();
    foreach ([[$source, 'charge', SalesOrderPaymentStatus::PENDING], [$target, 'payment', $targetStatus]] as [$sale, $type, $status]) {
        $sale->receivableEntries()->create([
            'customer_id' => $sale->customer_id, 'user_id' => $actor->id, 'type' => $type,
            'amount' => $payment->amount, 'sales_order_payment_id' => $payment->id, 'receipt_reassignment_id' => $entry->id,
        ]);
        $sale->refresh()->update(['payment_status' => $status]);
    }
}

/** @return array{target_sales_order_id: int, reason: string} */
function openReassignmentInput(SalesOrder $target): array
{
    return ['target_sales_order_id' => $target->id, 'reason' => 'Applied to the wrong sale.'];
}

/**
 * @pest-property Store $store
 * @pest-property User $collector
 * @pest-property User $corrector
 * @pest-property Customer $customer
 * @pest-property CashRegisterShift $shift
 * @pest-property SalesOrder $source
 * @pest-property SalesOrder $target
 */
beforeEach(function (): void {
    $this->withoutVite();
    $this->seed(SettingsSeeder::class);
    Storage::fake('local');
    Setting::set('decimal_precision', '2');
    Setting::set('timezone', 'America/La_Paz');
    $this->travelTo(CarbonImmutable::parse('2026-12-22T13:05:00Z'));

    $this->store = Store::factory()->create(['status' => 'active']);
    $this->collector = User::factory()->create()->givePermissionTo(
        Grant::SALES_VIEW, Grant::SALES_MANAGE, Grant::SHIFTS_VIEW, Grant::SHIFTS_OPEN, Grant::SHIFTS_CLOSE,
    );
    $this->collector->stores()->attach($this->store);
    $this->corrector = openReassignmentCorrector($this->store);
    $register = CashRegister::factory()->for($this->store)->create();
    $this->actingAs($this->collector)->post(route('shifts.open'), [
        'cash_register_id' => $register->id, 'opening_balance' => '50.00',
    ])->assertRedirect(route('shifts'))->assertSessionHasNoErrors();
    $this->shift = $register->currentShift()->sole();
    $this->customer = Customer::factory()->create();
    $this->source = openReassignmentSale($this->collector, $this->store, $this->customer, '150.00');
    $this->target = openReassignmentSale($this->collector, $this->store, $this->customer, '100.00');
    $this->travelTo(CarbonImmutable::parse('2026-12-22T13:20:00Z'));
});

it('reads a legacy open reassignment with its physical receipt and requires a fresh same-total close review', function (string $medium): void {
    $qr = $medium === 'qr';
    $proof = $qr ? UploadedFile::fake()->image('reassignment-qr.png', 2, 2) : null;
    $payment = collectForOpenReassignment($this->source, proof: $proof);
    $receipt = $payment->collectionReceipt()->sole();
    $count = $qr ? '50.00' : '110.00';
    $this->travel(10)->minutes();
    $review = reviewShiftCount($this->shift, $count)
        ->assertJsonPath('data.exact.expected_closing', $count)
        ->assertJsonPath('data.exact.cash_sales', $qr ? '0.00' : '60.00')
        ->assertJsonPath('data.cash_sales_count', $qr ? 0 : 1);
    if ($qr) {
        $review->assertJsonPath('data.qr_receipts', [['receipt_id' => $receipt->id, 'received_amount' => '60.00']]);
    }

    $this->actingAs($this->corrector);
    $before = openReassignmentPublicState($this->source, $this->target, $this->shift);
    $physical = openReassignmentPhysicalState();
    expect($before['source']['exact']['outstanding_balance'])->toBe('90.00')
        ->and($before['target']['exact']['outstanding_balance'])->toBe('100.00')
        ->and($before['source']['receipts'])->toHaveCount(1)
        ->and($before['source']['receipts'][0])->toMatchArray([
            'id' => $receipt->id, 'sales_order_payment_id' => $payment->id, 'payment_method' => $medium,
            'user_id' => $this->collector->id, 'cash_register_shift_id' => $this->shift->id,
            'receiving_store_id' => $this->store->id, 'effective_business_date' => '2026-12-22',
            'effective_at' => '2026-12-22T13:10:00.000000Z', 'registered_at' => '2026-12-22T13:20:00.000000Z',
            'confirmed_at' => $qr ? '2026-12-22T13:20:00.000000Z' : null,
        ]);
    seedLegacyOpenReassignment($this->source, $this->target, $payment, $this->corrector, [
        'source_balance_before' => '90.00', 'source_balance_after' => '150.00',
        'target_balance_before' => '100.00', 'target_balance_after' => '40.00',
    ], SalesOrderPaymentStatus::PARTIALLY_PAID);

    $after = openReassignmentPublicState($this->source, $this->target, $this->shift);
    expect($after['source']['exact'])->toMatchArray(['applied_amount' => '0', 'outstanding_balance' => '150.00'])
        ->and($after['target']['exact'])->toMatchArray(['applied_amount' => '60.00', 'outstanding_balance' => '40.00'])
        ->and($after['source']['payment_status'])->toBe('pending')
        ->and($after['target']['payment_status'])->toBe('partially_paid')
        ->and($after['source']['payments'])->toHaveCount(1)
        ->and($after['source']['payments'][0])->toBe(array_replace($before['source']['payments'][0], ['application_status' => 'annulled']))
        ->and($after['target']['payments'])->toBeEmpty()
        ->and($after['target']['receipts'])->toBeEmpty()
        ->and($after['source']['receipts'])->toBe($before['source']['receipts'])
        ->and($after['documents'])->toBe($before['documents'])
        ->and($after['reconciliation'])->toBe($before['reconciliation'])
        ->and(openReassignmentPhysicalState())->toEqual($physical);
    $ledger = DB::table('customer_receivable_entries')->whereNotNull('receipt_reassignment_id')->orderBy('id')->get();
    expect($ledger->map(fn (object $entry): array => [$entry->sales_order_id, $entry->type, $entry->sales_order_payment_id])->all())
        ->toBe([[$this->source->id, 'charge', $payment->id], [$this->target->id, 'payment', $payment->id]]);
    /** @var list<array<string, mixed>> $corrections */
    $corrections = $after['receipt_corrections'];
    $history = collect($corrections)->sole();
    expect($history)->toMatchArray([
        'receipt_id' => $payment->id, 'actor_id' => $this->corrector->id,
        'reason' => openReassignmentInput($this->target)['reason'], 'registered_at' => now()->toISOString(),
        'original' => ['sales_order_id' => $this->source->id, 'status' => 'annulled'],
        'replacement' => ['sales_order_id' => $this->target->id, 'status' => 'active', 'applied_amount' => '60.00'],
    ])->and($history['receipt'])->toMatchArray([
        'collector_id' => $this->collector->id, 'effective_business_date' => '2026-12-22',
        'effective_at' => '2026-12-22T13:10:00.000000Z', 'registered_at' => '2026-12-22T13:20:00.000000Z',
    ]);
    $commercial = ['status', 'customer_id', 'user_id', 'store_id', 'fulfilled_at', 'fulfilled_by', 'completed_at', 'paid_at', 'items'];
    foreach (['source', 'target'] as $side) {
        expect(Arr::only($after[$side], $commercial))->toBe(Arr::only($before[$side], $commercial))
            ->and($after[$side]['receipt_corrections'])->toBe([$history]);
    }
    if ($proof !== null) {
        expect($this->get(route('sales-orders.receipts.proof', [$this->source, $receipt]))->assertOk()->streamedContent())->toBe($proof->get());
    }

    $committed = openReassignmentDigest();
    $this->actingAs($this->collector);
    $close = route('shifts.close', $this->shift);
    $confirmation = ['closing_balance' => $count, 'review_token' => $review->json('data.review_token')];
    if ($qr) {
        $confirmation['qr_review'] = ['attested' => true, 'pending' => []];
    }
    $headers = ['Prefer' => 'return=representation'];
    $this->patchJson($close, $confirmation, $headers)->assertUnprocessable()->assertExactJson([
        'message' => 'The cash breakdown changed or has not been reviewed. Refresh it and confirm the close again.',
    ]);
    expect(openReassignmentDigest())->toBe($committed);
    $fresh = reviewShiftCount($this->shift, $count);
    expect(Arr::except($fresh->json('data'), ['review_token']))->toBe(Arr::except($review->json('data'), ['review_token']))
        ->and($fresh->json('data.review_token'))->not->toBe($confirmation['review_token']);
    $this->patchJson($close, array_replace($confirmation, ['review_token' => $fresh->json('data.review_token')]), $headers)
        ->assertOk()->assertJsonPath('data.status', 'closed')->assertJsonPath('data.exact.expected_closing', $count);
    $this->actingAs($this->corrector);
    $closed = openReassignmentPublicState($this->source, $this->target, $this->shift);
    expect($closed['source']['exact']['outstanding_balance'])->toBe('150.00')
        ->and($closed['target']['exact']['outstanding_balance'])->toBe('40.00')
        ->and($closed['receipt_corrections'])->toBe([$history])
        ->and($closed['reconciliation']['has_frozen_breakdown'])->toBeTrue();
})->with(['cash', 'qr']);

it('reads the original precision and rounding of a legacy reassignment', function (): void {
    $source = openReassignmentSale($this->collector, $this->store, $this->customer, '60.125');
    $target = openReassignmentSale($this->collector, $this->store, $this->customer, '60.125');
    $payment = collectForOpenReassignment($source, '60.13');
    Setting::set('decimal_precision', '4');
    $this->actingAs($this->corrector);
    $before = openReassignmentPublicState($source, $target, $this->shift);
    seedLegacyOpenReassignment($source, $target, $payment, $this->corrector, [
        'source_balance_before' => '0.00', 'source_balance_after' => '60.125',
        'target_balance_before' => '60.125', 'target_balance_after' => '0.00',
    ], SalesOrderPaymentStatus::PAID);
    $after = openReassignmentPublicState($source, $target, $this->shift);
    expect($after['source']['exact']['outstanding_balance'])->toBe('60.125')
        ->and($after['target']['exact']['outstanding_balance'])->toBe('0.00')
        ->and($after['target']['exact']['applied_amount'])->toBe('60.125')
        ->and($after['target']['payment_status'])->toBe('paid')
        ->and(Arr::only($after['target'], ['status', 'fulfilled_at', 'completed_at', 'paid_at']))
        ->toBe(Arr::only($before['target'], ['status', 'fulfilled_at', 'completed_at', 'paid_at']))
        ->and($after['source']['receipts'])->toBe($before['source']['receipts'])
        ->and($after['source']['payments'][0]['exact'])->toMatchArray([
            'amount' => '60.125', 'received_amount' => '60.13', 'settlement_rounding' => '0.005',
            'excess_amount' => '0.00', 'monetary_precision' => 2,
        ]);
});

it('keeps the predecessor and successor auditable in a legacy amount replacement chain', function (): void {
    $payment = collectForOpenReassignment($this->source);
    $receipt = $payment->collectionReceipt()->sole();
    $successor = $this->source->payments()->create(Arr::only($payment->getAttributes(), [
        'user_id', 'cash_register_shift_id', 'receiving_store_id', 'payment_method',
        'effective_business_date', 'effective_at', 'reference', 'monetary_precision',
    ]) + [
        'amount' => '40.00', 'received_amount' => '40.00', 'settlement_rounding' => '0.00',
        'excess_amount' => '0.00', 'change_amount' => '0.00',
    ]);
    $link = SalesPaymentReplacement::query()->create([
        'root_payment_id' => $payment->id, 'predecessor_payment_id' => $payment->id,
        'replacement_payment_id' => $successor->id, 'sales_receipt_id' => $receipt->id,
        'cash_register_shift_id' => $this->shift->id, 'actor_id' => $this->corrector->id,
        'operation_id' => (string) Str::uuid(), 'version' => 1, 'mode' => 'open',
        'reason' => 'Original amount was entered incorrectly.',
        'evidence' => 'Verified 40.00 against the signed receiving record.',
    ]);
    foreach (['charge' => $payment, 'payment' => $successor] as $type => $application) {
        $this->source->receivableEntries()->create([
            'customer_id' => $this->source->customer_id, 'user_id' => $this->corrector->id,
            'type' => $type, 'amount' => $application->amount,
            'sales_order_payment_id' => $application->id, 'sales_payment_replacement_id' => $link->id,
        ]);
    }
    $digest = openReassignmentDigest();
    $this->actingAs($this->corrector);
    $history = openReassignmentPublicState($this->source, $this->target, $this->shift);
    $payments = $history['source']['payments'];
    $corrections = $history['source']['receipt_corrections'];
    \PHPUnit\Framework\assertIsArray($payments);
    \PHPUnit\Framework\assertIsArray($corrections);
    $predecessor = collect($payments)->firstWhere('id', $payment->id);
    $replacement = collect($payments)->firstWhere('id', $successor->id);
    expect($history['source']['exact']['outstanding_balance'])->toBe('110.00')
        ->and($history['target']['exact']['outstanding_balance'])->toBe('100.00')
        ->and($history['source']['receipts'])->toHaveCount(1)
        ->and($history['source']['receipts'][0]['id'])->toBe($receipt->id)
        ->and($history['source']['payments'])->toHaveCount(2)
        ->and($predecessor['application_status'])->toBe('annulled')
        ->and($predecessor['exact']['amount'])->toBe('60.00')
        ->and($replacement['application_status'])->toBe('active')
        ->and($replacement['exact']['amount'])->toBe('40.00')
        ->and(collect($corrections)->firstWhere('operation_id', $link->operation_id))
        ->toMatchArray(['actor_id' => $this->corrector->id, 'payment_id' => $payment->id, 'replacement_payment_id' => $successor->id])
        ->and(openReassignmentDigest())->toBe($digest);
});

it('rejects retired open and historical reassignment writes after closing without changing the frozen close', function (bool $historical): void {
    $payment = collectForOpenReassignment($this->source);
    $this->travel(10)->minutes();
    $review = reviewShiftCount($this->shift, '110.00')->assertJsonPath('data.exact.expected_closing', '110.00');
    $this->patchJson(route('shifts.close', $this->shift), [
        'closing_balance' => '110.00', 'review_token' => $review->json('data.review_token'),
    ], ['Prefer' => 'return=representation'])->assertOk()->assertJsonPath('data.status', 'closed');

    $this->actingAs($this->corrector);
    $before = openReassignmentPublicState($this->source, $this->target, $this->shift);
    expect($before['reconciliation']['has_frozen_breakdown'])->toBeTrue()
        ->and($before['source']['exact']['outstanding_balance'])->toBe('90.00')
        ->and($before['target']['exact']['outstanding_balance'])->toBe('100.00')
        ->and($before['receipt_corrections'])->toBeEmpty();
    $digest = openReassignmentDigest();
    $show = route('sales-orders.show', $this->source);
    $path = $historical
        ? "/sales-orders/{$this->source->id}/payments/{$payment->id}/reassignment"
        : openReassignmentUrl($this->source, $payment);
    $this->from($show)->post($path, openReassignmentInput($this->target))
        ->assertNotFound()->assertSessionMissing('success');
    expect(openReassignmentDigest())->toBe($digest)
        ->and(openReassignmentPublicState($this->source, $this->target, $this->shift))->toBe($before);
})->with(['open' => [false], 'historical' => [true]]);
