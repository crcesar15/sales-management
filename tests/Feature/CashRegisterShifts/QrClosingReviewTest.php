<?php

declare(strict_types=1);

/**
 * @pest-property \App\Models\CashRegisterShift $shift
 */

use App\Enums\CashRegisterShiftStatus;
use App\Enums\PaymentMethod;
use App\Enums\PermissionsEnum as Grant;
use App\Enums\SalesOrderStatus;
use App\Models\Batch;
use App\Models\CashRegister;
use App\Models\CashRegisterShift;
use App\Models\Customer;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\SalesOrder;
use App\Models\Store;
use App\Models\User;
use Database\Seeders\SettingsSeeder;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function (): void {
    $this->withoutVite();
    $this->travelTo(Carbon::parse('2026-06-08 12:00:00', 'UTC'));
    $this->seed(SettingsSeeder::class);

    $store = Store::factory()->create(['status' => 'active']);
    $cashier = User::factory()->create()->givePermissionTo(Grant::POS_ACCESS, Grant::SHIFTS_CLOSE, Grant::SHIFTS_VIEW);
    $cashier->stores()->attach($store);
    $this->shift = CashRegisterShift::factory()->for(CashRegister::factory()->for($store), 'register')
        ->for($cashier, 'cashier')->create(['opening_balance' => '50.00']);
    $this->actingAs($cashier);
});

it('requires a fresh close review after an actual POS QR checkout and keeps its evidence out of the public response', function (): void {
    $shift = $this->shift;
    $review = reviewShiftCount($shift, '50.00', pos: true);
    $expectedCash = [
        'opening_balance' => '50.00', 'cash_sales' => '0.00', 'cash_in' => '0.00', 'cash_out' => '0.00',
        'expected_closing' => '50.00',
    ];
    $summary = [
        'opening_balance' => 50, 'cash_sales' => 0, 'cash_sales_count' => 0, 'cash_in' => 0, 'cash_out' => 0,
        'expected_closing' => 50, 'open_drafts_count' => 0, 'has_missing_receipt_evidence' => false,
        'exact' => $expectedCash + ['closing_balance' => '50.00', 'difference' => '0.00'],
    ];
    $publicReview = $summary + $shift->openingBusinessContext() + ['closure_timing' => 'on_time'];
    expect(Arr::except($review->json('data'), ['review_token']))->toEqual($publicReview)
        ->and($review->json('data.review_token'))->toBeString()->not->toBeEmpty();

    $variant = ProductVariant::factory()->for(Product::factory()->state(['status' => 'active']))->create(['status' => 'active']);
    $store = $shift->register()->sole()->store()->sole();
    $batch = Batch::factory()->for($store)->for($variant, 'productVariant')->create([
        'expiry_date' => now()->addMonth(), 'status' => 'active',
        'initial_quantity' => 10, 'remaining_quantity' => 10, 'sold_quantity' => 0,
    ]);
    $this->post(route('pos.sales.store'), [
        'intent' => 'payment', 'customer_id' => Customer::factory()->create()->id,
        'is_walk_in' => false, 'discount_type' => 'flat', 'discount_value' => '0',
        'items' => [['product_variant_id' => $variant->id, 'quantity' => 1, 'unit_price' => '90.00']],
    ])->assertRedirect()->assertSessionHasNoErrors();
    $sale = SalesOrder::query()->sole();
    $handover = $this->postJson(route('api.v1.pos.sales.handover-preview', $sale))->assertOk()->json('data.token');
    $this->post(route('pos.sales.complete', $sale), [
        'handover_token' => $handover, 'payment_mode' => 'qr', 'qr_amount' => '100.00', 'qr_confirmed' => true,
        'qr_reference' => 'SYNTHETIC-QR-REFERENCE',
    ])->assertRedirect(route('pos.sales.completed'))->assertSessionHasNoErrors();

    $receipt = $sale->receipts()->sole();
    $payment = $sale->payments()->sole();
    expect($sale->refresh()->status)->toBe(SalesOrderStatus::COMPLETED)
        ->and($receipt->payment_method)->toBe(PaymentMethod::QR)
        ->and($receipt->cash_register_shift_id)->toBe($shift->id)
        ->and($receipt->sales_order_payment_id)->toBe($payment->id)
        ->and($receipt->confirmed_at)->not->toBeNull();

    $state = fn (): array => [
        $shift->refresh()->getRawOriginal(),
        $shift->movements()->count(),
        $sale->refresh()->getRawOriginal(),
        $sale->receipts()->get()->map->getRawOriginal()->all(),
        $sale->payments()->get()->map->getRawOriginal()->all(),
        $batch->refresh()->getRawOriginal(),
    ];
    $before = $state();
    $close = route('api.v1.pos.session.shift.close');
    $this->patchJson($close, ['closing_balance' => '50.00', 'review_token' => $review->json('data.review_token')])
        ->assertUnprocessable()->assertExactJson([
            'message' => 'The cash breakdown changed or has not been reviewed. Refresh it and confirm the close again.',
        ]);
    expect($state())->toBe($before)
        ->and($shift->status)->toBe(CashRegisterShiftStatus::OPEN)
        ->and($shift->closing_snapshot)->toBeNull();

    $fresh = reviewShiftCount($shift, '50.00', pos: true);
    expect(Arr::except($fresh->json('data'), ['review_token']))->toEqual($publicReview + [
        'qr_receipts' => [['receipt_id' => $receipt->id, 'received_amount' => '100.00']],
    ])->and($fresh->json('data.review_token'))->toBeString()->not->toBeEmpty()->not->toBe($review->json('data.review_token'));

    $attestation = ['attested' => true, 'pending' => []];
    $closed = $this->patchJson($close, [
        'closing_balance' => '50.00', 'review_token' => $fresh->json('data.review_token'), 'qr_review' => $attestation,
    ])->assertOk()->assertJsonPath('shift.id', $shift->id)->assertJsonPath('shift.status', 'closed')
        ->assertJsonMissingPaths(['shift.closing_snapshot', 'shift.confirmed_qr_receipts']);
    expect($closed->json('summary'))->toEqual($summary + ['counted_cash' => 50, 'difference' => 0, 'qr_review' => $attestation]);
    expect($shift->refresh()->closing_snapshot)->toBe([
        'cash_sales_count' => 0, 'has_missing_receipt_evidence' => false, 'closure_timing' => 'on_time',
        'exact' => $expectedCash,
        'confirmed_qr_receipts' => [[
            'receipt_id' => $receipt->id, 'sales_order_payment_id' => $payment->id,
            'received_amount' => '100.00', 'applied_amount' => '90.00', 'settlement_rounding' => '0.00', 'excess_amount' => '10.00',
            'monetary_precision' => 2, 'confirmed_at' => '2026-06-08T12:00:00.000000Z',
        ]],
        'qr_review' => $attestation,
    ])->and($shift->closing_balance)->toBe('50.00')
        ->and($shift->expected_closing)->toBe('50.00')
        ->and($shift->difference)->toBe('0.00')
        ->and($sale->receipts()->count())->toBe(1);
});

