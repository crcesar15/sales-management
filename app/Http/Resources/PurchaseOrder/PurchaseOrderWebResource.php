<?php

declare(strict_types=1);

namespace App\Http\Resources\PurchaseOrder;

use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderProduct;
use App\Models\ReceptionOrder;
use App\Models\ReceptionOrderProduct;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Arr;

/** @mixin PurchaseOrder */
final class PurchaseOrderWebResource extends JsonResource
{
    /** @return array<string, mixed>|null */
    public static function variant(?Model $variant): ?array
    {
        if ($variant === null) {
            return null;
        }
        $data = $variant->attributesToArray();
        if ($variant->relationLoaded('product')) {
            $product = $variant->getRelation('product');
            $data['product'] = $product?->attributesToArray();
            if ($product !== null) {
                foreach (['brand' => 'brand', 'measurementUnit' => 'measurement_unit'] as $relation => $key) {
                    if ($product->relationLoaded($relation)) {
                        $data['product'][$key] = $product->getRelation($relation)?->attributesToArray();
                    }
                }
            }
        }

        return $data;
    }

    /** @return array<string, mixed> */
    public static function reception(ReceptionOrder $reception): array
    {
        $data = Arr::only($reception->attributesToArray(), [
            'id', 'purchase_order_id', 'user_id', 'vendor_id', 'store_id', 'reception_date',
            'notes', 'status', 'created_at', 'updated_at',
        ]);
        foreach (['vendor', 'store', 'user'] as $relation) {
            if ($reception->relationLoaded($relation)) {
                $model = $reception->getRelation($relation);
                $data[$relation] = $model === null ? null : ($relation === 'user'
                    ? Arr::only($model->attributesToArray(), ['id', 'full_name'])
                    : $model->attributesToArray());
            }
        }

        return $data;
    }

    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        /** @var PurchaseOrder $purchase */
        $purchase = $this->resource;
        $data = Arr::only($purchase->setAppends([])->attributesToArray(), [
            'id', 'user_id', 'vendor_id', 'status', 'is_paid', 'paid_at', 'order_date',
            'expected_arrival_date', 'sub_total', 'discount', 'discount_type', 'discount_value',
            'total', 'notes', 'completion_notes', 'proof_of_payment_type', 'proof_of_payment_number',
            'created_at', 'updated_at',
            'can_view_reception_history', 'can_create_reception',
        ]);
        foreach (['vendor', 'user'] as $relation) {
            if ($purchase->relationLoaded($relation)) {
                $model = $purchase->getRelation($relation);
                $data[$relation] = $model === null ? null : ($relation === 'user'
                    ? Arr::only($model->attributesToArray(), ['id', 'full_name'])
                    : $model->attributesToArray());
            }
        }
        if ($purchase->relationLoaded('lineItems')) {
            $lines = $purchase->lineItems;
            $fully = $lines->isNotEmpty() && $lines->every(
                fn (PurchaseOrderProduct $line): bool => (float) $line->getAttribute('completed_quantity') >= (float) $line->quantity,
            );
            $partial = $lines->contains(fn (PurchaseOrderProduct $line): bool => (float) $line->getAttribute('completed_quantity') > 0);
            $data['receipt_status'] = $fully ? 'fully_received' : ($partial ? 'partially_received' : 'not_received');
            $data['is_fully_received'] = $fully;
            $data['gross_sub_total'] = round((float) $lines->sum(fn (PurchaseOrderProduct $line) => $line->gross_total), 2);
            $data['line_discount_total'] = round((float) $lines->sum('discount_amount'), 2);
            $data['line_items'] = $lines->map(fn (PurchaseOrderProduct $line) => $this->line($line))->values()->all();
        }
        if ($purchase->relationLoaded('receptionOrders')) {
            $data['reception_orders'] = $purchase->receptionOrders->map(fn (ReceptionOrder $item) => self::reception($item))->values()->all();
        }

        return $data;
    }

    /** @return array<string, mixed> */
    private function line(PurchaseOrderProduct $line): array
    {
        $received = (float) $line->getAttribute('completed_quantity');
        $data = Arr::only($line->setAppends([])->attributesToArray(), [
            'id', 'purchase_order_id', 'product_variant_id', 'catalog_id', 'unit_id', 'quantity',
            'price', 'discount_type', 'discount_value', 'discount_amount', 'pricing_reference',
            'total', 'created_at', 'updated_at', 'available_quantity',
        ]);
        $data['received_quantity'] = number_format($received, 4, '.', '');
        $data['remaining_quantity'] = number_format((float) $line->quantity - $received, 4, '.', '');
        $data['gross_total'] = $line->gross_total;
        if ($line->relationLoaded('unit')) {
            $data['unit'] = $line->getRelation('unit')?->attributesToArray();
        }
        if ($line->relationLoaded('catalog')) {
            $catalog = $line->getRelation('catalog');
            $data['catalog_entry'] = $catalog?->attributesToArray();
            if ($catalog !== null && $catalog->relationLoaded('unit')) {
                $data['catalog_entry']['unit'] = $catalog->getRelation('unit')?->attributesToArray();
            }
        }
        if ($line->relationLoaded('productVariant')) {
            $data['product_variant'] = self::variant($line->getRelation('productVariant'));
        }
        if ($line->relationLoaded('visibleReceptionItems')) {
            $data['reception_order_items'] = $line->getRelation('visibleReceptionItems')
                ->map(function (ReceptionOrderProduct $item): array {
                    $result = Arr::only($item->attributesToArray(), [
                        'id', 'reception_order_id', 'purchase_order_item_id', 'product_variant_id',
                        'quantity', 'conversion_factor', 'price', 'total', 'created_at', 'updated_at',
                    ]);
                    if ($item->relationLoaded('receptionOrder')) {
                        $parent = $item->getRelation('receptionOrder');
                        $result['reception_order'] = $parent === null ? null : self::reception($parent);
                    }

                    return $result;
                })->values()->all();
        }

        return $data;
    }
}
