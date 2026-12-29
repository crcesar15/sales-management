<?php

declare(strict_types=1);

use App\Enums\PermissionsEnum as Grant;
use App\Enums\SalesOrderStatus;
use App\Models\CashRegister;
use App\Models\CashRegisterShift;
use App\Models\Customer;
use App\Models\SalesOrder;
use App\Models\SalesOrderPayment;
use App\Models\SalesReceipt;
use App\Models\Store;
use App\Models\User;
use Carbon\CarbonImmutable;
use Database\Seeders\SettingsSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

use function Pest\Laravel\get;

/** @return array<string, mixed> */
function closedQrReassignmentState(SalesOrder $source, SalesOrder $destination, CashRegisterShift $shift): array
{
    $sales = [];
    foreach ([$source, $destination] as $sale) {
        $sales[] = get(route('sales-orders.show', $sale))->assertOk()->assertInertia()->inertiaProps();
    }
    $close = get(route('shifts.show', $shift))->assertOk()->assertInertia()->inertiaProps();

    $rows = [];
    foreach (['sales_orders', 'sales_order_payments', 'sales_receipts', 'cash_register_shifts', 'receipt_reassignments', 'customer_receivable_entries', 'activity_log', 'media'] as $table) {
        $rows[$table] = DB::table($table)->orderBy('id')->get()->map(fn (object $row): array => (array) $row)->all();
    }

    return [
        'orders' => array_column($sales, 'order'),
        'options' => array_column($sales, 'reassignable_receipt_ids'),
        'targets' => array_column($sales, 'receipt_reassignment_targets'),
        'shift' => $close['shift'],
        'reconciliation' => $close['reconciliation'],
        'shift_corrections' => $close['receipt_corrections'],
        'rows' => $rows,
    ];
}

/**
 * @pest-property User $corrector
 * @pest-property CashRegisterShift $shift
 * @pest-property SalesOrder $source
 * @pest-property SalesOrder $destination
 * @pest-property SalesReceipt $receipt
 * @pest-property SalesOrderPayment $payment
 */
beforeEach(function (): void {
    $this->withoutVite();
    $this->seed(SettingsSeeder::class);
    Storage::fake('local');
    $this->travelTo(CarbonImmutable::parse('2026-12-22T13:05:00Z'));
    $store = Store::factory()->create(['status' => 'active']);
    $register = CashRegister::factory()->for($store)->create();
    $collector = User::factory()->create()->givePermissionTo(Grant::SALES_VIEW, Grant::SALES_MANAGE, Grant::SHIFTS_VIEW, Grant::SHIFTS_OPEN, Grant::SHIFTS_CLOSE);
    $this->corrector = User::factory()->create()->givePermissionTo(
        Grant::SALES_VIEW, Grant::SALES_VIEW_ALL, Grant::SALES_MANAGE, Grant::SALES_CORRECT_RECEIPT, Grant::SHIFTS_VIEW, Grant::SHIFTS_VIEW_ALL,
    );
    $collector->stores()->attach($store);
    $this->corrector->stores()->attach($store);
    $this->actingAs($collector)->post(route('shifts.open'), ['cash_register_id' => $register->id, 'opening_balance' => '50.00'])
        ->assertRedirect(route('shifts'))->assertSessionHasNoErrors();
    $this->shift = $register->currentShift()->firstOrFail();

    $sale = SalesOrder::factory()->for($collector)->for($store)->for(Customer::factory()->create())->state([
        'status' => SalesOrderStatus::FULFILLED, 'fulfilled_at' => '2026-12-21 19:00:00',
    ]);
    $this->source = $sale->create(['sub_total' => '150.00', 'total' => '150.00']);
    $this->destination = $sale->create(['sub_total' => '100.00', 'total' => '100.00']);

    $this->travelTo(CarbonImmutable::parse('2026-12-22T13:20:00Z'));
    $this->post(route('sales-orders.pay', $this->source), [
        'operation_id' => (string) Str::uuid(), 'payment_method' => 'qr', 'qr_confirmed' => true,
        'amount' => '60.00', 'effective_business_date' => '2026-12-22', 'effective_at' => '2026-12-22T13:10:00Z',
        'reference' => 'Synthetic QR', 'proof' => UploadedFile::fake()->image('closed-qr.png', 2, 2),
    ])->assertRedirect(route('sales-orders.show', $this->source))->assertSessionHasNoErrors();
    $this->receipt = $this->source->receipts()->sole();
    $this->payment = $this->source->payments()->sole();

    $this->travelTo(CarbonImmutable::parse('2026-12-22T13:40:00Z'));
    $review = reviewShiftCount($this->shift, '50.00')
        ->assertJsonPath('data.qr_receipts', [['receipt_id' => $this->receipt->id, 'received_amount' => '60.00']]);
    $this->patchJson(route('shifts.close', $this->shift), [
        'closing_balance' => '50.00', 'review_token' => $review->json('data.review_token'),
        'qr_review' => ['attested' => true, 'pending' => []],
    ], ['Prefer' => 'return=representation'])->assertOk();
    $this->travelTo(CarbonImmutable::parse('2026-12-22T14:00:00Z'));
    $this->actingAs($this->corrector);
});

