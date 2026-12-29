<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Enums\PermissionsEnum;
use App\Enums\SalesOrderStatus;
use App\Http\Requests\SalesOrders\CancelSalesOrderRequest;
use App\Http\Requests\SalesOrders\ExceptionalCancelSalesOrderRequest;
use App\Http\Requests\SalesOrders\FulfillSalesOrderRequest;
use App\Http\Requests\SalesOrders\IndexSalesOrderRequest;
use App\Http\Requests\SalesOrders\PaySalesOrderRequest;
use App\Http\Requests\SalesOrders\ReassignReceiptRequest;
use App\Http\Requests\SalesOrders\ReopenSalesOrderRequest;
use App\Http\Requests\SalesOrders\StoreSalesOrderRequest;
use App\Http\Requests\SalesOrders\UpdateSalesOrderRequest;
use App\Http\Requests\SalesOrders\ValidateSalesOrderRequest;
use App\Http\Resources\SalesOrder\SalesOrderCollection;
use App\Http\Resources\SalesOrder\SalesOrderResource;
use App\Models\Batch;
use App\Models\SalesOrder;
use App\Services\AdminCollectionService;
use App\Services\ReceiptReassignmentService;
use App\Services\ReportingScopeService;
use App\Services\SaleAccessService;
use App\Services\SaleActionHistoryService;
use App\Services\SalesOrderService;
use App\Services\SalesPaymentAnnulmentService;
use App\Services\SalesPaymentReplacementService;
use App\Services\SalesReceiptDocumentCorrectionService;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;
use InvalidArgumentException;
use RuntimeException;
use Symfony\Component\HttpFoundation\StreamedResponse;

final class SalesOrderController extends Controller
{
    public function __construct(
        private readonly SalesOrderService $salesOrderService,
        private readonly ReceiptReassignmentService $receiptReassignments,
        private readonly SaleAccessService $saleAccess,
        private readonly AdminCollectionService $adminCollections,
        private readonly SaleActionHistoryService $saleActionHistory,
    ) {}

    public function index(IndexSalesOrderRequest $request): InertiaResponse
    {
        $this->authorize(PermissionsEnum::SALES_VIEW);

        $actor = $request->user() ?? throw new RuntimeException('Unauthenticated.');

        $selection = $request->reportSelection($actor);
        $orderBy = $request->safe()->string('order_by', 'created_at')->toString();
        $orderDirection = $request->safe()->string('order_direction', 'desc')->toString();
        $orders = $this->salesOrderService->list(
            filters: $request->validated(),
            actor: $actor,
            perPage: $request->integer('per_page', 20),
            selection: $selection,
            orderBy: $orderBy,
            orderDirection: $orderDirection,
        );

        return Inertia::render('SalesOrders/Index', [
            'orders' => new SalesOrderCollection($orders),
            'filters' => [
                'search' => $request->string('search', '')->toString(),
                'status' => $request->string('status', '')->toString(),
                'payment_status' => $request->string('payment_status', '')->toString(),
                'from' => $request->string('from', '')->toString(),
                'to' => $request->string('to', '')->toString(),
                'store_id' => $request->integer('store_id') ?: null,
                'date_basis' => $request->string('date_basis', 'created')->toString(),
                'report_to' => $request->string('report_to')->toString(),
                'order_by' => $orderBy,
                'order_direction' => $orderDirection,
                ...($selection === null ? [] : [...$selection->filters(), 'report_period' => $request->string('report_period')->toString()]),
            ],
            'stores' => app(ReportingScopeService::class)->stores($actor)->map->only(['id', 'name']),
            'canViewAll' => $actor->can(PermissionsEnum::SALES_VIEW_ALL->value),
        ]);
    }

    public function create(Request $request): InertiaResponse
    {
        $this->authorize(PermissionsEnum::SALES_CREATE);

        $actor = $request->user() ?? abort(401);
        $stores = $this->saleAccess->activeStores($actor)->get(['id', 'name', 'code']);

        return Inertia::render('SalesOrders/Create/Index', [
            'stores' => $stores,
        ]);
    }

