// Error classes
export class PosError extends Error {
  code: string;

  constructor(message: string, code: string) {
    super(message);
    this.name = "PosError";
    this.code = code;
  }
}

export class PosPermissionError extends PosError {
  constructor(message: string) {
    super(message, "PERMISSION_DENIED");
    this.name = "PosPermissionError";
  }
}

export class PosNetworkError extends PosError {
  constructor(message: string) {
    super(message, "NETWORK_ERROR");
    this.name = "PosNetworkError";
  }
}

// Data types
export interface CashRegister {
  id: number;
  name: string;
  code: string;
  store_id: number;
  is_default: boolean;
  status: "active" | "inactive";
  current_shift?: { status: "open" } | null;
  store?: PosStore | null;
  created_at: string;
  updated_at: string;
}

export interface CashRegisterShift {
  exact: {
    opening_balance: string;
    closing_balance: string | null;
    expected_closing: string | null;
    difference: string | null;
  };
  id: number;
  cash_register_id: number;
  user_id: number | null;
  opening_balance: string;
  closing_balance: string | null;
  expected_closing: string | null;
  difference: string | null;
  status: "open" | "closed" | "forced_close";
  opened_at: string | null;
  closed_at: string | null;
  opening_notes: string | null;
  closing_notes: string | null;
  discrepancy_reason: string | null;
  cash_register?: CashRegister;
  user?: {
    id: number;
    full_name: string;
  } | null;
}

export interface ShiftReconciliation {
  review_token?: string | null;
  has_missing_receipt_evidence: boolean;
  exact: {
    opening_balance: string;
    cash_sales: string;
    cash_in: string;
    cash_out: string;
    expected_closing: string;
  };
  opening_balance: number;
  cash_sales: number;
  cash_sales_count: number;
  cash_in: number;
  cash_out: number;
  expected_closing: number;
  open_drafts_count: number;
}

export interface ClosedShiftReconciliation extends ShiftReconciliation {
  counted_cash: number;
  difference: number;
}

export interface PosCloseShiftPayload {
  review_token?: string | null;
  closing_balance: number | string;
  closing_notes?: string | null;
  discrepancy_reason?: string | null;
}

export interface PosMovementPayload {
  type: "cash_in" | "cash_out";
  amount: string;
  reason: string;
}

export interface PosCloseShiftResponse {
  shift: CashRegisterShift;
  summary: ClosedShiftReconciliation;
}

export interface PosDiscardDraftsResponse {
  discarded_count: number;
}

export interface PosStore {
  id: number;
  name: string;
  code: string;
}

export interface PosSession {
  store: PosStore | null;
  register: CashRegister | null;
  shift: CashRegisterShift | null;
}

export interface PosFilters {
  store_id?: number;
  register_id?: number;
}

export type PosCartItem = SalesOrderLineItemForm;

export interface PosSellableUnit {
  key: string;
  variant: VariantSearchResult;
  saleUnitId: number | null;
  saleUnitName: string;
  conversionFactor: number;
  unitPrice: string;
}

export interface PosAddItemOptions {
  keepProductPickerOpen?: boolean;
}

export interface PosProductInfo {
  product_name: string;
  brand_name: string | null;
  unit_price: string;
  base_unit_name: string | null;
  sale_unit_name: string | null;
  conversion_factor: number;
  location_code?: string | null;
}

export type PosCustomer = CustomerOption;

export type PosDiscountType = "flat" | "percentage";

export type PosPaymentMode = "cash" | "qr" | "split";

export interface PosPaymentPayload {
  payment_mode: PosPaymentMode;
  collection_precision?: number;
  cash_received: string | null;
  cash_amount: string | null;
  qr_reference: string | null;
  qr_confirmed: boolean;
}
import type { CustomerOption, SalesOrderLineItemForm, VariantSearchResult } from "@/Types/sales-order-types";