it('rejects a closed-shift QR without a linked receipt even when its effective time is within the shift', function (): void {
    // Keep the physical QR and its frozen close, but remove the link that proves this payment's custody.
    $this->assertSame(1, DB::table('sales_receipts')->where('id', $this->receipt->id)
        ->where('sales_order_payment_id', $this->payment->id)->update(['sales_order_payment_id' => null]));
    $this->assertFalse($this->payment->collectionReceipt()->exists());
    $before = closedQrReassignmentState($this->source, $this->destination, $this->shift);
    expect(data_get($before, 'orders.0.exact.outstanding_balance'))->toBe('90.00')
        ->and(data_get($before, 'orders.1.exact.outstanding_balance'))->toBe('100.00')
        ->and(data_get($before, 'reconciliation.has_frozen_breakdown'))->toBeTrue()
        ->and($before['rows']['sales_receipts'])->toHaveCount(1)
        ->and($before['rows']['sales_order_payments'])->toHaveCount(1)
        ->and($before['rows']['receipt_reassignments'])->toBeEmpty();

    $sourceUrl = route('sales-orders.show', $this->source);
    $this->from($sourceUrl)->post(route('sales-orders.receipts.reassign', [$this->source, $this->payment->id]), [
        'target_sales_order_id' => $this->destination->id, 'reason' => 'The receipt belongs to the second sale.',
    ])->assertFound()->assertRedirect($sourceUrl)
        ->assertSessionHasErrors(['receipt' => 'The receipt does not have the original evidence required for reassignment.'])
        ->assertSessionMissing('success');

    expect($before['options'])->toBe([[], []])->and($before['targets'])->toBe([[], []]);
    expect(closedQrReassignmentState($this->source, $this->destination, $this->shift))->toBe($before);
});

it('reassigns an eligible closed-shift QR with a linked receipt without collecting it again', function (): void {
    $before = closedQrReassignmentState($this->source, $this->destination, $this->shift);
    expect($before['options'])->toBe([[$this->payment->id], []]);
    $sourceUrl = route('sales-orders.show', $this->source);
    $this->from($sourceUrl)->post(route('sales-orders.receipts.reassign', [$this->source, $this->payment->id]), [
        'target_sales_order_id' => $this->destination->id, 'reason' => 'The receipt belongs to the second sale.',
    ])->assertFound()->assertRedirect($sourceUrl)->assertSessionHasNoErrors();

    $after = closedQrReassignmentState($this->source, $this->destination, $this->shift);
    expect(data_get($after, 'orders.0.exact.outstanding_balance'))->toBe('150.00')
        ->and(data_get($after, 'orders.1.exact.outstanding_balance'))->toBe('40.00')
        ->and($after['shift_corrections'])->toHaveCount(1);
    foreach (['sales_order_payments', 'sales_receipts', 'cash_register_shifts', 'media'] as $table) {
        expect($after['rows'][$table])->toBe($before['rows'][$table]);
    }
    expect($after['reconciliation'])->toBe($before['reconciliation']);
});
