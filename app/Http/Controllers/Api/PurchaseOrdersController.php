<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Enums\PermissionsEnum;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\PurchaseOrders\StorePurchaseOrderRequest;
use App\Http\Requests\Api\PurchaseOrders\UpdatePurchaseOrderRequest;
use App\Http\Resources\PurchaseOrder\PurchaseOrderListCollection;
use App\Http\Resources\PurchaseOrder\PurchaseOrderResource;
use App\Models\PurchaseOrder;
use App\Services\PurchaseOrderService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use RuntimeException;

final class PurchaseOrdersController extends Controller
{
    public function __construct(private readonly PurchaseOrderService $purchaseOrderService) {}

    // Get all purchase orders
    public function index(Request $request): PurchaseOrderListCollection
    {
        $this->authorize(PermissionsEnum::PURCHASE_ORDERS_VIEW->value, auth()->user());

        return new PurchaseOrderListCollection($this->purchaseOrderService->apiList(
            $request->user() ?? throw new RuntimeException('Unauthenticated.'),
            explode(',', $request->string('include', '')->value()),
            $request->string('status', 'all')->value(),
            $request->string('filter', '')->value(),
            $request->string('order_by', 'created_at')->value(),
            $request->string('order_direction', 'ASC')->value(),
            $request->integer('per_page', 10),
        ));
    }

    public function show(PurchaseOrder $order): JsonResponse
    {
        $this->authorize(PermissionsEnum::PURCHASE_ORDERS_VIEW->value, auth()->user());
        $order->load(['vendor', 'user', 'lineItems.unit', 'lineItems.productVariant.product', 'lineItems.receptionOrderItems.receptionOrder']);

        return (new PurchaseOrderResource($order))->response()->setStatusCode(200);
    }

    public function store(StorePurchaseOrderRequest $request): JsonResponse
    {
        $this->authorize(PermissionsEnum::PURCHASE_ORDERS_CREATE->value, auth()->user());

        $order = $this->purchaseOrderService->create(
            $request->validated(),
            $request->user() ?? throw new RuntimeException('Unauthenticated.'),
        );

        return (new PurchaseOrderResource($order))->response()->setStatusCode(201);
    }

    public function update(UpdatePurchaseOrderRequest $request, PurchaseOrder $order): JsonResponse
    {
        $this->authorize(PermissionsEnum::PURCHASE_ORDERS_EDIT->value, auth()->user());

        $order = $this->purchaseOrderService->update(
            $order,
            $request->validated(),
            $request->user() ?? throw new RuntimeException('Unauthenticated.'),
        );

        return (new PurchaseOrderResource($order))->response()->setStatusCode(200);
    }

    // Delete a purchase order
    public function destroy(PurchaseOrder $order): Response
    {
        $this->authorize(PermissionsEnum::PURCHASE_ORDERS_EDIT->value, auth()->user());

        $order->delete();

        return response()->noContent();
    }
}
