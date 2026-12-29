import type { UserResponse } from "./user-types";
import type { StoreResponse } from "./store-types";
import type { PaymentMethod } from "./purchase-order-types";

export type SalesOrderStatus = "draft" | "validated" | "fulfilled" | "completed" | "cancelled";
export type SalesOrderPaymentStatus = "pending" | "partially_paid" | "paid" | "voided";
export type CancellationCashierStatus = "ausente" | "bloqueado";
export type CustomerDebtContext = { channel: "pos" } | { channel: "administration"; store_id: number };
export type DiscountType = "flat" | "percentage";

export interface SalesOrderItem {
  id: number;
  sales_order_id: number;
  product_variant_id: number;
  sale_unit_id: number | null;
  quantity: number;
  unit_price: number;
  line_discount?: number;
  original_unit_price?: number;
  conversion_factor: number;
  line_total: number;
  exact: {
    unit_price: string;
    line_discount: string;
    line_total: string;
  };
  product_variant?: {
    id: number;
    name: string;
    identifier: string;
    sku?: string;
    barcode?: string | null;
    option_values?: string | null;
    minimum_stock_level?: number | null;
    location_code?: string | null;
    sale_units?: Array<{
      id: number;
      name: string;
      conversion_factor: number;
      price: number;
    }>;
    product?: {
      id: number;
      name: string;
      brand: { id: number; name: string } | null;
      measurement_unit?: { id: number; name: string } | null;
    };
  };
  sale_unit?: {
    id: number;
    name: string;
    conversion_factor: number;
  } | null;
  stock?: number;
  stock_allocations?: SalesOrderStockAllocation[];
}

export interface SalesOrderStockAllocation {
  batch_id: number;
  quantity: number;
  batch?: {
    id: number;
    identifier: string;
    expiry_date: string | null;
  } | null;
}

export interface SalesOrderHandoverAllocation {
  sales_order_item_id: number;
  batch_id: number;
  quantity: number;
  product: string;
  variant: string;
  brand: string | null;
  base_unit: string;
  batch_identifier: string;
  expiry_date: string | null;
  location_code: string | null;
}

export interface SalesOrderHandoverPreview {
  token: string;
  customer_id?: number | null;
  allocations: SalesOrderHandoverAllocation[];
}

export interface AdminCollectionContext {
  can_collect: boolean;
  effective_business_date: string | null;
  monetary_precision: number;
  business_timezone: string;
}

export interface SalesReceipt {
  id: number;
  user_id: number;
  cash_register_shift_id: number | null;
  receiving_store_id: number | null;
  sales_order_payment_id: number | null;
  payment_method: PaymentMethod;
  received_amount: string;
  applied_amount?: string | null;
  settlement_rounding: string;
  excess_amount: string;
  tendered_amount: string | null;
  change_amount: string | null;
  monetary_precision: number;
  effective_business_date: string;
  effective_at: string | null;
  registered_at: string;
  confirmed_at: string | null;
  reference: string | null;
  proof_url: string | null;
}

export interface SalesReceiptDocumentCorrection {
  id: number;
  version: number;
  reference: string;
  reason: string;
  actor_name: string | null;
  created_at: string;
}

export interface SalesReceiptDocumentation {
  can_correct: boolean;
  version: number;
  corrections: SalesReceiptDocumentCorrection[];
}

export interface SalesOrderPayment {
  id: number;
  user_id?: number | null;
  cash_register_shift_id?: number | null;
  created_at?: string | null;
  effective_at?: string | null;
  effective_business_date?: string | null;
  sales_order_id: number;
  payment_method: PaymentMethod;
  amount: number;
  tendered_amount: number | null;
  change_amount: number;
  exact: {
    amount: string;
    tendered_amount: string | null;
    change_amount: string;
    received_amount: string | null;
    settlement_rounding: string | null;
    excess_amount: string | null;
    monetary_precision: number | null;
  };
  reference: string | null;
  application_status?: "active" | "annulled";
  user_name?: string | null;
  receiving_store_id?: number | null;
  receiving_store_name?: string | null;
}

export interface PaymentAnnulmentHistory {
  kind: "annulment";
  payment_id: number;
  operation_id: string;
  reason: string;
  actor_id: number;
  registered_at: string;
}

export interface PaymentAnnulmentOffer {
  can_annul: boolean;
  mode: "open" | "historical";
  version: number;
  annulment: PaymentAnnulmentHistory | null;
}