    public function store(StoreSalesOrderRequest $request): RedirectResponse
    {
        $actor = $request->user() ?? abort(401);
        try {
            $order = $this->salesOrderService->create($request->validated(), $actor);
        } catch (InvalidArgumentException $e) {
            return redirect()->back()->withErrors(['items' => $e->getMessage()]);
        }

        $destination = match (true) {
            $this->saleAccess->canManage($actor, $order) => redirect()->route('sales-orders.edit', $order),
            $this->saleAccess->canView($actor, $order) => redirect()->route('sales-orders.show', $order),
            default => redirect()->route('sales-orders.create'),
        };

        return $destination->with('success', 'Sales order created successfully.');
    }

    public function show(SalesOrder $salesOrder, SalesReceiptDocumentCorrectionService $documentCorrections, SalesPaymentAnnulmentService $annulments, SalesPaymentReplacementService $replacements): InertiaResponse|RedirectResponse
    {
        $this->authorize(PermissionsEnum::SALES_VIEW);
        $actor = auth()->user() ?? abort(401);
        abort_unless($this->saleAccess->canView($actor, $salesOrder), 403);

        if (in_array($salesOrder->status, [SalesOrderStatus::DRAFT, SalesOrderStatus::VALIDATED], true)
            && $this->saleAccess->canEdit($actor, $salesOrder)) {
            return redirect()->route('sales-orders.edit', $salesOrder);
        }

        $salesOrder->load([
            'customer',
            'user' => fn ($user) => $user->withTrashed(),
            'canceller:id,first_name,last_name',
            'fulfiller' => fn ($users) => $users->withTrashed(),
            'store' => fn ($stores) => $stores->withTrashed(),
            'cashRegisterShift.register',
            'items.productVariant.product.brand',
            'items.saleUnit',
            'items.stockAllocations.batch',
            'payments.user:id,first_name,last_name',
            'payments.receivingStore:id,name',
        ]);

        $collection = $this->adminCollections->pageContext($salesOrder, $actor);
        $collection['can_collect'] = $collection['can_collect'] && ! $salesOrder->hasAnnulledPosPayment();

        $order = (new SalesOrderResource($salesOrder))->resolve();

        return Inertia::render('SalesOrders/Show/Index', [
            'collection' => $collection,
            'paymentAnnulments' => $annulments->forSale($actor, $salesOrder),
            'receiptDocumentation' => $documentCorrections->forSaleDetail($actor, $salesOrder),
            'order' => [
                ...$order,
                'payments' => $replacements->markSupersededPayments($salesOrder, $order['payments']),
                'receipt_replacement_targets' => $replacements->targets($actor, $salesOrder),
                'receipt_corrections' => [...$this->receiptReassignments->saleHistory($actor, $salesOrder), ...$replacements->forSale($actor, $salesOrder)],
                'action_history' => $this->saleActionHistory->forAuthorizedSale($salesOrder),
            ],
            'canReceivePayments' => $this->salesOrderService->canReceivePayments($salesOrder, $actor),
            'canExceptionallyCancel' => $this->salesOrderService->canExceptionallyCancelPosDraft($salesOrder, $actor),
            ...$this->receiptReassignments->reassignmentOptions($actor, $salesOrder),
        ]);
    }

