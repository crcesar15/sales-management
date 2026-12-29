<?php

declare(strict_types=1);

use App\Enums\PermissionsEnum as Grant;
use App\Enums\SalesOrderOrigin;
use App\Enums\SalesOrderStatus;
use App\Models\CashRegister;
use App\Models\CashRegisterShift;
use App\Models\Customer;
use App\Models\SalesOrder;
use App\Models\SalesOrderPayment;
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

it('moves the whole application while preserving its physical receipt and requiring a fresh same-total close review', function (string $medium): void {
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
    $show = route('sales-orders.show', $this->source);
    $this->from($show)->post(openReassignmentUrl($this->source, $payment), openReassignmentInput($this->target))
        ->assertFound()->assertRedirect($show)->assertSessionHasNoErrors()->assertSessionHas('success');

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

it('uses the original precision and never reclassifies original rounding', function (): void {
    $source = openReassignmentSale($this->collector, $this->store, $this->customer, '60.125');
    $target = openReassignmentSale($this->collector, $this->store, $this->customer, '60.125');
    $payment = collectForOpenReassignment($source, '60.13');
    Setting::set('decimal_precision', '4');
    $this->actingAs($this->corrector);
    $show = route('sales-orders.show', $source);
    $url = openReassignmentUrl($source, $payment);
    $before = openReassignmentPublicState($source, $target, $this->shift);
    $digest = openReassignmentDigest();
    $this->from($show)->post($url, openReassignmentInput($this->target))->assertFound()->assertRedirect($show)
        ->assertSessionHasErrors('target_sales_order_id')->assertSessionMissing('success');
    expect(openReassignmentDigest())->toBe($digest)
        ->and(openReassignmentPublicState($source, $target, $this->shift))->toBe($before);

    $this->from($show)->post($url, openReassignmentInput($target))->assertFound()->assertRedirect($show)
        ->assertSessionHasNoErrors()->assertSessionHas('success');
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

it('rejects invalid application or original evidence without side effects', function (string $scenario, string $field): void {
    $qr = str_ends_with($scenario, 'QR');
    $payment = collectForOpenReassignment($this->source, proof: $qr ? UploadedFile::fake()->image('evidence.png', 2, 2) : null);
    $receipt = $payment->collectionReceipt()->sole();
    $target = $this->target;
    $input = openReassignmentInput($target);
    $show = route('sales-orders.show', $this->source);
    switch ($scenario) {
        case 'another customer':
            $target->update(['customer_id' => Customer::factory()->create()->id]);
            break;
        case 'partial fit':
            $target = openReassignmentSale($this->collector, $this->store, $this->customer, '59.999999');
            $input = openReassignmentInput($target);
            break;
        case 'same sale':
            $target = $this->source;
            $input = openReassignmentInput($target);
            break;
        case 'blank reason':
            $input['reason'] = " \t ";
            break;
        case 'unlinked QR':
        case 'unlinked cash':
            $receipt->update(['sales_order_payment_id' => null]);
            break;
        case 'contradictory QR':
            $receipt->update(['confirmed_at' => null]);
            break;
        case 'contradictory cash':
            $receipt->update(['received_amount' => '59.99']);
            break;
        case 'A1 predecessor':
        case 'A1 replacement':
            $this->actingAs($this->corrector)->from($show)->post(route('sales-orders.payments.replacement.store', [$this->source, $payment]), [
                'operation_id' => (string) Str::uuid(), 'expected_version' => 0, 'mode' => 'open',
                'reason' => 'Original amount was entered incorrectly.', 'received_amount' => '40.00',
                'evidence' => 'Verified 40.00 against the signed receiving record.',
            ])->assertRedirect($show)->assertSessionHasNoErrors();
            if ($scenario === 'A1 replacement') {
                $payment = $this->source->payments()->whereKeyNot($payment->id)->sole();
            }
            break;
    }
    $this->actingAs($this->corrector);
    $before = openReassignmentPublicState($this->source, $target, $this->shift);
    $digest = openReassignmentDigest();
    $this->from($show)->post(openReassignmentUrl($this->source, $payment), $input)->assertFound()->assertRedirect($show)
        ->assertSessionHasErrors($field)->assertSessionMissing('success');
    expect(openReassignmentDigest())->toBe($digest)
        ->and(openReassignmentPublicState($this->source, $target, $this->shift))->toBe($before);
})->with([
    ['another customer', 'target_sales_order_id'], ['partial fit', 'target_sales_order_id'],
    ['same sale', 'target_sales_order_id'], ['blank reason', 'reason'],
    ['unlinked QR', 'receipt'], ['unlinked cash', 'receipt'], ['contradictory QR', 'receipt'], ['contradictory cash', 'receipt'],
    ['A1 predecessor', 'receipt'], ['A1 replacement', 'receipt'],
]);

it('denies missing current authority without changing either sale or the receiving shift', function (string $guard): void {
    $payment = collectForOpenReassignment($this->source);
    $observer = openReassignmentCorrector($this->store);
    match ($guard) {
        'grant' => $this->corrector->revokePermissionTo(Grant::SALES_CORRECT_RECEIPT),
        'source sale' => $this->target->update(['user_id' => $this->corrector->id]),
        'target sale' => $this->source->update(['user_id' => $this->corrector->id]),
        'receiving shift' => $this->corrector->revokePermissionTo(Grant::SHIFTS_VIEW_ALL),
        default => throw new LogicException('Unknown authority fixture.'),
    };
    if (in_array($guard, ['source sale', 'target sale'], true)) {
        $this->corrector->revokePermissionTo(Grant::SALES_VIEW_ALL);
    }
    $this->actingAs($observer);
    $before = openReassignmentPublicState($this->source, $this->target, $this->shift);
    $digest = openReassignmentDigest();
    $this->actingAs($this->corrector)->post(openReassignmentUrl($this->source, $payment), openReassignmentInput($this->target))
        ->assertForbidden()->assertSessionMissing('success');
    $this->actingAs($observer);
    expect(openReassignmentDigest())->toBe($digest)
        ->and(openReassignmentPublicState($this->source, $this->target, $this->shift))->toBe($before);
})->with(['grant', 'source sale', 'target sale', 'receiving shift']);

it('replays only the same actor, target and trimmed reason without duplicating committed effects', function (): void {
    $payment = collectForOpenReassignment($this->source);
    $otherTarget = openReassignmentSale($this->collector, $this->store, $this->customer, '100.00');
    $otherActor = openReassignmentCorrector($this->store);
    $this->actingAs($this->corrector);
    $show = route('sales-orders.show', $this->source);
    $url = openReassignmentUrl($this->source, $payment);
    $input = openReassignmentInput($this->target);
    $this->from($show)->post($url, array_replace($input, ['reason' => '  ' . $input['reason'] . '  ']))
        ->assertFound()->assertRedirect($show)->assertSessionHasNoErrors()->assertSessionHas('success');
    $success = session('success');
    expect($success)->toBeString()->not->toBeEmpty();
    $committed = openReassignmentPublicState($this->source, $this->target, $this->shift);
    expect($committed['receipt_corrections'])->toHaveCount(1)
        ->and($committed['receipt_corrections'][0]['reason'])->toBe($input['reason']);
    $digest = openReassignmentDigest();
    $this->travel(1)->minute();
    $this->from($show)->post($url, $input)->assertFound()->assertRedirect($show)
        ->assertSessionHasNoErrors()->assertSessionHas('success', $success);
    expect(openReassignmentDigest())->toBe($digest);
    foreach ([
        [$this->corrector, array_replace($input, ['reason' => 'A different reason.'])],
        [$this->corrector, openReassignmentInput($otherTarget)],
        [$otherActor, $input],
    ] as [$actor, $changed]) {
        $this->actingAs($actor)->from($show)->post($url, $changed)->assertFound()->assertRedirect($show)
            ->assertSessionHasErrors('receipt')->assertSessionMissing('success');
        expect(openReassignmentDigest())->toBe($digest);
    }
    $this->corrector->revokePermissionTo(Grant::SALES_CORRECT_RECEIPT);
    $this->actingAs($this->corrector)->from($show)->post($url, $input)->assertForbidden()->assertSessionMissing('success');
    $this->actingAs($otherActor);
    expect(openReassignmentDigest())->toBe($digest)
        ->and(openReassignmentPublicState($this->source, $this->target, $this->shift))->toBe($committed);
});

it('rejects a stale open submission after the receiving shift has actually closed', function (): void {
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
    $this->from($show)->post(openReassignmentUrl($this->source, $payment), openReassignmentInput($this->target))
        ->assertFound()->assertRedirect($show)->assertSessionHasErrors('receipt')->assertSessionMissing('success');
    expect(openReassignmentDigest())->toBe($digest)
        ->and(openReassignmentPublicState($this->source, $this->target, $this->shift))->toBe($before);
});
