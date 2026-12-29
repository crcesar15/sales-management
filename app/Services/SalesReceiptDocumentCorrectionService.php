<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\CashRegisterShiftStatus;
use App\Enums\PaymentMethod;
use App\Enums\PermissionsEnum;
use App\Models\CashRegisterShift;
use App\Models\SalesOrder;
use App\Models\SalesReceipt;
use App\Models\SalesReceiptDocumentCorrection;
use App\Models\User;
use finfo;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;
use Symfony\Component\HttpFoundation\StreamedResponse;

final class SalesReceiptDocumentCorrectionService
{
    private const int MAX_PROOF_BYTES = 5 * 1024 * 1024;

    public function __construct(private readonly ReportingScopeService $scope) {}

    public function correctClosedQr(
        User $actor,
        SalesReceipt $receipt,
        int $expectedVersion,
        string $operationId,
        string $reason,
        string $reference,
        UploadedFile $proof,
    ): SalesReceiptDocumentCorrection {
        $currentActor = $this->currentActor($actor);
        $this->authorizeCorrection($currentActor);
        $target = SalesReceipt::query()->findOrFail($receipt->id);
        $this->authorizeHistory($currentActor, $target, CashRegisterShift::query()->find($target->cash_register_shift_id));

        try {
            return DB::transaction(function () use ($actor, $target, $expectedVersion, $operationId, $reason, $reference, $proof): SalesReceiptDocumentCorrection {
                // Use stored coordinates, and lock the receiver before the sale and receipt.
                $shift = CashRegisterShift::query()->lockForUpdate()->find($target->cash_register_shift_id);
                SalesOrder::query()->lockForUpdate()->findOrFail($target->sales_order_id);
                $original = SalesReceipt::query()->lockForUpdate()->findOrFail($target->id);
                $currentActor = $this->currentActor($actor);
                $this->authorizeCorrection($currentActor);
                $shift = $this->authorizeHistory($currentActor, $original, $shift);
                if (! $this->isCommittedQr($original, $shift)) {
                    throw new InvalidArgumentException('Only a confirmed QR included in its original closed shift can be corrected.');
                }

                $operationId = mb_strtolower($operationId);
                $reason = mb_trim($reason);
                $reference = mb_trim($reference);
                if (! Str::isUuid($operationId) || $expectedVersion < 0
                    || $reason === '' || mb_strlen($reason) > 2000
                    || $reference === '' || mb_strlen($reference) > 255) {
                    throw new InvalidArgumentException('Provide a valid operation, version, reason and reference.');
                }
                [$mime, $bytes] = $this->readProof($proof);
                $fingerprint = hash('sha256', json_encode([
                    $original->id, $currentActor->id, $expectedVersion, $reason, $reference, $mime, hash('sha256', $bytes),
                ], JSON_THROW_ON_ERROR));
                $previous = SalesReceiptDocumentCorrection::query()->where('operation_id', $operationId)->lockForUpdate()->first([
                    'id', 'sales_receipt_id', 'cash_register_shift_id', 'actor_id', 'version',
                    'reference', 'reason', 'created_at', 'operation_fingerprint',
                ]);
                if ($previous !== null) {
                    if ($previous->operation_fingerprint !== $fingerprint) {
                        throw new InvalidArgumentException('This operation was already used with different documentary evidence.');
                    }

                    return $previous;
                }
                if ($original->payment?->annulment()->exists()) {
                    throw new InvalidArgumentException('This payment has already been annulled.');
                }
                if ($original->payment?->supersededByReplacement()->exists()) {
                    throw new InvalidArgumentException('The receipt amount has already been replaced.');
                }
                $latest = SalesReceiptDocumentCorrection::query()->where('sales_receipt_id', $original->id)
                    ->orderByDesc('version')->lockForUpdate()->value('version');
                if ((int) $latest !== $expectedVersion) {
                    throw new InvalidArgumentException('The documentary version is stale. Review the current history.');
                }

                // Keep these bounded, encrypted bytes in the same commit as the correction, without touching original media.
                return SalesReceiptDocumentCorrection::query()->create([
                    'sales_receipt_id' => $original->id,
                    'cash_register_shift_id' => $shift->id,
                    'actor_id' => $currentActor->id,
                    'version' => $expectedVersion + 1,
                    'operation_id' => $operationId,
                    'operation_fingerprint' => $fingerprint,
                    'reference' => $reference,
                    'reason' => $reason,
                    'proof_mime' => $mime,
                    'proof_data' => base64_encode($bytes),
                ]);
            }, attempts: 3);
        } catch (UniqueConstraintViolationException $exception) {
            throw new InvalidArgumentException('This documentary operation conflicts with a committed correction.', previous: $exception);
        }
    }

