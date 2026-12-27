<?php

declare(strict_types=1);

/**
 * @pest-property \App\Models\CashRegisterShift $shift
 * @pest-property \App\Models\SalesReceipt $receipt
 * @pest-property \App\Models\SalesReceipt $otherReceipt
 */

use App\Enums\PaymentMethod;
use App\Enums\PermissionsEnum as Grant;
use App\Enums\SalesOrderStatus;
use App\Models\CashRegister;
use App\Models\CashRegisterShift;
use App\Models\SalesOrder;
use App\Models\SalesOrderPayment;
use App\Models\SalesReceipt;
use App\Models\Store;
use App\Models\User;
use Database\Seeders\SettingsSeeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;

function syntheticClosureQrReceipt(CashRegisterShift $shift, Store $store, User $cashier): SalesReceipt
{
    return SalesReceipt::create([
        'operation_id' => Str::uuid()->toString(),
        'operation_fingerprint' => str_repeat('0', 64),
        'sales_order_id' => SalesOrder::factory()->create(['status' => SalesOrderStatus::COMPLETED])->id,
        'user_id' => $cashier->id,
        'cash_register_shift_id' => $shift->id,
        'receiving_store_id' => $store->id,
        'payment_method' => PaymentMethod::QR,
        'received_amount' => '40.25',
        'excess_amount' => '40.25',
        'settlement_rounding' => '0.00',
        'monetary_precision' => 2,
        'effective_business_date' => '2026-06-08',
        'registered_at' => now(),
        'confirmed_at' => now(),
        'reference' => 'SYNTHETIC-PRIVATE-REFERENCE',
    ]);
}

/** @return array<string, mixed> */
function qrClosureState(CashRegisterShift $shift): array
{
    return [
        'shift' => $shift->refresh()->getRawOriginal(),
        'receipts' => SalesReceipt::query()->orderBy('id')->get()->map->getRawOriginal()->all(),
        'payments' => SalesOrderPayment::query()->orderBy('id')->get()->map->getRawOriginal()->all(),
        'orders' => SalesOrder::query()->orderBy('id')->get()->map->getRawOriginal()->all(),
        'movements' => $shift->movements()->count(),
        'activity' => DB::table('activity_log')->count(),
    ];
}

beforeEach(function (): void {
    $this->withoutVite();
    $this->travelTo(Carbon::parse('2026-06-08 12:00:00', 'UTC'));
    $this->seed(SettingsSeeder::class);

    $store = Store::factory()->create(['status' => 'active']);
    $cashier = User::factory()->create()->givePermissionTo(Grant::POS_ACCESS, Grant::SHIFTS_CLOSE, Grant::SHIFTS_MANAGE, Grant::SHIFTS_VIEW);
    $cashier->stores()->attach($store);
    $this->shift = CashRegisterShift::factory()->for(CashRegister::factory()->for($store), 'register')
        ->for($cashier, 'cashier')->create(['opening_balance' => '50.00']);
    $otherShift = CashRegisterShift::factory()->for(CashRegister::factory()->for($store), 'register')->create();
    $this->receipt = syntheticClosureQrReceipt($this->shift, $store, $cashier);
    $this->otherReceipt = syntheticClosureQrReceipt($otherShift, $store, $cashier);
    $this->actingAs($cashier);
});