export interface PaymentReplacementTarget {
  payment_id: number;
  active_payment_id: number;
  expected_version: number;
  mode: "open" | "historical";
  monetary_precision: number;
}

export interface PaymentReplacementHistory {
  kind: "replacement";
  operation_id: string;
  mode: PaymentReplacementTarget["mode"];
  version: number;
  receipt_id: number;
  root_payment_id: number;
  payment_id: number;
  replacement_payment_id: number;
  sales_order_id: number;
  actor_id: number;
  actor_name: string | null;
  collector_id: number;
  receiving_store_id: number;
  receiving_shift_id: number;
  previous_received_amount: string | null;
  received_amount: string | null;
  reason: string;
  evidence: string;
  registered_at: string | null;
}

export interface ReceiptCorrection {
  kind?: never;
  receipt_id: number;
  original: { sales_order_id: number; status: "annulled" };
  replacement: { sales_order_id: number; status: "active"; applied_amount: string | null };
  receipt: {
    collector_id: number;
    effective_business_date: string | null;
    registered_at: string | null;
    effective_at: string | null;
  } | null;
  actor_id: number;
  reason: string;
  registered_at: string;
}

export interface ReceiptReassignmentTarget {
  id: number;
  exact_outstanding_balance: string;
}

export interface ReceiptReassignmentOptions {
  reassignable_receipt_ids: number[];
  receipt_reassignment_targets: { receipt_id: number; targets: ReceiptReassignmentTarget[] }[];
}

export interface SalesOrder {
  id: number;
  customer_id: number | null;
  user_id: number;
  store_id: number;
  cash_register_shift_id: number | null;
  status: SalesOrderStatus;
  payment_status: SalesOrderPaymentStatus;
  discount_type: DiscountType;
  discount_value: number;
  sub_total: number;
  discount: number;
  tax_amount: number;
  total: number;
  outstanding_balance: number;
  exact: {
    discount_value: string;
    sub_total: string;
    discount: string;
    tax_amount: string;
    total: string;
    outstanding_balance: string;
    applied_amount: string;
    monetary_precision: number | null;
    tax_rate_snapshot: string | null;
  };
  items_count: number;
  token: string | null;
  notes: string | null;
  created_at: string | null;
  updated_at: string | null;
  validated_at: string | null;
  fulfilled_at: string | null;
  completed_at: string | null;
  paid_at: string | null;
  cancelled_at: string | null;
  cancellation_reason: string | null;
  cancelled_by?: Pick<UserResponse, "id" | "full_name"> | null;
  cancellation_cashier_status?: CancellationCashierStatus | null;
  fulfilled_by: number | null;
  customer?: {
    id: number | null;
    display_name: string | null;
    email: string | null;
    first_name: string | null;
    last_name: string | null;
    phone: string | null;
    tax_id: string | null;
    tax_id_name: string | null;
  } | null;
  user?: Pick<UserResponse, "id" | "full_name">;
  fulfiller?: Pick<UserResponse, "id" | "full_name">;
  store?: Pick<StoreResponse, "id" | "name" | "code">;
  cash_register_shift?: {
    id: number;
    status: string | null;
    opened_at: string | null;
    cash_register?: {
      id: number;
      name: string;
      code: string;
    } | null;
  } | null;
  items?: SalesOrderItem[];
  payments?: SalesOrderPayment[];
  receipts?: SalesReceipt[];
  receipt_corrections?: ReceiptCorrection[];
}

// NOTE: payment_method is NOT on the SalesOrder header — derive from payments if needed for display

export type SalesOrderResponse = SalesOrder;

export interface SaleActionHistoryEntry {
  action: "edited" | "validated" | "reopened";
  actor_name: string | null;
  recorded_at: string;
}

export interface SalesOrderDetailResponse extends SalesOrderResponse {
  action_history: SaleActionHistoryEntry[];
}

export interface AdminSalesOrderDetailResponse extends Omit<SalesOrderDetailResponse, "receipt_corrections"> {
  receipt_replacement_targets: PaymentReplacementTarget[];
  receipt_corrections: (ReceiptCorrection | PaymentReplacementHistory)[];
}

export interface SalesOrderActions {
  edit: boolean;
  manage: boolean;
  collect: boolean;
}

export type PosSalesOrderResponse = Pick<
  SalesOrder,
  "id" | "user_id" | "store_id" | "cash_register_shift_id" | "status" | "payment_status" | "total" | "items_count" | "created_at"