    public function canCorrect(User $actor, SalesReceipt $receipt): bool
    {
        try {
            $current = $this->currentActor($actor);
            $this->authorizeCorrection($current);
            $shift = $this->authorizeHistory($current, $receipt, CashRegisterShift::query()->find($receipt->cash_register_shift_id));

            return $this->isCommittedQr($receipt, $shift);
        } catch (AuthorizationException) {
            return false;
        }
    }

    /** @return array<int, array{can_correct: bool, version: int, corrections: list<array{id: int, version: int, reference: string, reason: string, actor_name: ?string, created_at: string}>}> */
    public function forSaleDetail(User $actor, SalesOrder $sale): array
    {
        $receipts = $sale->receipts->filter(fn (SalesReceipt $receipt): bool => $receipt->payment_method === PaymentMethod::QR);
        if ($receipts->isEmpty()) {
            return [];
        }

        try {
            $current = $this->currentActor($actor);
        } catch (AuthorizationException) {
            return [];
        }
        $shifts = CashRegisterShift::query()->whereKey($receipts->pluck('cash_register_shift_id')->filter()->unique()->all())->get()->keyBy('id');
        $receipts->loadMissing(['payment.annulment', 'payment.supersededByReplacement']);
        $visible = [];
        foreach ($receipts as $receipt) {
            try {
                $shift = $this->authorizeHistory($current, $receipt, $shifts->get($receipt->cash_register_shift_id));
                if ($this->isCommittedQr($receipt, $shift)) {
                    $visible[$receipt->id] = ['shift_id' => $shift->id, 'annulled' => $receipt->payment?->annulment !== null || $receipt->payment?->supersededByReplacement !== null];
                }
            } catch (AuthorizationException) {
                // Viewing a sale does not grant access to a colleague's receiving shift.
            }
        }
        if ($visible === []) {
            return [];
        }

        $canCorrect = $this->hasGrant($current, PermissionsEnum::SALES_MANAGE) && $this->hasGrant($current, PermissionsEnum::SALES_CORRECT_RECEIPT);
        $corrections = SalesReceiptDocumentCorrection::query()->whereIn('sales_receipt_id', array_keys($visible))
            ->with('actor:id,first_name,last_name')->orderBy('version')
            ->get(['id', 'sales_receipt_id', 'cash_register_shift_id', 'actor_id', 'version', 'reference', 'reason', 'created_at'])
            ->groupBy('sales_receipt_id');
        $detail = [];
        foreach ($visible as $receiptId => $info) {
            $history = $corrections->get($receiptId)?->where('cash_register_shift_id', $info['shift_id']);
            $rows = [];
            $version = 0;
            foreach ($history ?? [] as $item) {
                $version = $item->version;
                $rows[] = [
                    'id' => $item->id,
                    'version' => $version,
                    'reference' => $item->reference,
                    'reason' => $item->reason,
                    'actor_name' => $item->actor?->full_name,
                    'created_at' => $item->created_at->format(DATE_ATOM),
                ];
            }
            $canCorrectReceipt = $canCorrect && ! $info['annulled'];
            if ($canCorrectReceipt || $rows !== []) {
                $detail[$receiptId] = ['can_correct' => $canCorrectReceipt, 'version' => $version, 'corrections' => $rows];
            }
        }

        return $detail;
    }

    /** @return Collection<int, SalesReceiptDocumentCorrection> */
    public function history(User $actor, SalesReceipt $receipt): Collection
    {
        $currentActor = $this->currentActor($actor);
        $original = SalesReceipt::query()->findOrFail($receipt->id);
        $shift = $this->authorizeHistory($currentActor, $original, CashRegisterShift::query()->find($original->cash_register_shift_id));

        return SalesReceiptDocumentCorrection::query()->where('sales_receipt_id', $original->id)
            ->where('cash_register_shift_id', $shift->id)
            ->with('actor:id,first_name,last_name')
            ->orderBy('version')
            ->get(['id', 'sales_receipt_id', 'cash_register_shift_id', 'actor_id', 'version', 'reference', 'reason', 'created_at']);
    }

