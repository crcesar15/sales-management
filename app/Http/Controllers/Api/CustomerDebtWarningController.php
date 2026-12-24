<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Enums\PermissionsEnum;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\SalesOrders\CustomerDebtWarningRequest;
use App\Services\CustomerDebtWarningService;
use Illuminate\Http\JsonResponse;

final class CustomerDebtWarningController extends Controller
{
    public function __construct(private readonly CustomerDebtWarningService $debt) {}

    public function __invoke(CustomerDebtWarningRequest $request): JsonResponse
    {
        $actor = $request->user() ?? abort(401);
        $pos = $request->string('channel')->value() === 'pos';
        $salesOrderId = $request->validated('sales_order_id') === null ? null : $request->integer('sales_order_id');
        if ($salesOrderId === null) {
            $this->authorize(($pos ? PermissionsEnum::POS_ACCESS : PermissionsEnum::SALES_CREATE)->value, $actor);
        }

        $balance = $this->debt->outstandingBalance(
            $actor,
            $request->integer('customer_id'),
            $pos ? null : $request->integer('store_id'),
            $salesOrderId,
        );

        return response()->json(['data' => ['outstanding_balance' => $balance]]);
    }
}