it('rejects ordinary closure at exact equality unless the current QR set is attested with no incidents', function (bool $pos): void {
    $shift = $this->shift;
    $id = $this->receipt->id;
    $review = reviewShiftCount($shift, '50.00', pos: $pos)->assertJsonPath('data.exact.difference', '0.00');
    $base = ['closing_balance' => '50.00', 'review_token' => $review->json('data.review_token')];
    $url = $pos ? route('api.v1.pos.session.shift.close') : route('shifts.close', $shift);
    $headers = ['Prefer' => 'return=representation'];
    $incident = ['receipt_id' => $id, 'reason' => 'Receipt does not appear in the account.'];
    $before = qrClosureState($shift);

    foreach ([
        [[], 'Attest to the reviewed QR receipts before closing.'],
        [['qr_review' => ['attested' => true, 'pending' => [['receipt_id' => $this->otherReceipt->id, 'reason' => 'Other shift.']]]], 'QR incidents must identify distinct receipts in the reviewed shift.'],
        [['qr_review' => ['attested' => true, 'pending' => [$incident, $incident]]], 'QR incidents must identify distinct receipts in the reviewed shift.'],
        [['qr_review' => ['attested' => true, 'pending' => [$incident]]], 'Unresolved QR receipts require exceptional closure.'],
    ] as [$extra, $message]) {
        $this->patchJson($url, $base + $extra, $headers)->assertUnprocessable()->assertExactJson(['message' => $message]);
        expect(qrClosureState($shift))->toBe($before);
    }

    $review->assertJsonPath('data.qr_receipts', [['receipt_id' => $id, 'received_amount' => '40.25']]);
})->with(['Web' => [false], 'POS' => [true]]);

it('retains an unresolved QR receipt only on an explicit authorized exceptional close with reason', function (bool $pos): void {
    $shift = $this->shift;
    $review = reviewShiftCount($shift, '50.00', exceptional: true, pos: $pos);
    $attestation = ['attested' => true, 'pending' => [['receipt_id' => $this->receipt->id, 'reason' => 'Account confirmation unavailable.']]];
    $base = ['closing_balance' => '50.00', 'review_token' => $review->json('data.review_token'), 'qr_review' => $attestation];
    $url = $pos ? route('api.v1.pos.session.shift.close') : route('shifts.force-close', $shift);
    if ($pos) {
        $base['exceptional'] = true;
    }
    $headers = ['Prefer' => 'return=representation'];
    $before = qrClosureState($shift);
    $this->patchJson($url, $base, $headers)->assertUnprocessable();
    expect(qrClosureState($shift))->toBe($before);

    $payload = $base + ['discrepancy_reason' => 'Reviewed account and escalated the discrepancy.'];
    $cashier = $shift->cashier()->sole();
    $cashier->revokePermissionTo(Grant::SHIFTS_MANAGE);
    $this->patchJson($url, $payload, $headers)->assertForbidden();
    expect(qrClosureState($shift))->toBe($before);
    $cashier->givePermissionTo(Grant::SHIFTS_MANAGE);

    $response = $this->patchJson($url, $payload, $headers)->assertSuccessful()
        ->assertJsonPath($pos ? 'shift.status' : 'data.status', 'forced_close')
        ->assertJsonPath($pos ? 'summary.qr_review' : 'data.qr_review', $attestation)
        ->assertJsonMissingPaths(['shift.closing_snapshot', 'data.closing_snapshot', 'data.confirmed_qr_receipts']);
    expect($response->getContent())->not->toContain('SYNTHETIC-PRIVATE-REFERENCE');
    $after = qrClosureState($shift);
    expect($shift->closing_snapshot['qr_review'] ?? null)->toBe($attestation)
        ->and($shift->discrepancy_reason)->toBe($payload['discrepancy_reason'])
        ->and($shift->closed_by)->toBe($cashier->id)
        ->and($shift->difference)->toBe('0.00')
        ->and($after['receipts'])->toBe($before['receipts'])
        ->and($after['payments'])->toBe($before['payments'])
        ->and($after['orders'])->toBe($before['orders'])
        ->and($after['movements'])->toBe($before['movements']);

    $this->get(route('shifts.show', $shift))->assertInertia(fn (Assert $page) => $page
        ->where('reconciliation.qr_review', $attestation)
        ->missing('reconciliation.confirmed_qr_receipts')
        ->missing('shift.closing_snapshot'));
})->with(['Web' => [false], 'POS' => [true]]);
