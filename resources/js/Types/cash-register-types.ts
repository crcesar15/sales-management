// Cash Register Types — Admin management (separate from POS session types in pos.ts)

export type CashRegisterStatus = "active" | "inactive";
export type CashRegisterShiftStatus = "open" | "closed" | "forced_close";
export type CashMovementType = "cash_in" | "cash_out";

// ── Cash Register ──

interface CashRegister {
  store_id: number;
  name: string;
  code: string;
  status: CashRegisterStatus;
  is_default: boolean;
}

interface CashRegisterResponse extends CashRegister {
  id: number;
  store: { id: number; name: string; code: string };
  current_shift: { status: "open" } | null;
  created_at: string | null;
  updated_at: string | null;
}

interface CashRegisterListResponse {
  data: CashRegisterResponse[];
  meta: {
    current_page: number;
    last_page: number;
    per_page: number;
    total: number;
  };
}

interface CashRegisterFilters {
  filter?: string | null;
  status?: string;
  store_id?: number | null;
  order_by?: string;
  order_direction?: string;
  per_page?: number;
  page?: number;
}

interface RegisterOption {
  id: number;
  name: string;
  code: string;
  store: { id: number; name: string };
}

// ── Cash Register Shift ──

interface ShiftUser {
  id: number;
  full_name: string;
}

interface CashRegisterShift {
  cash_register_id: number;
  user_id: number;
  status: CashRegisterShiftStatus;
  opening_balance: string;
  opening_precision?: number | null;
  closing_balance: string | null;
  expected_closing: string | null;
  difference: string | null;
  opened_at: string | null;
  closed_at: string | null;
  opening_notes: string | null;
  closing_notes: string | null;
  discrepancy_reason: string | null;
  exact: {
    opening_balance: string;
    closing_balance: string | null;
    expected_closing: string | null;
    difference: string | null;
  };
}

export interface ShiftClosureContext {
  business_date: string | null;
  business_timezone: string | null;
  closure_timing: "on_time" | "late" | "unknown";
}

interface CashRegisterShiftResponse extends CashRegisterShift, Partial<ShiftClosureContext> {
  id: number;
  cash_register: { id: number; name: string; code: string };
  user?: ShiftUser | null;
  closed_by?: ShiftUser | null;
  movements: CashRegisterMovementResponse[];
  created_at: string | null;
  updated_at: string | null;
}

interface ShiftListResponse {
  data: CashRegisterShiftResponse[];
  meta: {
    current_page: number;
    last_page: number;
    per_page: number;
    total: number;
  };
}

interface ShiftFilters {
  store_id?: number | null;
  date_basis?: "opened" | "closed";
  report_to?: string | null;
  report_period?: string;
  cash_register_id?: number | null;
  user_id?: number | null;
  status?: string;
  date_from?: string | null;
  date_to?: string | null;
  per_page?: number;
  page?: number;
}

// ── Cash Register Movement ──

interface CashRegisterMovement {
  cash_register_shift_id: number;
  user_id: number;
  type: CashMovementType;
  amount: string;
  reason: string;
}

interface CashRegisterMovementResponse extends CashRegisterMovement {
  id: number;
  user?: ShiftUser | null;
  monetary_precision?: number | null;
  created_at: string | null;
  updated_at: string | null;
}

export interface ShiftCancellationCashOutflow {
  id: number;
  sale_id: number;
  amount: string;
  registered_by: string | null;
  recorded_at: string;
}

export interface ShiftCorrection {
  id: number;
  movement_id: number | null;
  previous_id: number | null;
  action: "replace" | "annul";
  amount: string | null;
  type: CashMovementType | null;
  reason: string;
  mode: "open" | "historical";
  actor?: ShiftUser | null;
  created_at: string | null;
  original_precision: number | null;
  precision_evidence: string | null;
}

export interface ShiftComparison {
  expected_closing: string;
  difference: string;
}

// ── Payloads ──

interface OpenShiftPayload {
  cash_register_id: number;
  opening_balance: string;
  opening_notes?: string | null;
}

export interface ReviewShiftClosingPayload {
  closing_balance: string;
  exceptional: boolean;
}

export interface QrClosureReceipt {
  receipt_id: number;
  received_amount: string;
}

export interface QrClosureSubmission {
  attested: true;
  pending: { receipt_id: number; reason: string }[];
  confirmed_total?: string;
}

export interface QrClosureAttestation extends Omit<QrClosureSubmission, "confirmed_total"> {
  aggregate?: { expected_total: string; confirmed_total: string; difference: string };
}

interface CloseShiftPayload {
  qr_review?: QrClosureSubmission;
  review_token: string;
  closing_balance: string;
  closing_notes?: string | null;
  discrepancy_reason?: string | null;
}

interface ShiftReconciliation {
  open_drafts_count: number;
  has_frozen_breakdown?: boolean;
  qr_review?: QrClosureAttestation;
  opening_balance: number;
  cash_sales: number;
  cash_sales_count: number;
  cash_in: number;
  cash_out: number;
  expected_closing?: number;
  has_missing_receipt_evidence: boolean;
  exact: {
    opening_balance: string;
    cash_sales: string;
    cash_in: string;
    cash_out: string;
    expected_closing?: string;
  };
}

export interface ShiftClosureResult extends Partial<ShiftClosureContext> {
  id: number;
  status: "closed" | "forced_close";
  user: ShiftUser | null;
  closed_by: ShiftUser | null;
  closed_at: string;
  exact: {
    closing_balance: string;
    expected_closing: string;
    difference: string;
  };
  can_view_history: boolean;
  qr_review?: QrClosureAttestation;
}

export interface ReviewedShiftClosing extends Omit<ShiftReconciliation, "qr_review">, ShiftClosureContext {
  qr_receipts?: QrClosureReceipt[];
  review_token: string;
  discardable_draft_ids?: number[];
  draft_discard_requires_reason?: boolean;
  exact: ShiftReconciliation["exact"] & {
    expected_closing: string;
    closing_balance: string;
    difference: string;
  };
}

interface MovementPayload {
  type: CashMovementType;
  amount: string;
  reason: string;
}

export {
  type CashRegister,
  type CashRegisterResponse,
  type CashRegisterListResponse,
  type CashRegisterFilters,
  type RegisterOption,
  type CashRegisterShift,
  type CashRegisterShiftResponse,
  type ShiftListResponse,
  type ShiftFilters,
  type CashRegisterMovement,
  type CashRegisterMovementResponse,
  type OpenShiftPayload,
  type CloseShiftPayload,
  type MovementPayload,
  type ShiftReconciliation,
};
