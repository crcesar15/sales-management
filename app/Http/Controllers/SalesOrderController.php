<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Enums\PermissionsEnum;
use App\Http\Requests\SalesOrders\CancelSalesOrderRequest;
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
use App\Models\SalesOrder;
use App\Models\Store;
use App\Services\AdminCollectionService;
use App\Services\ReceiptReassignmentService;
use App\Services\ReportingScopeService;
use App\Services\SalesOrderService;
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
        private readonly AdminCollectionService $adminCollections,
    ) {}

    public function index(IndexSalesOrderRequest $request): InertiaResponse
    {
        $this->authorize(PermissionsEnum::SALES_VIEW);

        $actor = $request->user() ?? throw new RuntimeException('Unauthenticated.');

        $selection = $request->reportSelection($actor);
        $orders = $this->salesOrderService->list(
            filters: $request->validated(),
            actor: $actor,
            perPage: $request->integer('per_page', 20),
            selection: $selection,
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
                ...($selection === null ? [] : [...$selection->filters(), 'report_period' => $request->string('report_period')->toString()]),
            ],
            'stores' => app(ReportingScopeService::class)->stores($actor)->map->only(['id', 'name']),
            'canViewAll' => $actor->can(PermissionsEnum::SALES_VIEW_ALL->value),
        ]);
    }

    public function create(Request $request): InertiaResponse
    {
        $this->authorize(PermissionsEnum::SALES_MANAGE);

        $actor = $request->user() ?? throw new RuntimeException('Unauthenticated.');

        $stores = Store::query()
            ->where('status', 'active')
            ->whereHas('users', fn ($q) => $q->where('users.id', $actor->id))
            ->get(['id', 'name', 'code']);

        return Inertia::render('SalesOrders/Create/Index', [
            'stores' => $stores,
        ]);
    }

    public function store(StoreSalesOrderRequest $request): RedirectResponse
    {
        try {
            $order = $this->salesOrderService->create(
                $request->validated(),
                $request->user() ?? throw new RuntimeException('Unauthenticated.'),
            );
        } catch (InvalidArgumentException $e) {
            return redirect()->back()->withErrors(['items' => $e->getMessage()]);
        }

        return redirect()->route('sales-orders.edit', $order->id)
            ->with('success', 'Sales order created successfully.');
    }

    public function show(SalesOrder $salesOrder): InertiaResponse|RedirectResponse
    {
        $this->authorize(PermissionsEnum::SALES_VIEW);
        $actor = auth()->user() ?? abort(401);
        app(ReportingScopeService::class)->assertSale($actor, $salesOrder);

        if (! in_array($salesOrder->status->value, ['fulfilled', 'completed', 'cancelled'], true)) {
            return redirect()->route('sales-orders.edit', $salesOrder);
        }

        $salesOrder->load([
            'customer',
            'user',
            'store',
            'cashRegisterShift.register',
            'items.productVariant.product.brand',
            'items.saleUnit',
            'items.stockAllocations.batch',
            'payments',
        ]);

        $collection = $this->adminCollections->pageContext($salesOrder, $actor);

        return Inertia::render('SalesOrders/Show/Index', [
            'collection' => $collection,
            'order' => [
                ...(new SalesOrderResource($salesOrder))->resolve(),
                'receipt_corrections' => $this->receiptReassignments->saleHistory($actor, $salesOrder),
            ],
            ...$this->receiptReassignments->reassignmentOptions($actor, $salesOrder),
        ]);
    }

    public function edit(SalesOrder $salesOrder): InertiaResponse|RedirectResponse
    {
        $this->authorize(PermissionsEnum::SALES_MANAGE);

        if (in_array($salesOrder->status->value, ['completed', 'cancelled'], true)) {
            return redirect()->route('sales-orders.show', $salesOrder->id)
                ->with('error', 'Completed and cancelled orders are read-only.');
        }

        $salesOrder->load([
            'customer',
            'user',
            'store',
            'items.productVariant.product.brand',
            'items.productVariant.product.measurementUnit',
            'items.productVariant.values',
            'items.productVariant.batches' => fn (HasMany $query): HasMany => $query
                ->where('status', 'active')
                ->where('store_id', $salesOrder->store_id),
            'items.saleUnit',
            'items.stockAllocations.batch',
            'payments',
        ]);

        $actor = auth()->user() ?? abort(401);
        $collection = $this->adminCollections->pageContext($salesOrder, $actor);

        return Inertia::render('SalesOrders/Edit/Index', [
            'collection' => $collection,
            'order' => [
                ...(new SalesOrderResource($salesOrder))->resolve(),
                'receipt_corrections' => $this->receiptReassignments->saleHistory($actor, $salesOrder),
            ],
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

        return redirect()->route($order->status->value === 'completed' ? 'sales-orders.show' : 'sales-orders.edit', $order)->with('success', 'Sales order fulfilled successfully.');
    }

    public function pay(PaySalesOrderRequest $request, SalesOrder $salesOrder): RedirectResponse
    {
        $proof = $request->validated('proof');
        try {
            $order = $this->adminCollections->collect(
                $salesOrder,
                $request->user() ?? abort(401),
                $request->validated(),
                $proof instanceof UploadedFile ? $proof : null,
            );
        } catch (InvalidArgumentException $e) {
            return redirect()->back()->withErrors(['payments' => $e->getMessage()]);
        }

        return redirect()->route(in_array($order->status->value, ['completed', 'cancelled'], true) ? 'sales-orders.show' : 'sales-orders.edit', $order)
            ->with('success', 'Sales order paid successfully.');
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
