<?php

declare(strict_types=1);

use App\Enums\PermissionsEnum as Grant;
use App\Enums\SalesOrderStatus;
use App\Models\CashRegister;
use App\Models\SalesOrder;
use App\Models\Store;
use App\Models\User;
use Carbon\CarbonImmutable;
use Database\Seeders\SettingsSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;

it('records and presents closed QR documentary corrections only through authorized Sales detail', function (): void {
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
    ])->assertRedirect(route('sales-orders.edit', $sale))->assertSessionHasNoErrors();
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
        ->where("{$detail}.can_correct", true)->where("{$detail}.version", 0)->has("{$detail}.corrections", 0));

    $post = route('sales-orders.receipts.document-corrections.store', [$sale, $receipt]);
    $input = [
        'operation_id' => (string) Str::uuid(), 'expected_version' => 0,
        'reference' => 'Corrected QR reference', 'reason' => 'Correct reference from the provider receipt.',
    ];
    $this->from($show)->post($post, $input)->assertRedirect($show)->assertSessionHasErrors(['proof']);
    $proof = UploadedFile::fake()->image('corrected.png', 4, 4);
    $this->from($show)->post($post, $input + ['proof' => $proof])->assertRedirect($show)->assertSessionHasNoErrors();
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
    $this->post($post, array_replace($input, ['operation_id' => (string) Str::uuid(), 'expected_version' => 1, 'proof' => $proof]))->assertForbidden();
    $otherSale = SalesOrder::factory()->for($collector)->for($store)->create();
    $this->actingAs($corrector)->get(route('sales-orders.receipts.document-corrections.proof', [$otherSale, $receipt, $row['id']]))->assertNotFound();
    $this->get($show)->assertInertia(fn (Assert $page) => $page->has("{$detail}.corrections", 1));
    expect($sale->receipts()->sole()->getRawOriginal())->toBe($original)
        ->and($shift->refresh()->getRawOriginal('closing_snapshot'))->toBe($snapshot);
});
