<?php

declare(strict_types=1);

namespace App\Http\Resources\ReceptionOrder;

use App\Http\Resources\PurchaseOrder\PurchaseOrderWebResource;
use App\Models\ReceptionOrder;
use App\Models\ReceptionOrderProduct;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Arr;

/** @mixin ReceptionOrder */
final class ReceptionOrderWebResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        /** @var ReceptionOrder $reception */
        $reception = $this->resource;
        $data = PurchaseOrderWebResource::reception($reception);
        if ($reception->relationLoaded('purchaseOrder')) {
            $purchase = $reception->getRelation('purchaseOrder');
            $data['purchase_order'] = $purchase === null ? null : (new PurchaseOrderWebResource($purchase))->resolve($request);
        }
        if ($reception->relationLoaded('lineItems')) {
            $data['line_items'] = $reception->lineItems->map(function (ReceptionOrderProduct $item): array {
                $line = Arr::only($item->attributesToArray(), [
                    'id', 'reception_order_id', 'purchase_order_item_id', 'product_variant_id',
                    'quantity', 'conversion_factor', 'price', 'total', 'created_at', 'updated_at',
                ]);
                if ($item->relationLoaded('productVariant')) {
                    $line['product_variant'] = PurchaseOrderWebResource::variant($item->getRelation('productVariant'));
                }
                if ($item->relationLoaded('purchaseOrderItem')) {
                    $purchaseItem = $item->getRelation('purchaseOrderItem');
                    $line['purchase_order_item'] = $purchaseItem === null ? null : Arr::only(
                        $purchaseItem->setAppends([])->attributesToArray(),
                        ['id', 'purchase_order_id', 'product_variant_id', 'catalog_id', 'unit_id', 'quantity', 'price', 'total'],
                    );
                    if ($purchaseItem !== null && $purchaseItem->relationLoaded('unit')) {
                        $line['purchase_order_item']['unit'] = $purchaseItem->getRelation('unit')?->attributesToArray();
                    }
                }
                if ($item->relationLoaded('batchAllocations')) {
                    $line['batch_allocations'] = $item->batchAllocations->map(fn ($allocation) => Arr::only(
                        $allocation->attributesToArray(),
                        ['id', 'reception_order_product_id', 'purchase_unit_quantity', 'loose_unit_quantity', 'base_quantity', 'expiry_date', 'batch_identifier', 'created_at', 'updated_at'],
                    ))->values()->all();
                }

                return $line;
            })->values()->all();
        }

        return $data;
    }
}