    public function edit(SalesOrder $salesOrder, SalesPaymentReplacementService $replacements): InertiaResponse|RedirectResponse
    {
        $this->authorize(PermissionsEnum::SALES_MANAGE);
        $actor = auth()->user() ?? abort(401);
        $canEdit = $this->saleAccess->canEdit($actor, $salesOrder);
        if ($salesOrder->status === SalesOrderStatus::FULFILLED) {
            abort_unless($canEdit || ($this->saleAccess->canCollect($actor, $salesOrder)
                && $salesOrder->exactOutstandingBalance()->isPositive()), 403);

            return redirect()->route('sales-orders.show', $salesOrder);
        }

        abort_unless($canEdit, 403);
        if (in_array($salesOrder->status->value, ['completed', 'cancelled'], true)) {
            return redirect()->route('sales-orders.show', $salesOrder->id)
                ->with('error', 'Completed and cancelled orders are read-only.');
        }

        $salesOrder->load([
            'customer',
            'user' => fn ($users) => $users->withTrashed(),
            'fulfiller' => fn ($users) => $users->withTrashed(),
            'store' => fn ($stores) => $stores->withTrashed(),
            'items.productVariant.product.brand',
            'items.productVariant.product.measurementUnit',
            'items.productVariant.values',
            'items.productVariant.batches' => fn (HasMany $query): HasMany => $query
                ->whereIn('batches.id', Batch::query()->select('id')->fulfillableAt($salesOrder->store_id)),
            'items.saleUnit',
            'items.stockAllocations.batch',
            'payments.user:id,first_name,last_name',
            'payments.receivingStore:id,name',
        ]);

        $order = (new SalesOrderResource($salesOrder))->resolve();

        return Inertia::render('SalesOrders/Edit/Index', [
            'collection' => $this->adminCollections->pageContext($salesOrder, $actor),
            'saleActions' => [
                'edit' => $salesOrder->status === SalesOrderStatus::DRAFT,
                'manage' => $this->saleAccess->canManage($actor, $salesOrder),
                'collect' => $this->saleAccess->canCollect($actor, $salesOrder),
            ],
            'order' => [
                ...$order,
                'payments' => $replacements->markSupersededPayments($salesOrder, $order['payments']),
                'receipt_corrections' => $this->receiptReassignments->saleHistory($actor, $salesOrder),
                'action_history' => $this->saleActionHistory->forAuthorizedSale($salesOrder),
            ],
            'canReceivePayments' => $this->salesOrderService->canReceivePayments($salesOrder, $actor),
            ...$this->receiptReassignments->reassignmentOptions($actor, $salesOrder),
        ]);
    }

    public function update(UpdateSalesOrderRequest $request, SalesOrder $salesOrder): RedirectResponse
    {
        try {
            $this->salesOrderService->update(
                $salesOrder,
                $request->validated(),
                $request->user() ?? throw new RuntimeException('Unauthenticated.'),
            );
        } catch (InvalidArgumentException $e) {
            return redirect()->back()->withErrors(['items' => $e->getMessage()]);
        }

        return redirect()->route('sales-orders.edit', $salesOrder->id)
            ->with('success', 'Sales order updated successfully.');
    }

    public function validateOrder(ValidateSalesOrderRequest $request, SalesOrder $salesOrder): RedirectResponse
    {
        try {
            $this->salesOrderService->validate($salesOrder, $request->user() ?? throw new RuntimeException('Unauthenticated.'));
        } catch (InvalidArgumentException $e) {
            return redirect()->back()->withErrors(['validation' => $e->getMessage()]);
        }

        return redirect()->route('sales-orders.edit', $salesOrder)->with('success', 'Sales order validated successfully.');
    }

    public function reopen(ReopenSalesOrderRequest $request, SalesOrder $salesOrder): RedirectResponse
    {
        try {
            $this->salesOrderService->reopen($salesOrder, $request->user() ?? throw new RuntimeException('Unauthenticated.'));
        } catch (InvalidArgumentException $e) {
            return redirect()->back()->withErrors(['reopen' => $e->getMessage()]);
        }

        return redirect()->route('sales-orders.edit', $salesOrder)->with('success', 'Sales order reopened for editing.');
    }

    public function fulfill(FulfillSalesOrderRequest $request, SalesOrder $salesOrder): RedirectResponse
    {
        try {
            $order = $this->salesOrderService->fulfill(
                $salesOrder,
                $request->string('handover_token')->toString(),
                $request->user() ?? throw new RuntimeException('Unauthenticated.'),
            );
        } catch (InvalidArgumentException $e) {
            return redirect()->back()->withErrors(['fulfillment' => $e->getMessage()]);
        }

        return redirect()->route('sales-orders.show', $order)->with('success', 'Sales order fulfilled successfully.');
    }