> & {
  exact: Pick<SalesOrder["exact"], "total" | "monetary_precision">;
  customer?: Pick<NonNullable<SalesOrder["customer"]>, "id" | "display_name" | "tax_id"> | null;
  user?: Pick<UserResponse, "id" | "full_name">;
  store?: Pick<StoreResponse, "id" | "name" | "code">;
};

export interface SalesOrderListResponse {
  data: SalesOrderResponse[];
  meta: {
    current_page: number;
    last_page: number;
    per_page: number;
    total: number;
  };
}

export type SalesOrderSortField = "id" | "customer" | "store" | "created_at" | "status" | "payment_status" | "items_count" | "total";
export type SalesOrderSortDirection = "asc" | "desc";

export interface SalesOrderFilters {
  store_id?: number | null;
  date_basis?: "created" | "fulfilled";
  report_to?: string;
  report_period?: string;
  search?: string;
  status?: string;
  payment_status?: SalesOrderPaymentStatus | "unpaid";
  from?: string;
  to?: string;
}

export type SalesOrderWebFilters = Omit<SalesOrderFilters, "status" | "payment_status"> & {
  status?: SalesOrderListSettings["status"];
  payment_status?: SalesOrderListSettings["payment_status"];
  order_by?: SalesOrderSortField;
  order_direction?: SalesOrderSortDirection;
};

export interface SalesOrderListSettings {
  store_id: number | null;
  date_basis: NonNullable<SalesOrderFilters["date_basis"]>;
  from: string;
  to: string;
  status: SalesOrderStatus | "";
  payment_status: NonNullable<SalesOrderFilters["payment_status"]> | "";
  order_by: SalesOrderSortField;
  order_direction: SalesOrderSortDirection;
  per_page: number;
}

// Payload interfaces for create/update operations

export interface SalesOrderItemPayload {
  product_variant_id: number;
  sale_unit_id?: number | null;
  quantity: number;
  unit_price: number;
  line_discount?: number;
  conversion_factor?: number;
}

export interface SalesOrderPaymentPayload {
  payment_method: PaymentMethod;
  amount: number;
  reference?: string | null;
}

export interface SalesOrderPayload {
  customer_id?: number | null;
  is_walk_in?: boolean;
  discount_type: DiscountType;
  discount_value: number;
  notes?: string | null;
  items: SalesOrderItemPayload[];
  payments: SalesOrderPaymentPayload[];
}

// Line item type for create/edit form (local state, not persisted)
export interface SalesOrderLineItemForm {
  id: string;
  product_variant_id: number;
  product_name: string;
  brand_name: string | null;
  base_unit_name?: string | null;
  location_code?: string | null;
  variant_identity?: string | null;
  variant_label: string | null;
  identifier?: string | null;
  barcode?: string | null;
  has_multiple_sale_units?: boolean;
  sale_unit_id: number | null;
  quantity: number;
  unit_price: string;
  line_discount?: string;
  original_unit_price: string;
  conversion_factor: number;
  stock?: number | null;
  minimum_stock_level?: number | null;
  sale_units?: VariantSearchResult["sale_units"];
  sale_unit?: {
    id: number;
    name: string;
    conversion_factor: number;
  } | null;
}

// Payment form type for create/edit (local state)
export interface SalesOrderPaymentForm {
  id?: number;
  payment_method: PaymentMethod;
  amount: string;
  reference: string | null;
}

// POS search returns legacy numeric prices; Administration's sale selector returns decimal strings.
export interface VariantSearchResult<Price extends number | string = number | string> {
  id: number;
  identifier: string | null;
  barcode: string | null;
  option_values: string | null;
  price: Price;
  stock: number | null;
  location_code?: string | null;
  minimum_stock_level: number | null;
  thumbnail_url?: string | null;
  product?: {
    id: number;
    name: string;
    brand?: { id: number; name: string } | null;
    measurement_unit?: { id: number; name: string } | null;
  } | null;
  sale_units?: Array<{
    id: number;
    name: string;
    conversion_factor: number;
    price: Price;
  }>;
}

export type SaleVariantSearchScope =
  | { store_id: number; sales_order_id?: never }
  | { sales_order_id: number; store_id?: never };

// Customer option for select/autocomplete
export interface CustomerOption {
  id: number;
  first_name: string;
  last_name: string;
  email: string | null;
  phone: string | null;
  tax_id: string;
  tax_id_name: string;
}

// Store option for the sales order store selector
export interface StoreOption {
  id: number;
  name: string;
  code: string | null;
}
