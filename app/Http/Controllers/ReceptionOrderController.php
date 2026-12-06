<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Enums\PermissionsEnum;
use App\Http\Requests\ReceptionOrders\CancelReceptionOrderRequest;
use App\Http\Requests\ReceptionOrders\CompleteReceptionOrderRequest;
use App\Http\Requests\ReceptionOrders\StoreReceptionOrderRequest;
use App\Http\Requests\ReceptionOrders\UpdateReceptionOrderRequest;
use App\Http\Resources\PurchaseOrder\PurchaseOrderWebResource;
use App\Http\Resources\ReceptionOrder\ReceptionOrderCollection;
use App\Http\Resources\ReceptionOrder\ReceptionOrderWebResource;
use App\Models\ReceptionOrder;
use App\Services\ReceptionOrderService;
use App\Services\ReceptionStoreScopeService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;
use InvalidArgumentException;
use RuntimeException;

final class ReceptionOrderController extends Controller
{
    public function __construct(
        private readonly ReceptionOrderService $receptionService,
        private readonly ReceptionStoreScopeService $storeScope,
    ) {}

    public function index(Request $request): InertiaResponse
    {
        $this->authorize(PermissionsEnum::RECEPTION_ORDERS_VIEW);
        $actor = $request->user() ?? throw new RuntimeException('Unauthenticated.');

        $receptionOrders = $this->receptionService->list(
            filters: [
                'status' => $request->string('status', '')->value() ?: null,
                'purchase_order_id' => $request->integer('purchase_order_id') ?: null,
                'vendor_id' => $request->integer('vendor_id') ?: null,
                'store_id' => $request->integer('store_id') ?: null,
                'from' => $request->string('from', '')->value() ?: null,
                'to' => $request->string('to', '')->value() ?: null,
                'filter' => $request->string('filter', '')->value() ?: null,
                'order_by' => $request->string('order_by', 'created_at')->value(),
                'order_direction' => $request->string('order_direction', 'desc')->value(),
            ],
            perPage: $request->integer('per_page', 25),
            actor: $actor,
        );

        return Inertia::render('ReceptionOrders/Index', [
            'receptionOrders' => new ReceptionOrderCollection($receptionOrders),
            'filters' => [
                'status' => $request->string('status', '')->value(),
                'purchase_order_id' => $request->integer('purchase_order_id') ?: null,
                'vendor_id' => $request->integer('vendor_id') ?: null,
                'store_id' => $request->integer('store_id') ?: null,
                'from' => $request->string('from', '')->value(),
                'to' => $request->string('to', '')->value(),
                'filter' => $request->string('filter', '')->value(),
                'order_by' => $request->string('order_by', 'created_at')->value(),
                'order_direction' => $request->string('order_direction', 'desc')->value(),
            ],
            'vendors' => $this->receptionService->vendors(),
            'stores' => $this->storeScope->stores($actor),
        ]);
    }

    public function create(Request $request): InertiaResponse
    {
        $this->authorize(PermissionsEnum::RECEPTION_ORDERS_CREATE);

        return Inertia::render('ReceptionOrders/Create/Index', [
            'purchaseOrders' => $this->receptionService->purchaseOptions()
                ->map(fn ($order) => (new PurchaseOrderWebResource($order))->resolve($request)),
            'stores' => $this->storeScope->stores($request->user() ?? throw new RuntimeException('Unauthenticated.'), true),
        ]);
    }

    public function store(StoreReceptionOrderRequest $request): RedirectResponse
    {
        $actor = $request->user() ?? throw new RuntimeException('Unauthenticated.');
        try {
            $receptionOrder = $this->receptionService->create(
                $request->validated(),
                $actor,
            );
        } catch (InvalidArgumentException $e) {
            return redirect()->back()->withErrors(['items' => $e->getMessage()]);
        }

        return ($actor->can(PermissionsEnum::RECEPTION_ORDERS_VIEW->value)
            ? redirect()->route('reception-orders.show', $receptionOrder->id)
            : redirect()->back())
            ->with('success', 'Reception order created successfully.');
    }

    public function show(ReceptionOrder $receptionOrder): InertiaResponse
    {
        $this->authorize(PermissionsEnum::RECEPTION_ORDERS_VIEW);
        $receptionOrder = $this->receptionService->view($receptionOrder, auth()->user() ?? throw new RuntimeException('Unauthenticated.'));

        return Inertia::render('ReceptionOrders/Show/Index', [
            'receptionOrder' => (new ReceptionOrderWebResource($receptionOrder))->resolve(),
        ]);
    }

    public function edit(ReceptionOrder $receptionOrder): InertiaResponse|RedirectResponse
    {
        $this->authorize(PermissionsEnum::RECEPTION_ORDERS_EDIT);
        $actor = auth()->user() ?? throw new RuntimeException('Unauthenticated.');
        try {
            $receptionOrder = $this->receptionService->view($receptionOrder, $actor, true);
        } catch (InvalidArgumentException $e) {
            return redirect()->back()->withErrors(['status' => $e->getMessage()]);
        }

        return Inertia::render('ReceptionOrders/Edit/Index', [
            'receptionOrder' => (new ReceptionOrderWebResource($receptionOrder))->resolve(),
            'stores' => $this->storeScope->stores($actor, true),
        ]);
    }

    public function update(UpdateReceptionOrderRequest $request, ReceptionOrder $receptionOrder): RedirectResponse
    {
        $actor = $request->user() ?? throw new RuntimeException('Unauthenticated.');
        try {
            $this->receptionService->update(
                $receptionOrder,
                $request->validated(),
                $actor,
            );
        } catch (InvalidArgumentException $e) {
            return redirect()->back()->withErrors(['items' => $e->getMessage()]);
        }

        return ($actor->can(PermissionsEnum::RECEPTION_ORDERS_VIEW->value)
            ? redirect()->route('reception-orders.show', $receptionOrder->id)
            : redirect()->back())
            ->with('success', 'Reception order updated successfully.');
    }

    public function complete(CompleteReceptionOrderRequest $request, ReceptionOrder $receptionOrder): RedirectResponse
    {
        $actor = $request->user() ?? throw new RuntimeException('Unauthenticated.');
        try {
            $this->receptionService->complete(
                $receptionOrder,
                $actor,
            );
        } catch (InvalidArgumentException $e) {
            return redirect()->back()->withErrors(['status' => $e->getMessage()]);
        }

        return ($actor->can(PermissionsEnum::RECEPTION_ORDERS_VIEW->value)
            ? redirect()->route('reception-orders.show', $receptionOrder->id)
            : redirect()->back())
            ->with('success', 'Reception order completed successfully.');
    }

    public function cancel(CancelReceptionOrderRequest $request, ReceptionOrder $receptionOrder): RedirectResponse
    {
        $actor = $request->user() ?? throw new RuntimeException('Unauthenticated.');
        try {
            $this->receptionService->cancel(
                $receptionOrder,
                $request->string('reason', '')->value() ?: null,
                $actor,
            );
        } catch (InvalidArgumentException $e) {
            return redirect()->back()->withErrors(['status' => $e->getMessage()]);
        }

        return ($actor->can(PermissionsEnum::RECEPTION_ORDERS_VIEW->value)
            ? redirect()->route('reception-orders')
            : redirect()->back())
            ->with('success', 'Reception order cancelled.');
    }
}
