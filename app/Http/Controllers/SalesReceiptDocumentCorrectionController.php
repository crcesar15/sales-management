<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Enums\PermissionsEnum;
use App\Http\Requests\SalesOrders\StoreSalesReceiptDocumentCorrectionRequest;
use App\Models\SalesOrder;
use App\Models\SalesReceipt;
use App\Models\SalesReceiptDocumentCorrection;
use App\Services\SalesReceiptDocumentCorrectionService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\UploadedFile;
use InvalidArgumentException;
use Symfony\Component\HttpFoundation\StreamedResponse;

final class SalesReceiptDocumentCorrectionController extends Controller
{
    public function __construct(private readonly SalesReceiptDocumentCorrectionService $corrections) {}

    public function store(StoreSalesReceiptDocumentCorrectionRequest $request, SalesOrder $salesOrder, SalesReceipt $receipt): RedirectResponse
    {
        $this->authorize(PermissionsEnum::SALES_MANAGE);
        $this->authorize(PermissionsEnum::SALES_CORRECT_RECEIPT);
        $actor = $request->user() ?? abort(401);
        $proof = $request->file('proof');
        abort_unless($proof instanceof UploadedFile, 422);
        $data = $request->safe();

        try {
            $this->corrections->correctClosedQr(
                $actor,
                $receipt,
                $data->integer('expected_version'),
                $data->string('operation_id')->toString(),
                $data->string('reason')->toString(),
                $data->string('reference')->toString(),
                $proof,
            );
        } catch (InvalidArgumentException $exception) {
            return redirect()->route('sales-orders.show', $salesOrder)->withErrors(['document_correction' => __($exception->getMessage())]);
        }

        return redirect()->route('sales-orders.show', $salesOrder)->with('success', __('QR documentation corrected.'));
    }

    public function proof(SalesOrder $salesOrder, SalesReceipt $receipt, SalesReceiptDocumentCorrection $documentCorrection): StreamedResponse
    {
        $this->authorize(PermissionsEnum::SALES_VIEW);

        return $this->corrections->downloadProof(auth()->user() ?? abort(401), $receipt, $documentCorrection);
    }
}
