<?php

declare(strict_types=1);

namespace App\Http\Resources\PurchaseOrder;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\ResourceCollection;
use LogicException;

final class PurchaseOrderListCollection extends ResourceCollection
{
    public $collects = PurchaseOrderListResource::class;

    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $collection = $this->collection ?? throw new LogicException('Purchase order collection is not initialized.');

        return [
            'data' => $collection->map(fn (PurchaseOrderListResource $order) => $order->resolve($request)),
            'meta' => [
                'current_page' => $this->resource->currentPage(),
                'last_page' => $this->resource->lastPage(),
                'per_page' => $this->resource->perPage(),
                'total' => $this->resource->total(),
            ],
        ];
    }

    /**
     * @param  array<string, mixed>  $paginated
     * @param  array<string, mixed>  $default
     * @return array<string, mixed>
     */
    public function paginationInformation(Request $request, array $paginated, array $default): array
    {
        return [];
    }
}