it('stores a verified empty QR list for a new close without filling it in for a historical snapshot', function (): void {
    $shift = $this->shift;
    $historicalSnapshot = [
        'cash_sales_count' => 0, 'has_missing_receipt_evidence' => false,
        'exact' => [
            'opening_balance' => '40.00', 'cash_sales' => '0.00', 'cash_in' => '0.00', 'cash_out' => '0.00',
            'expected_closing' => '40.00',
        ],
    ];
    $historical = CashRegisterShift::factory()->create([
        'cash_register_id' => $shift->cash_register_id, 'user_id' => $shift->user_id,
        'status' => CashRegisterShiftStatus::CLOSED, 'opened_at' => now()->subDays(2), 'closed_at' => now()->subDays(2),
        'opening_balance' => '40.00', 'closing_balance' => '40.00', 'expected_closing' => '40.00', 'difference' => '0.00',
        'closing_snapshot' => $historicalSnapshot,
    ]);
    $review = reviewShiftCount($shift, '50.00', pos: true);
    $this->patchJson(route('api.v1.pos.session.shift.close'), [
        'closing_balance' => '50.00', 'review_token' => $review->json('data.review_token'),
    ])->assertOk()->assertJsonPath('summary.exact.expected_closing', '50.00');

    $this->get(route('shifts.show', $historical))->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('reconciliation.exact.expected_closing', '40.00')
        ->missing('reconciliation.confirmed_qr_receipts')
        ->missing('shift.closing_snapshot'));
    expect($historical->refresh()->closing_snapshot)->toBe($historicalSnapshot)
        ->and($shift->refresh()->closing_snapshot)->toHaveKey('confirmed_qr_receipts', []);
});
