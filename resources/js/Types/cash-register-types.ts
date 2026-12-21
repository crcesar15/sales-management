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
  current_shift: CashRegisterShiftResponse | null;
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
  has_open_shift: boolean;
}

// ── Cash Register Shift ──

interface CashRegisterShift {
  cash_register_id: number;
  user_id: number;
  status: CashRegisterShiftStatus;
  opening_balance: number;
  closing_balance: number | null;
  expected_closing: number | null;
  difference: number | null;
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

interface CashRegisterShiftResponse extends CashRegisterShift {
  id: number;
  cash_register: { id: number; name: string; code: string };
  user: { id: number; full_name: string };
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
  amount: number;
  reason: string;
}

interface CashRegisterMovementResponse extends CashRegisterMovement {
  id: number;
  user: { id: number; full_name: string };
  created_at: string | null;
  updated_at: string | null;
}

// ── Payloads ──

interface OpenShiftPayload {
  cash_register_id: number;
  opening_balance: string;
  opening_notes?: string | null;
}

interface CloseShiftPayload {
  closing_balance: string;
  closing_notes?: string | null;
  discrepancy_reason?: string | null;
}

interface ShiftReconciliation {
  opening_balance: number;
  cash_sales: number;
  cash_sales_count: number;
  cash_in: number;
  cash_out: number;
  expected_closing: number;
  has_missing_receipt_evidence: boolean;
  exact: {
    opening_balance: string;
    cash_sales: string;
    cash_in: string;
    cash_out: string;
    expected_closing: string;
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
