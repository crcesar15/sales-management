<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\SalesOrderStatus;
use App\Models\CashRegisterShift;
use App\Models\SalesOrder;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;
use Symfony\Component\HttpFoundation\StreamedResponse;

final class AdminCollectionService
{
    public function __construct(
        private readonly SalesOrderService $salesOrders,
        private readonly SaleAccessService $saleAccess,
        private readonly BusinessClock $clock,
        private readonly SalesReceiptProofService $proofs,
    ) {}

    /** @param array<string, mixed> $data */
    public function collect(SalesOrder $order, User $actor, array $data, ?UploadedFile $proof): SalesOrder
    {
        abort_unless($actor->status === 'active' && $this->saleAccess->canCollect($actor, $order), 403);
        $fingerprint = $proof === null ? null : $this->proofs->fingerprint($proof, 'proof');
        $data['received_amount'] = $data['amount'];
        unset($data['amount'], $data['proof']);

        return DB::transaction(function () use ($order, $actor, $data, $proof, $fingerprint): SalesOrder {
            // Serialize shift selection with T2 posting, including a concurrent successful replay.
            $this->clock->lock();
            $original = $order->receipts()->where('user_id', $actor->id)
                ->where('operation_id', Str::lower($data['operation_id']))->first();
            $shift = $original === null
                ? $this->saleAccess->ownReceivingShift($actor) ?? throw new InvalidArgumentException(__('An eligible open receiving shift is required.'))
                : CashRegisterShift::query()->where('user_id', $actor->id)->find($original->cash_register_shift_id) ?? abort(403);

            $receipt = $this->salesOrders->recordAdminReceipt($order, $shift, $actor, $data, $fingerprint);
            $order->refresh();
            if ($receipt->wasRecentlyCreated && $proof !== null && $fingerprint !== null) {
                $this->proofs->retain($receipt, $proof, $fingerprint, 'proof');
            }

            return $order;
        });
    }

    /** @return array{can_collect: bool, effective_business_date: ?string, monetary_precision: int, business_timezone: string} */
    public function pageContext(SalesOrder $order, User $actor): array
    {
        $canRead = $this->saleAccess->canView($actor, $order);
        if ($canRead) {
            $order->load(['receipts' => fn ($receipts) => $receipts->orderBy('id'), 'receipts.media', 'receipts.payment']);
        }

        $localNow = $this->clock->localNow();
        $canCollect = $canRead && $actor->status === 'active'
            && in_array($order->status, [SalesOrderStatus::VALIDATED, SalesOrderStatus::FULFILLED, SalesOrderStatus::COMPLETED], true)
            && $this->saleAccess->canCollect($actor, $order);
        $shift = $canCollect ? $this->saleAccess->ownReceivingShift($actor) : null;
        $canCollect = $shift !== null && $shift->closed_at === null && $shift->opened_at !== null
            && $localNow->gte($shift->opened_at) && $this->saleAccess->canReceiveInShift($actor, $shift);

        return [
            'can_collect' => $canCollect,
            'effective_business_date' => $canCollect ? $localNow->toDateString() : null,
            'monetary_precision' => (int) Setting::get('decimal_precision', 2),
            'business_timezone' => $localNow->getTimezone()->getName(),
        ];
    }

    public function downloadProof(SalesOrder $order, int $receipt, User $actor): StreamedResponse
    {
        abort_unless($this->saleAccess->canView($actor, $order), 403);

        return $this->proofs->download($order->receipts()->with('media')->findOrFail($receipt));
    }
}
