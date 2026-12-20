import type { UserResponse } from "./user-types";
import type { VendorResponse } from "./vendor-types";
import type { ProductVariantResponse, PurchaseUnitResponse } from "./product-variant-types";
import type { ReceptionOrderHistoryEntry, ReceptionOrderLineSummary } from "./reception-order-types";
import type { PricingPreview } from "./pricing-types";

export type PurchaseDiscountType = "flat" | "percentage";

export interface PurchaseOrderFormValues {
  vendor_id: number;
  order_date: Date;
  expected_arrival_date: Date | null;
  discount_type: PurchaseDiscountType;
  discount_value: number | null;
  notes: string | null;
}

export interface PurchaseOrderLineCalculation {
  gross_total: string;
  discount_type: PurchaseDiscountType;
  discount_value: string;
  discount_amount: string;
  total: string;
  allocated_discount: string;
  final_total: string;
  actual_unit_cost: number;
  actual_base_unit_cost: number;
}

export interface PurchaseOrderFinancialPreview {
  items: PurchaseOrderLineCalculation[];
  gross_sub_total: string;
  line_discount_total: string;
  sub_total: string;
  discount_type: PurchaseDiscountType;
  discount_value: string;
  discount: string;
  total: string;
  replacement_pricing: PricingPreview[];
}

export type PurchaseOrderStatus = "draft" | "approved" | "closed" | "cancelled";

export type PurchaseOrderReceiptStatus = "not_received" | "partially_received" | "fully_received";

export type PaymentMethod = "cash" | "credit_card" | "qr" | "transfer";

export interface CatalogEntry {
  id: number;
  product_variant_id: number;
  vendor_id: number;
  price: string | number;
  payment_terms: string | null;
  details: string | null;
  unit_id: number | null;
  minimum_order_quantity: number | null;
  lead_time_days: number | null;
  unit?: PurchaseUnitResponse | null;
}

export interface PurchaseOrderLineVariant extends Pick<ProductVariantResponse, "id" | "name" | "identifier" | "stock" | "minimum_stock_level" | "has_expiration"> {
  product?: (Pick<ProductVariantResponse["product"], "id" | "name"> & {
    brand?: { id: number; name: string } | null;
    measurement_unit?: { id: number; name: string; abbreviation: string } | null;
  }) | null;
}

export interface PurchaseOrderLineItem {
  discount_type: PurchaseDiscountType;
  discount_value: string | number;
  discount_amount: string | number;
  gross_total: number;
  pricing_reference: boolean;
  id: number;
  purchase_order_id: number;
  product_variant_id: number;
  catalog_id: number | null;
  unit_id: number | null;
  unit?: PurchaseUnitResponse | null;
  quantity: string | number;
  received_quantity: string | number;
  remaining_quantity: string | number;
  available_quantity?: string;
  price: string | number;
  total: string | number;
  product_variant?: PurchaseOrderLineVariant | null;
  catalog_entry?: CatalogEntry | null;
  reception_order_items?: Array<ReceptionOrderLineSummary & { reception_order?: ReceptionOrderHistoryEntry | null }>;
}

export interface ReceptionPurchaseLineItem extends PurchaseOrderLineItem {
  // The selector always loads global availability, excluding the current reception when editing.
  available_quantity: string;
}

export interface PurchaseOrder {
  discount_type: PurchaseDiscountType;
  discount_value: string | number;
  gross_sub_total: number;
  line_discount_total: number;
  id: number;
  user_id: number;
  vendor_id: number;
  status: PurchaseOrderStatus;
  order_date: string | null;
  expected_arrival_date: string | null;
  sub_total: string | number | null;
  discount: string | number | null;
  total: string | number | null;
  notes: string | null;
  completion_notes: string | null;
  is_paid: boolean;
  paid_at: string | null;
  proof_of_payment_type: PaymentMethod | null;
  proof_of_payment_number: string | null;
  is_fully_received: boolean;
  receipt_status: PurchaseOrderReceiptStatus;
  created_at: string | null;
  updated_at: string | null;
}

export interface PurchaseOrderResponse extends PurchaseOrder {
  can_view_reception_history?: boolean;
  can_create_reception?: boolean;
  user?: Pick<UserResponse, "id" | "full_name"> | null;
  vendor?: Pick<VendorResponse, "id" | "fullname" | "email" | "phone" | "address" | "details" | "additional_contacts"> | null;
  line_items: PurchaseOrderLineItem[];
  reception_orders?: ReceptionOrderHistoryEntry[];
}

export interface ProofOfPaymentMedia {
  id: number;
  file_name: string;
  mime_type: string;
  size: number;
  url: string;
}

export interface PurchaseOrderListResponse {
  data: PurchaseOrderResponse[];
  meta: {
    current_page: number;
    last_page: number;
    per_page: number;
    total: number;
  };
}

export interface PurchaseOrderFilters {
  status: string;
  vendor_id: number | null;
  from: string;
  to: string;
  is_paid: "paid" | "unpaid" | null;
  filter?: string;
  order_by?: string;
  order_direction?: string;
  per_page?: number;
}

export interface PurchaseOrderPayload {
  discount_type?: PurchaseDiscountType;
  discount_value?: number | null;
  vendor_id: number;
  order_date: string;
  expected_arrival_date?: string | null;
  discount?: number | null;
  notes?: string | null;
  items: Array<{
    id?: number;
    discount_type?: PurchaseDiscountType;
    discount_value?: number | null;
    pricing_reference?: boolean;
    product_variant_id: number;
    catalog_id: number;
    unit_id?: number | null;
    quantity: number;
    price: number;
  }>;
}
