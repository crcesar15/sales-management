<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Enums\PermissionsEnum;
use App\Http\Requests\Pos\CompletePosSaleRequest;
use App\Http\Requests\Pos\DiscardPosSaleRequest;
use App\Http\Requests\Pos\StorePosSaleRequest;
use App\Http\Requests\Pos\UpdatePosSaleRequest;
use App\Http\Resources\SalesOrder\PosSalesOrderCollection;
use App\Http\Resources\SalesOrder\SalesOrderResource;
use App\Models\CashRegisterShift;
use App\Models\SalesOrder;
use App\Models\User;
use App\Services\PosSessionService;
use App\Services\SaleAccessService;
use App\Services\SaleActionHistoryService;
use App\Services\SalesOrderService;
use App\Services\SalesReceiptProofService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;
use InvalidArgumentException;
use RuntimeException;
use Symfony\Component\HttpFoundation\StreamedResponse;

final class PosController extends Controller
{
    public function __construct(
        private readonly SalesOrderService $salesOrderService,
        private readonly PosSessionService $posSessionService,
        private readonly SaleAccessService $saleAccess,
        private readonly SaleActionHistoryService $saleActionHistory,
        private readonly SalesReceiptProofService $receiptProof,
    ) {}

    public function index(): InertiaResponse
    {
        $this->authorize(PermissionsEnum::POS_ACCESS);

        return Inertia::render('Pos/Index', [
            'draft' => null,
        ]);
    }

    public function completed(): InertiaResponse
    {
        $this->authorize(PermissionsEnum::POS_ACCESS);

        return Inertia::render('Pos/Completed/Index');
    }

    public function salesIndex(Request $request): InertiaResponse
    {
        $this->authorize(PermissionsEnum::POS_ACCESS);

        $actor = $request->user() ?? throw new RuntimeException('Unauthenticated.');
        $shift = $this->currentSalesShift($actor);
        $orders = $this->salesOrderService->listForPos(
            filters: [
                'search' => $request->string('search', '')->toString() ?: null,
                'status' => $request->string('status', '')->toString() ?: null,
                'from' => $request->string('from', '')->toString() ?: null,
                'to' => $request->string('to', '')->toString() ?: null,
            ],
            actor: $actor,
            shift: $shift,
        );

        return Inertia::render('Pos/Sales/Index', [
            'orders' => new PosSalesOrderCollection($orders),
            'filters' => [
                'search' => $request->string('search', '')->toString(),
                'status' => $request->string('status', '')->toString(),
                'from' => $request->string('from', '')->toString(),
                'to' => $request->string('to', '')->toString(),
            ],
            'currentShiftId' => $shift?->id,
            'resumableDraftIds' => $orders->filter(fn (SalesOrder $order): bool => $this->saleAccess->canResumePos($actor, $order, $shift))
                ->values()
                ->modelKeys(),
            'currentShiftDraftCount' => $shift === null ? 0 : $this->salesOrderService->countPosDrafts($shift, $actor),
        ]);
    }

    public function salesShow(Request $request, SalesOrder $salesOrder): InertiaResponse
    {
        $order = $this->getVisibleSale($request, $salesOrder);
        $order->load(['receipts' => fn ($receipts) => $receipts->orderBy('id'), 'receipts.media', 'receipts.payment']);

        return Inertia::render('Pos/Sales/Show/Index', [
            'order' => [
                ...(new SalesOrderResource($order, posProof: true))->resolve($request),
                'action_history' => $this->saleActionHistory->forAuthorizedSale($order),
            ],
        ]);
    }

    public function downloadReceiptProof(Request $request, SalesOrder $salesOrder, int $receipt): StreamedResponse
    {
        $order = $this->getVisibleSale($request, $salesOrder);
        $salesReceipt = $order->receipts()->with('media')->findOrFail($receipt);

        return $this->receiptProof->download($salesReceipt);
    }