    public function pay(PaySalesOrderRequest $request, SalesOrder $salesOrder): RedirectResponse
    {
        $actor = $request->user() ?? abort(401);
        $proof = $request->validated('proof');
        try {
            $order = $this->adminCollections->collect(
                $salesOrder,
                $actor,
                $request->validated(),
                $proof instanceof UploadedFile ? $proof : null,
            );
        } catch (InvalidArgumentException $e) {
            return redirect()->back()->withErrors(['payments' => $e->getMessage()]);
        }

        $destination = in_array($order->status, [SalesOrderStatus::FULFILLED, SalesOrderStatus::COMPLETED], true)
            || ($order->origin !== null && ! $this->saleAccess->canManage($actor, $order))
            ? 'sales-orders.show'
            : 'sales-orders.edit';

        return redirect()->route($destination, $order)->with('success', 'Sales order paid successfully.');
    }

    public function downloadReceiptProof(SalesOrder $salesOrder, int $receipt): StreamedResponse
    {
        $this->authorize(PermissionsEnum::SALES_VIEW);

        return $this->adminCollections->downloadProof($salesOrder, $receipt, auth()->user() ?? abort(401));
    }

    public function reassignReceipt(ReassignReceiptRequest $request, SalesOrder $salesOrder, int $receipt): RedirectResponse
    {
        try {
            $this->receiptReassignments->reassign(
                $request->user() ?? abort(401),
                $salesOrder,
                $receipt,
                $request->integer('target_sales_order_id'),
                $request->string('reason')->toString(),
            );
        } catch (InvalidArgumentException $e) {
            return redirect()->back()->withErrors(['receipt' => $e->getMessage()]);
        }

        return redirect()->route('sales-orders.show', $salesOrder)->with('success', 'Sales receipt reassigned.');
    }

    public function reassignOpenReceipt(ReassignReceiptRequest $request, SalesOrder $salesOrder, int $receipt): RedirectResponse
    {
        $this->authorize(PermissionsEnum::SALES_CORRECT_RECEIPT);

        try {
            $this->receiptReassignments->reassignOpen(
                $request->user() ?? abort(401),
                $salesOrder,
                $receipt,
                $request->integer('target_sales_order_id'),
                $request->string('reason')->toString(),
            );
        } catch (InvalidArgumentException $e) {
            return redirect()->back()->withErrors(['receipt' => $e->getMessage()]);
        }

        return redirect()->route('sales-orders.show', $salesOrder)->with('success', 'Sales receipt reassigned.');
    }

    public function exceptionalCancel(ExceptionalCancelSalesOrderRequest $request, SalesOrder $salesOrder): RedirectResponse
    {
        try {
            $this->salesOrderService->exceptionallyCancelPosDraft(
                $salesOrder,
                $request->string('cashier_status')->toString(),
                $request->string('reason')->toString(),
                $request->user() ?? abort(401),
            );
        } catch (InvalidArgumentException $e) {
            return redirect()->back()->withErrors(['cancellation' => $e->getMessage()]);
        }

        return redirect()->route('sales-orders.show', $salesOrder)->with('success', 'Sales order cancelled successfully.');
    }

    public function cancel(CancelSalesOrderRequest $request, SalesOrder $salesOrder): RedirectResponse
    {
        try {
            $this->salesOrderService->cancel($salesOrder, $request->string('reason')->toString(), $request->user() ?? throw new RuntimeException('Unauthenticated.'));
        } catch (InvalidArgumentException $e) {
            return redirect()->back()->withErrors(['cancellation' => $e->getMessage()]);
        }

        return redirect()->route('sales-orders.show', $salesOrder)->with('success', 'Sales order cancelled successfully.');
    }
}
