<?php

declare(strict_types=1);

use App\Enums\CashRegisterShiftStatus;
use App\Enums\PermissionsEnum as Grant;
use App\Enums\SalesOrderStatus;
use App\Models\CashRegister;
use App\Models\SalesOrder;
use App\Models\Store;
use App\Models\User;
use App\Services\SalesReceiptDocumentCorrectionService;
use Carbon\CarbonImmutable;
use Database\Seeders\SettingsSeeder;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Role;

it('corrects only the documentation of a Monday QR recorded once in a Tuesday closed shift', function (): void {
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
        'sub_total' => '90.00',
        'total' => '90.00',
    ]);
    $this->travelTo(CarbonImmutable::parse('2026-12-22T13:30:00Z'));
    $original = UploadedFile::fake()->image('original.png', 2, 2);
    $this->post(route('sales-orders.pay', $sale), [
        'operation_id' => (string) Str::uuid(),
        'payment_method' => 'qr',
        'qr_confirmed' => true,
        'amount' => '80.00',
        'effective_business_date' => '2026-12-21',
        'reference' => 'Original reference',
        'proof' => $original,
    ])->assertRedirect(route('sales-orders.show', $sale))->assertSessionHasNoErrors();
    $receipt = $sale->receipts()->sole();
    expect($receipt->effective_business_date)->toBe('2026-12-21')
        ->and($receipt->registered_at->toISOString())->toBe('2026-12-22T13:30:00.000000Z')
        ->and($receipt->cash_register_shift_id)->toBe($shift->id)
        ->and($receipt->user_id)->toBe($collector->id);

    $this->travelTo(CarbonImmutable::parse('2026-12-22T13:40:00Z'));
    $review = reviewShiftCount($shift, '50.00')
        ->assertJsonPath('data.qr_receipts', [['receipt_id' => $receipt->id, 'received_amount' => '80.00']]);
    $this->patchJson(route('shifts.close', $shift), [
        'closing_balance' => '50.00',
        'review_token' => $review->json('data.review_token'),
        'qr_review' => ['attested' => true, 'pending' => []],
    ], ['Prefer' => 'return=representation'])->assertOk();
    $shift->refresh();
    expect($shift->status)->toBe(CashRegisterShiftStatus::CLOSED)
        ->and($shift->expected_closing)->toBe('50.00')
        ->and($shift->closing_balance)->toBe('50.00')
        ->and($shift->difference)->toBe('0.00')
        ->and(array_column($shift->closing_snapshot['confirmed_qr_receipts'] ?? [], 'receipt_id'))->toBe([$receipt->id]);

    $sourceProof = $receipt->proof() ?? throw new LogicException('Original proof was not retained.');
    $state = fn (): array => [
        $shift->refresh()->getRawOriginal(),
        $shift->movements()->orderBy('id')->get()->map->getRawOriginal()->all(),
        $sale->refresh()->getRawOriginal(),
        $sale->receipts()->orderBy('id')->get()->map->getRawOriginal()->all(),
        $sale->payments()->orderBy('id')->get()->map->getRawOriginal()->all(),
        $sale->receivableEntries()->orderBy('id')->get()->map->getRawOriginal()->all(),
        $receipt->refresh()->proof()?->getRawOriginal(),
        Storage::disk('local')->get($sourceProof->getPathRelativeToRoot()),
    ];
    $originalState = $state();
    $reader = User::factory()->create()->givePermissionTo(Grant::SALES_VIEW, Grant::SALES_VIEW_ALL, Grant::SHIFTS_VIEW, Grant::SHIFTS_VIEW_ALL);
    $reader->stores()->attach($store);
    $corrector = User::factory()->create()->givePermissionTo(
        Grant::SALES_VIEW, Grant::SALES_VIEW_ALL, Grant::SALES_MANAGE, Grant::SALES_CORRECT_RECEIPT, Grant::SHIFTS_VIEW, Grant::SHIFTS_VIEW_ALL,
    );
    $corrector->stores()->attach($store);
    expect($corrector->shifts()->exists())->toBeFalse();

    $this->travelTo(CarbonImmutable::parse('2026-12-22T14:10:00Z'));
    $corrections = app(SalesReceiptDocumentCorrectionService::class);
    $operation = (string) Str::uuid();
    $reason = 'The provider reference was mistyped.';
    $reference = 'Verified reference';
    $proof = UploadedFile::fake()->image('corrected.png', 4, 4);
    $correction = $corrections->correctClosedQr($corrector, $receipt, 0, $operation, $reason, $reference, $proof);
    expect($correction->version)->toBe(1)
        ->and($correction->reference)->toBe($reference)
        ->and($correction->reason)->toBe($reason)
        ->and($correction->actor_id)->toBe($corrector->id)
        ->and($correction->sales_receipt_id)->toBe($receipt->id)
        ->and($correction->cash_register_shift_id)->toBe($shift->id)
        ->and($correction->created_at->toISOString())->toBe('2026-12-22T14:10:00.000000Z')
        ->and($state())->toBe($originalState);

    expect($corrections->correctClosedQr($corrector, $receipt, 0, $operation, $reason, $reference, $proof)->id)->toBe($correction->id);
    expect(fn () => $corrections->correctClosedQr($corrector, $receipt, 0, $operation, $reason, 'Changed retry', $proof))
        ->toThrow(InvalidArgumentException::class);
    expect(fn () => $corrections->correctClosedQr($corrector, $receipt, 0, (string) Str::uuid(), $reason, $reference, $proof))
        ->toThrow(InvalidArgumentException::class);
    expect(fn () => $corrections->correctClosedQr($reader, $receipt, 1, (string) Str::uuid(), $reason, $reference, $proof))
        ->toThrow(AuthorizationException::class);

    expect($corrections->history($reader, $receipt)->modelKeys())->toBe([$correction->id]);
    $download = $corrections->downloadProof($reader, $receipt, $correction);
    ob_start();
    $download->sendContent();
    expect(ob_get_clean())->toBe($proof->get());
    $reader->stores()->detach($store);
    expect(fn () => $corrections->history($reader, $receipt))->toThrow(AuthorizationException::class);
    expect(fn () => $corrections->downloadProof($reader, $receipt, $correction))->toThrow(AuthorizationException::class);
    expect($corrections->history($corrector, $receipt)->modelKeys())->toBe([$correction->id])
        ->and($state())->toBe($originalState);

    $role = Role::create(['name' => 'qr-document-corrector', 'guard_name' => 'web']);
    $role->givePermissionTo(Grant::SALES_CORRECT_RECEIPT, Grant::SHIFTS_VIEW_ALL);
    $corrector->revokePermissionTo(Grant::SALES_CORRECT_RECEIPT)->revokePermissionTo(Grant::SHIFTS_VIEW_ALL)->assignRole($role);
    $warmActor = User::query()->findOrFail($corrector->id);
    expect($warmActor->can(Grant::SALES_CORRECT_RECEIPT->value))->toBeTrue()
        ->and($warmActor->can(Grant::SHIFTS_VIEW_ALL->value))->toBeTrue();
    // Simulate a different process revoking grants while this process keeps its warmed registrar.
    $role->permissions()->where('name', Grant::SALES_CORRECT_RECEIPT->value)->get()->each(fn ($permission) => $role->permissions()->detach($permission));
    expect(fn () => $corrections->correctClosedQr($corrector, $receipt, 1, (string) Str::uuid(), $reason, $reference, $proof))
        ->toThrow(AuthorizationException::class);
    $role->permissions()->where('name', Grant::SHIFTS_VIEW_ALL->value)->get()->each(fn ($permission) => $role->permissions()->detach($permission));
    expect(fn () => $corrections->history($corrector, $receipt))->toThrow(AuthorizationException::class);
    expect(fn () => $corrections->downloadProof($corrector, $receipt, $correction))->toThrow(AuthorizationException::class);
    expect($corrections->history($collector, $receipt)->modelKeys())->toBe([$correction->id])
        ->and($state())->toBe($originalState);
});