    public function downloadProof(User $actor, SalesReceipt $receipt, SalesReceiptDocumentCorrection $correction): StreamedResponse
    {
        $currentActor = $this->currentActor($actor);
        $original = SalesReceipt::query()->findOrFail($receipt->id);
        $shift = $this->authorizeHistory($currentActor, $original, CashRegisterShift::query()->find($original->cash_register_shift_id));
        $stored = SalesReceiptDocumentCorrection::query()->where('sales_receipt_id', $original->id)
            ->where('cash_register_shift_id', $shift->id)->findOrFail($correction->id);
        $bytes = base64_decode($stored->proof_data, true);
        abort_if($bytes === false, 404);

        return response()->streamDownload(static function () use ($bytes): void {
            echo $bytes;
        }, 'qr-correction-' . $stored->id, [
            'Content-Type' => $stored->proof_mime,
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    private function currentActor(User $actor): User
    {
        $current = User::query()->find($actor->id);
        if ($current === null || $current->status !== 'active' || ! $this->hasGrant($current, PermissionsEnum::SALES_VIEW)) {
            throw new AuthorizationException;
        }

        return $current;
    }

    private function authorizeCorrection(User $actor): void
    {
        if (! $this->hasGrant($actor, PermissionsEnum::SALES_MANAGE) || ! $this->hasGrant($actor, PermissionsEnum::SALES_CORRECT_RECEIPT)) {
            throw new AuthorizationException;
        }
    }

    private function authorizeHistory(User $actor, SalesReceipt $receipt, ?CashRegisterShift $shift): CashRegisterShift
    {
        $stores = $this->scope->storeIds($actor);
        if ($shift === null || $shift->id !== $receipt->cash_register_shift_id
            || ! $this->hasGrant($actor, PermissionsEnum::SHIFTS_VIEW)
            || ($shift->user_id !== $actor->id && ! $this->hasGrant($actor, PermissionsEnum::SHIFTS_VIEW_ALL))
            || ! in_array($receipt->receiving_store_id, $stores, true)
            || ! $shift->register()->where('store_id', $receipt->receiving_store_id)->exists()) {
            throw new AuthorizationException;
        }

        $sale = SalesOrder::query()->whereKey($receipt->sales_order_id)->whereIn('store_id', $stores);
        if (! $this->hasGrant($actor, PermissionsEnum::SALES_VIEW_ALL)) {
            $sale->where('user_id', $actor->id);
        }
        if (! $sale->exists()) {
            throw new AuthorizationException;
        }

        return $shift;
    }

    private function hasGrant(User $actor, PermissionsEnum $permission): bool
    {
        // A freshly queried actor reads direct and inherited grants without the registrar's cached role map.
        return $actor->getAllPermissions()->where('guard_name', 'web')->contains('name', $permission->value);
    }

    private function isCommittedQr(SalesReceipt $receipt, CashRegisterShift $shift): bool
    {
        if (! in_array($shift->status, [CashRegisterShiftStatus::CLOSED, CashRegisterShiftStatus::FORCED_CLOSE], true)
            || $shift->closed_at === null || $receipt->payment_method !== PaymentMethod::QR
            || $receipt->confirmed_at === null || $receipt->sales_order_payment_id === null) {
            return false;
        }
        foreach ($shift->closing_snapshot['confirmed_qr_receipts'] ?? [] as $entry) {
            if ($entry['receipt_id'] === $receipt->id && $entry['sales_order_payment_id'] === $receipt->sales_order_payment_id) {
                return true;
            }
        }

        return false;
    }

    /** @return array{string, string} */
    private function readProof(UploadedFile $proof): array
    {
        if (! $proof->isValid()) {
            throw new InvalidArgumentException('The correction requires a valid proof file.');
        }
        $bytes = @file_get_contents($proof->getPathname(), length: self::MAX_PROOF_BYTES + 1);
        if ($bytes === false || $bytes === '' || mb_strlen($bytes, '8bit') > self::MAX_PROOF_BYTES) {
            throw new InvalidArgumentException('The correction proof must be readable and no larger than 5 MiB.');
        }
        $mime = (new finfo(FILEINFO_MIME_TYPE))->buffer($bytes);
        if (! in_array($mime, SalesReceipt::PROOF_MIME_TYPES, true)) {
            throw new InvalidArgumentException('The correction proof must be a JPEG, PNG or PDF.');
        }

        return [$mime, $bytes];
    }
}
