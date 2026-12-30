import type { QrClosureAttestation, QrClosureSubmission, ReviewedShiftClosing, ReviewShiftClosingPayload, ShiftClosureContext } from "@/Types/cash-register-types";
import type { CustomerOption, SalesOrderLineItemForm, VariantSearchResult } from "@/Types/sales-order-types";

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

export interface CashRegisterShift extends Partial<ShiftClosureContext> {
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
  closed_by?: CashRegisterShift["user"];
  user?: {
    id: number;
    full_name: string;
  } | null;
}

export interface ClosedShiftReconciliation extends Omit<ReviewedShiftClosing, "review_token" | "qr_receipts" | "discardable_draft_ids" | "draft_discard_requires_reason" | keyof ShiftClosureContext> {
  qr_review?: QrClosureAttestation;
  counted_cash: number;
  difference: number;
}

export interface PosCloseShiftPayload extends ReviewShiftClosingPayload {
  qr_review?: QrClosureSubmission;
  review_token: string;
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
  qr_amount?: string;
  cash_reference?: string;
  cash_proof?: File;
  qr_proof?: File;
}
