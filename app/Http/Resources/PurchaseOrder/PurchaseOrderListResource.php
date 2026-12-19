<?php

declare(strict_types=1);

namespace App\Http\Resources\PurchaseOrder;

use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderProduct;
use App\Models\ReceptionOrderProduct;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Arr;

/** @mixin PurchaseOrder */
final class PurchaseOrderListResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        /** @var PurchaseOrder $order */
        $order = $this->resource;
        $lines = $order->lineItems;
        $fullyReceived = $lines->isNotEmpty() && $lines->every(
            fn (PurchaseOrderProduct $line): bool => (float) $line->getAttribute('completed_quantity') >= (float) $line->quantity,
        );
        $partiallyReceived = $lines->contains(fn (PurchaseOrderProduct $line): bool => (float) $line->getAttribute('completed_quantity') > 0);

        $result = Arr::only($order->setAppends([])->attributesToArray(), [
            'id', 'user_id', 'vendor_id', 'status', 'is_paid', 'paid_at', 'order_date',
            'expected_arrival_date', 'sub_total', 'discount', 'discount_type', 'discount_value',
            'total', 'notes', 'completion_notes', 'proof_of_payment_type', 'proof_of_payment_number',
            'created_at', 'updated_at',
        ]);
        $result['receipt_status'] = $fullyReceived ? 'fully_received' : ($partiallyReceived ? 'partially_received' : 'not_received');
        $result['gross_sub_total'] = round((float) $lines->sum(fn (PurchaseOrderProduct $line) => $line->gross_total), 2);
        $result['line_discount_total'] = round((float) $lines->sum('discount_amount'), 2);
        $result['line_items'] = $lines->map(fn (PurchaseOrderProduct $line) => $this->line($line))->values()->all();

        foreach (['user', 'vendor'] as $relation) {
            if ($order->relationLoaded($relation)) {
                $result[$relation] = $order->getRelation($relation)?->attributesToArray();
            }
        }
        if ($order->relationLoaded('receptionOrders')) {
            $result['reception_orders'] = $order->getRelation('receptionOrders')
                ->map(fn ($reception) => Arr::only($reception->attributesToArray(), [
                    'id', 'purchase_order_id', 'user_id', 'vendor_id', 'store_id', 'reception_date',
                    'notes', 'status', 'created_at', 'updated_at',
                ]))->values()->all();
        }

        return $result;
    }

    /** @return array<string, mixed> */
    private function line(PurchaseOrderProduct $line): array
    {
        $received = (float) $line->getAttribute('completed_quantity');
        $result = Arr::only($line->setAppends([])->attributesToArray(), [
            'id', 'purchase_order_id', 'product_variant_id', 'catalog_id', 'unit_id', 'quantity',
            'price', 'discount_type', 'discount_value', 'discount_amount', 'pricing_reference',
            'total', 'created_at', 'updated_at',
        ]);
        $result['received_quantity'] = number_format($received, 4, '.', '');
        $result['remaining_quantity'] = number_format((float) $line->quantity - $received, 4, '.', '');
        $result['gross_total'] = $line->gross_total;

        foreach (['catalog', 'unit'] as $relation) {
            if ($line->relationLoaded($relation)) {
                $result[$relation] = $line->getRelation($relation)?->attributesToArray();
            }
        }
        if ($line->relationLoaded('productVariant')) {
            $variant = $line->getRelation('productVariant');
            $result['product_variant'] = $variant?->attributesToArray();
            if ($variant !== null) {
                if ($variant->relationLoaded('values')) {
                    $result['product_variant']['values'] = $variant->getRelation('values')->toArray();
                }
                if ($variant->relationLoaded('product')) {
                    $result['product_variant']['product'] = $variant->getRelation('product')?->attributesToArray();
                }
            }
        }
        if ($line->relationLoaded('visibleReceptionItems')) {
            $result['reception_order_items'] = $line->getRelation('visibleReceptionItems')
                ->map(function (ReceptionOrderProduct $item): array {
                    $data = Arr::only($item->attributesToArray(), [
                        'id', 'reception_order_id', 'purchase_order_item_id', 'product_variant_id',
                        'quantity', 'conversion_factor', 'price', 'total', 'created_at', 'updated_at',
                    ]);
                    if ($item->relationLoaded('receptionOrder')) {
                        $reception = $item->getRelation('receptionOrder');
                        $data['reception_order'] = $reception === null ? null : Arr::only($reception->attributesToArray(), [
                            'id', 'purchase_order_id', 'user_id', 'vendor_id', 'store_id', 'reception_date',
                            'notes', 'status', 'created_at', 'updated_at',
                        ]);
                    }

                    return $data;
                })->values()->all();
        }

        return $result;
    }
}
