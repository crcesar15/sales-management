import type { PurchaseOrder, PurchaseOrderLineItem, PurchaseOrderLineVariant, ReceptionPurchaseLineItem } from "./purchase-order-types";
import type { UserResponse } from "./user-types";
import type { VendorResponse } from "./vendor-types";
import type { StoreResponse } from "./store-types";
import type { PurchaseUnitResponse } from "./product-variant-types";

export type ReceptionOrderStatus = "pending" | "completed" | "cancelled";

export interface ReceptionOrderLineSummary {
  id: number;
  reception_order_id: number;
  purchase_order_item_id: number;
  product_variant_id: number;
  quantity: string;
  conversion_factor: number;
  price: string;
  total: string;
  created_at: string | null;
  updated_at: string | null;
}

export interface ReceptionOrderLineItem extends ReceptionOrderLineSummary {
  batch_allocations: ReceptionOrderBatchAllocation[];
  product_variant?: PurchaseOrderLineVariant | null;
  purchase_order_item?: Pick<PurchaseOrderLineItem, "id" | "purchase_order_id" | "product_variant_id" | "catalog_id" | "unit_id" | "unit" | "quantity" | "price" | "total"> | null;
  // The API exposes this alias; the web resource uses purchase_order_item.unit.
  purchase_unit?: PurchaseUnitResponse | null;
}

export interface ReceptionOrderBatchAllocation {
  id: number;
  reception_order_product_id: number;
  purchase_unit_quantity: number;
  loose_unit_quantity: number;
  base_quantity: number;
  expiry_date: string | null;
  batch_identifier: string | null;
}

export interface ReceptionOrder {
  id: number;
  purchase_order_id: number;
  user_id: number;
  vendor_id: number;
  store_id: number;
  reception_date: string | null;
  notes: string | null;
  status: ReceptionOrderStatus;
  created_at: string | null;
  updated_at: string | null;
}

export interface ReceptionOrderHistoryEntry extends ReceptionOrder {
  vendor?: Pick<VendorResponse, "id" | "fullname"> | null;
  store?: (Pick<StoreResponse, "id" | "name" | "code"> & { status?: string; deleted_at?: string | null }) | null;
  user?: Pick<UserResponse, "id" | "full_name"> | null;
}

export interface ReceptionOrderResponse extends ReceptionOrderHistoryEntry {
  purchase_order?: (Pick<PurchaseOrder, "id" | "status" | "order_date" | "total"> & {
    vendor?: Pick<VendorResponse, "id" | "fullname"> | null;
    line_items?: ReceptionPurchaseLineItem[];
  }) | null;
  vendor?: Pick<VendorResponse, "id" | "fullname" | "email" | "phone" | "address" | "details" | "additional_contacts"> | null;
  line_items: ReceptionOrderLineItem[];
}

export interface ReceptionOrderListResponse {
  data: ReceptionOrderResponse[];
  meta: {
    current_page: number;
    last_page: number;
    per_page: number;
    total: number;
  };
}

export interface ReceptionOrderFilters {
  status: string;
  purchase_order_id: number | null;
  vendor_id: number | null;
  store_id: number | null;
  from: string;
  to: string;
  filter?: string;
  order_by?: string;
  order_direction?: string;
  per_page?: number;
}

export interface ReceptionOrderPayload {
  purchase_order_id: number;
  store_id: number;
  reception_date?: string | null;
  notes?: string | null;
  items: Array<{
    purchase_order_item_id: number;
    batches: Array<{
      purchase_unit_quantity: number;
      loose_unit_quantity: number;
      expiry_date?: string | null;
      batch_identifier?: string | null;
    }>;
  }>;
}
