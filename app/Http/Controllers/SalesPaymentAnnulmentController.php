<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Enums\PermissionsEnum;
use App\Http\Requests\SalesOrders\StoreSalesPaymentAnnulmentRequest;
use App\Models\SalesOrder;
use App\Services\SalesPaymentAnnulmentService;
use Illuminate\Http\RedirectResponse;
use InvalidArgumentException;

final class SalesPaymentAnnulmentController extends Controller
{
    public function store(StoreSalesPaymentAnnulmentRequest $request, SalesOrder $salesOrder, int $payment, SalesPaymentAnnulmentService $annulments): RedirectResponse
    {
        $this->authorize(PermissionsEnum::SALES_MANAGE);
        $this->authorize(PermissionsEnum::SALES_CORRECT_RECEIPT);
        $data = $request->safe();
        try {
            $annulments->annul($request->user() ?? abort(401), $salesOrder, $payment, $data->integer('expected_version'),
                $data->string('operation_id')->lower()->toString(), $data->string('mode')->toString(), $data->string('reason')->toString());
        } catch (InvalidArgumentException $exception) {
            return redirect()->route('sales-orders.show', $salesOrder)->withErrors(['annulment' => __($exception->getMessage())]);
        }

        return redirect()->route('sales-orders.show', $salesOrder)->with('success', __('Payment annulled.'));
    }
}