    public function store(StorePosSaleRequest $request): RedirectResponse
    {
        try {
            $order = $this->salesOrderService->createPosDraft(
                $request->validated(),
                $request->user() ?? throw new RuntimeException('Unauthenticated.'),
            );
        } catch (InvalidArgumentException $e) {
            return redirect()->back()->withErrors(['checkout' => $e->getMessage()]);
        }

        return $request->validated('intent') === 'save'
            ? redirect()->route('pos')
            : redirect()->route('pos.sales.payment', $order);
    }

    public function edit(Request $request, SalesOrder $salesOrder): InertiaResponse|RedirectResponse
    {
        $this->authorize(PermissionsEnum::POS_ACCESS);

        try {
            $order = $this->salesOrderService->getPosDraft(
                $salesOrder,
                $request->user() ?? throw new RuntimeException('Unauthenticated.'),
            );
        } catch (InvalidArgumentException $e) {
            return redirect()->route('pos')->with('error', $e->getMessage());
        }

        return Inertia::render('Pos/Index', [
            'draft' => (new SalesOrderResource($order))->resolve(),
        ]);
    }

    public function update(UpdatePosSaleRequest $request, SalesOrder $salesOrder): RedirectResponse
    {
        try {
            $order = $this->salesOrderService->updatePosDraft(
                $salesOrder,
                $request->validated(),
                $request->user() ?? throw new RuntimeException('Unauthenticated.'),
            );
        } catch (InvalidArgumentException $e) {
            return redirect()->back()->withErrors(['checkout' => $e->getMessage()]);
        }

        return $request->validated('intent') === 'save'
            ? redirect()->route('pos')
            : redirect()->route('pos.sales.payment', $order);
    }

    public function payment(Request $request, SalesOrder $salesOrder): InertiaResponse|RedirectResponse
    {
        $this->authorize(PermissionsEnum::POS_ACCESS);

        try {
            $order = $this->salesOrderService->getPosDraft(
                $salesOrder,
                $request->user() ?? throw new RuntimeException('Unauthenticated.'),
            );
        } catch (InvalidArgumentException $e) {
            return redirect()->route('pos')->with('error', $e->getMessage());
        }

        return Inertia::render('Pos/Payment/Index', [
            'order' => (new SalesOrderResource($order))->resolve(),
        ]);
    }

    public function complete(CompletePosSaleRequest $request, SalesOrder $salesOrder): RedirectResponse
    {
        try {
            $order = $this->salesOrderService->completePosSale(
                $salesOrder,
                $request->validated(),
                $request->user() ?? throw new RuntimeException('Unauthenticated.'),
            );
        } catch (InvalidArgumentException $e) {
            return redirect()->back()->withErrors(['payment' => $e->getMessage()]);
        }

        return redirect()->route('pos.sales.completed')->with('success', 'Sale completed successfully.');
    }

    public function discard(DiscardPosSaleRequest $request, SalesOrder $salesOrder): RedirectResponse
    {
        try {
            $this->salesOrderService->discardPosDraft(
                $salesOrder,
                $request->user() ?? throw new RuntimeException('Unauthenticated.'),
            );
        } catch (InvalidArgumentException $e) {
            return redirect()->back()->withErrors(['checkout' => $e->getMessage()]);
        }

        return redirect()->route('pos')->with('success', 'Sale draft discarded.');
    }

    private function getVisibleSale(Request $request, SalesOrder $salesOrder): SalesOrder
    {
        $this->authorize(PermissionsEnum::POS_ACCESS);
        $actor = $request->user() ?? throw new RuntimeException('Unauthenticated.');

        return $this->salesOrderService->getPosVisibleOrder($salesOrder, $actor, $this->currentSalesShift($actor));
    }

    private function currentSalesShift(User $actor): ?CashRegisterShift
    {
        $shift = $this->posSessionService->currentShift($actor);
        $storeId = $shift?->register?->store_id;

        return $storeId !== null && $this->saleAccess->activeStores($actor, pos: true)->whereKey($storeId)->exists()
            ? $shift
            : null;
    }
}
