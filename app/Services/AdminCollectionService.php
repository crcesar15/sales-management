<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\PermissionsEnum;
use App\Enums\SalesOrderStatus;
use App\Models\CashRegisterShift;
use App\Models\SalesOrder;
use App\Models\SalesReceipt;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use RuntimeException;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

final class AdminCollectionService
{
    public function __construct(
        private readonly SalesOrderService $salesOrders,
        private readonly ReportingScopeService $scope,
        private readonly ShiftAccessService $shiftAccess,
        private readonly BusinessClock $clock,
    ) {}

    /** @param array<string, mixed> $data */
    public function collect(SalesOrder $order, User $actor, array $data, ?UploadedFile $proof): SalesOrder
    {
        $this->scope->assertSale($actor, $order);
        $fingerprint = $proof === null ? null : $this->proofFingerprint($proof);
        $data['received_amount'] = $data['amount'];
        unset($data['amount'], $data['proof']);

        return DB::transaction(function () use ($order, $actor, $data, $proof, $fingerprint): SalesOrder {
            // Serialize shift selection with T2 posting, including a concurrent successful replay.
            $this->clock->lock();
            $original = $order->receipts()->where('user_id', $actor->id)
                ->where('operation_id', Str::lower($data['operation_id']))->first();
            $shift = $original === null
                ? $this->shiftAccess->findOwnOpenShift($actor) ?? throw new InvalidArgumentException(__('An eligible open receiving shift is required.'))
                : CashRegisterShift::query()->where('user_id', $actor->id)->find($original->cash_register_shift_id) ?? abort(403);

            $receipt = $this->salesOrders->recordReceipt($order, $shift, $actor, $data, $fingerprint);
            $order->refresh();
            if ($receipt->wasRecentlyCreated && $proof !== null && $fingerprint !== null) {
                $this->retainProof($receipt, $proof, $fingerprint);
            }

            return $order;
        });
    }

    /** @return array{can_collect: bool, effective_business_date: ?string, monetary_precision: int, business_timezone: string} */
    public function pageContext(SalesOrder $order, User $actor): array
    {
        $canRead = $actor->can(PermissionsEnum::SALES_VIEW->value)
            && $this->scope->sales($actor)->whereKey($order->id)->exists();
        if ($canRead) {
            $order->load(['receipts' => fn ($receipts) => $receipts->orderBy('id'), 'receipts.media', 'receipts.payment']);
        }

        $localNow = $this->clock->localNow();
        $canCollect = $canRead && $actor->status === 'active' && $actor->can(PermissionsEnum::SALES_MANAGE->value)
            && in_array($order->status, [SalesOrderStatus::VALIDATED, SalesOrderStatus::FULFILLED, SalesOrderStatus::COMPLETED], true);
        $shift = $canCollect ? $this->shiftAccess->findOwnOpenShift($actor) : null;
        $store = $shift?->register?->store;
        $canCollect = $shift !== null && $shift->closed_at === null && $shift->opened_at !== null
            && $localNow->gte($shift->opened_at) && $store?->status === 'active' && ! $store->trashed()
            && in_array($store->id, $this->scope->storeIds($actor), true);

        return [
            'can_collect' => $canCollect,
            'effective_business_date' => $canCollect ? $localNow->toDateString() : null,
            'monetary_precision' => (int) Setting::get('decimal_precision', 2),
            'business_timezone' => $localNow->getTimezone()->getName(),
        ];
    }

    public function downloadProof(SalesOrder $order, int $receipt, User $actor): StreamedResponse
    {
        $this->scope->assertSale($actor, $order);
        $proof = $order->receipts()->with('media')->findOrFail($receipt)->proof() ?? abort(404);
        $disk = Storage::disk(SalesReceipt::PROOF_DISK);
        $path = $proof->getPathRelativeToRoot();
        abort_unless($disk->fileExists($path), 404);

        return $disk->download($path, $proof->name, [
            'Content-Type' => $proof->mime_type,
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    private function proofFingerprint(UploadedFile $proof): string
    {
        $fingerprint = @hash_file('sha256', $proof->getPathname());
        if ($fingerprint === false) {
            throw ValidationException::withMessages(['proof' => __('The proof could not be read.')]);
        }

        return $fingerprint;
    }

    private function retainProof(SalesReceipt $receipt, UploadedFile $proof, string $fingerprint): void
    {
        $fileName = Str::uuid() . '.' . $proof->extension();
        $originalName = preg_replace('/[\x00-\x1F\x7F\/\\\\]/', '_', $proof->getClientOriginalName());
        $downloadName = Str::limit($originalName ?: $fileName, 255, end: '');
        $failure = null;
        try {
            $disk = Storage::disk(SalesReceipt::PROOF_DISK);
            $media = $receipt->addMedia($proof)->preservingOriginal()
                ->usingName($downloadName)->usingFileName($fileName)
                ->toMediaCollection(SalesReceipt::PROOF_COLLECTION, SalesReceipt::PROOF_DISK);
            if ($disk->checksum($media->getPathRelativeToRoot(), ['checksum_algo' => 'sha256']) === $fingerprint) {
                return;
            }
        } catch (Throwable $exception) {
            // Attachment can throw after writing the bytes, including from synchronous media listeners.
            $failure = $exception;
        }

        // The new media row is still visible before rollback, even if the adder did not return it.
        try {
            $attempt = $receipt->media()->where('collection_name', SalesReceipt::PROOF_COLLECTION)
                ->where('disk', SalesReceipt::PROOF_DISK)->where('file_name', $fileName)->first();
            if ($attempt !== null && ! Storage::disk(SalesReceipt::PROOF_DISK)->delete($attempt->getPathRelativeToRoot())) {
                throw new RuntimeException('Unable to remove failed sales receipt proof.');
            }
        } catch (Throwable $exception) {
            report($exception);
        }
        if ($failure !== null) {
            report($failure);
        }

        throw ValidationException::withMessages(['proof' => __('The proof could not be retained.')]);
    }
}
