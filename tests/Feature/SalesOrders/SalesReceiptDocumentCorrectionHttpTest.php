<?php

declare(strict_types=1);

use App\Enums\PermissionsEnum as Grant;
use App\Enums\SalesOrderStatus;
use App\Models\CashRegister;
use App\Models\SalesOrder;
use App\Models\SalesReceiptDocumentCorrection;
use App\Models\Store;
use App\Models\User;
use Carbon\CarbonImmutable;
use Database\Seeders\SettingsSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;

it('reads closed QR documentary correction history under the original scope and rejects new writes', function (): void {
    $this->withoutVite();
    $this->seed(SettingsSeeder::class);
    Storage::fake('local');
    $this->travelTo(CarbonImmutable::parse('2026-12-22T13:05:00Z'));
    $store = Store::factory()->create(['status' => 'active']);
    $register = CashRegister::factory()->for($store)->create();
    $collector = User::factory()->create()->givePermissionTo(
        Grant::SALES_VIEW, Grant::SALES_MANAGE, Grant::SHIFTS_VIEW, Grant::SHIFTS_OPEN, Grant::SHIFTS_CLOSE,
    );
    $collector->stores()->attach($store);
    $this->actingAs($collector)->post(route('shifts.open'), [
        'cash_register_id' => $register->id, 'opening_balance' => '50.00',
    ])->assertRedirect(route('shifts'))->assertSessionHasNoErrors();
    $shift = $register->currentShift()->firstOrFail();
    $sale = SalesOrder::factory()->for($collector)->for($store)->create([
        'status' => SalesOrderStatus::FULFILLED,
        'fulfilled_at' => '2026-12-21 20:00:00',
        'sub_total' => '90.00', 'total' => '90.00',
    ]);
    $originalProof = UploadedFile::fake()->image('original.png', 2, 2);
    $this->post(route('sales-orders.pay', $sale), [
        'operation_id' => (string) Str::uuid(),
        'payment_method' => 'qr', 'qr_confirmed' => true,
        'amount' => '80.00', 'effective_business_date' => '2026-12-22',
        'reference' => 'Original QR reference', 'proof' => $originalProof,
    ])->assertRedirect(route('sales-orders.show', $sale))->assertSessionHasNoErrors();
    $receipt = $sale->receipts()->sole();
    $this->travelTo(CarbonImmutable::parse('2026-12-22T13:40:00Z'));
    $review = reviewShiftCount($shift, '50.00');
    $this->patchJson(route('shifts.close', $shift), [
        'closing_balance' => '50.00', 'review_token' => $review->json('data.review_token'),
        'qr_review' => ['attested' => true, 'pending' => []],
    ], ['Prefer' => 'return=representation'])->assertOk();
    $snapshot = $shift->refresh()->getRawOriginal('closing_snapshot');
    $original = $receipt->getRawOriginal();
    $show = route('sales-orders.show', $sale);

    $corrector = User::factory()->create()->givePermissionTo(
        Grant::SALES_VIEW, Grant::SALES_VIEW_ALL, Grant::SALES_MANAGE, Grant::SALES_CORRECT_RECEIPT, Grant::SHIFTS_VIEW, Grant::SHIFTS_VIEW_ALL,
    );
    $corrector->stores()->attach($store);
    expect($corrector->shifts()->exists())->toBeFalse();
    $detail = "receiptDocumentation.{$receipt->id}";
    $this->actingAs($corrector)->get($show)->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('order.receipts.0.reference', 'Original QR reference')
        ->where("{$detail}.version", 0)->has("{$detail}.corrections", 0));

    $input = [
        'reference' => 'Corrected QR reference', 'reason' => 'Correct reference from the provider receipt.',
    ];
    $proof = UploadedFile::fake()->image('corrected.png', 4, 4);
    SalesReceiptDocumentCorrection::query()->create($input + [
        'sales_receipt_id' => $receipt->id, 'cash_register_shift_id' => $shift->id,
        'actor_id' => $corrector->id, 'version' => 1, 'operation_id' => (string) Str::uuid(),
        'operation_fingerprint' => hash('sha256', 'legacy-qr-document'),
        'proof_mime' => 'image/png', 'proof_data' => base64_encode($proof->getContent()),
    ]);
    $page = $this->get($show)->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('order.receipts.0.id', $receipt->id)
        ->where('order.receipts.0.reference', 'Original QR reference')
        ->where('order.receipts.0.proof_url', route('sales-orders.receipts.proof', [$sale, $receipt]))
        ->where("{$detail}.version", 1)
        ->has("{$detail}.corrections", 1, fn (Assert $item) => $item
            ->where('reference', $input['reference'])->where('reason', $input['reason'])
            ->where('actor_name', $corrector->full_name)->missing('proof_data')->etc()));
    $row = $page->inertiaProps("{$detail}.corrections.0");
    $download = route('sales-orders.receipts.document-corrections.proof', [$sale, $receipt, $row['id']]);
    $response = $this->get($download)->assertOk()->assertHeader('X-Content-Type-Options', 'nosniff');
    expect($response->streamedContent())->toBe($proof->get());
    expect($this->get(route('sales-orders.receipts.proof', [$sale, $receipt]))->assertOk()->streamedContent())->toBe($originalProof->get());

    // This user may read the sale, but has no access to the colleague's receiving shift.
    $limited = User::factory()->create()->givePermissionTo(Grant::SALES_VIEW, Grant::SALES_VIEW_ALL, Grant::SALES_MANAGE, Grant::SALES_CORRECT_RECEIPT, Grant::SHIFTS_VIEW);
    $limited->stores()->attach($store);
    $this->actingAs($limited)->get($show)->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('order.receipts.0.reference', 'Original QR reference')->missing($detail));
    $this->get($download)->assertForbidden();
    $otherSale = SalesOrder::factory()->for($collector)->for($store)->create();
    $this->actingAs($corrector)->get(route('sales-orders.receipts.document-corrections.proof', [$otherSale, $receipt, $row['id']]))->assertNotFound();
    $this->get($show)->assertInertia(fn (Assert $page) => $page->has("{$detail}.corrections", 1));
    expect($sale->receipts()->sole()->getRawOriginal())->toBe($original)
        ->and($shift->refresh()->getRawOriginal('closing_snapshot'))->toBe($snapshot);

    $post = "/sales-orders/{$sale->id}/receipts/{$receipt->id}/document-corrections";
    $this->from($show)->post($post, $input + [
        'operation_id' => (string) Str::uuid(), 'expected_version' => 1,
        'proof' => UploadedFile::fake()->image('new.png', 3, 3),
    ])->assertNotFound();
    expect($this->get($show)->assertOk()->assertInertia()->inertiaProps("{$detail}.corrections"))->toHaveCount(1)
        ->and($sale->receipts()->sole()->getRawOriginal())->toBe($original)
        ->and($shift->refresh()->getRawOriginal('closing_snapshot'))->toBe($snapshot);
});
