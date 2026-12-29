<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Enums\PermissionsEnum;
use App\Http\Requests\SalesOrders\StoreSalesPaymentReplacementRequest;
use App\Models\SalesOrder;
use App\Models\SalesOrderPayment;
use App\Services\SalesPaymentReplacementService;
use Illuminate\Http\RedirectResponse;
use InvalidArgumentException;

final class SalesPaymentReplacementController extends Controller
{
    public function store(StoreSalesPaymentReplacementRequest $request, SalesOrder $salesOrder, SalesOrderPayment $payment, SalesPaymentReplacementService $replacements): RedirectResponse
    {
        $this->authorize(PermissionsEnum::SALES_MANAGE);
        $this->authorize(PermissionsEnum::SALES_CORRECT_RECEIPT);
        $data = $request->safe();
        try {
            $replacements->replace(
                $request->user() ?? abort(401), $salesOrder, $payment,
                $data->integer('expected_version'), $data->string('operation_id')->lower()->toString(),
                $data->string('mode')->toString(), $data->string('received_amount')->toString(),
                $data->string('reason')->toString(), $data->string('evidence')->toString(),
            );
        } catch (InvalidArgumentException $exception) {
            return redirect()->route('sales-orders.show', $salesOrder)->withErrors(['replacement' => __($exception->getMessage())]);
        }

        return redirect()->route('sales-orders.show', $salesOrder)->with('success', __('Payment amount corrected.'));
    }
}
