import { router } from "@inertiajs/vue3";
import { route } from "ziggy-js";
import { useApi } from "@composables/useApi";
import type { CloseShiftPayload, ReviewedShiftClosing, ReviewShiftClosingPayload, ShiftClosureResult } from "@app-types/cash-register-types";

function isDecimalString(value: unknown): value is string {
  return typeof value === "string" && /^-?\d+(?:\.\d+)?$/.test(value);
}

function isClosureActor(value: unknown): value is ShiftClosureResult["user"] {
  if (value === null) return true;
  if (typeof value !== "object" || !value) return false;
  return "id" in value && typeof value.id === "number" && "full_name" in value && typeof value.full_name === "string";
}

function isClosureResult(value: unknown, id: number, exceptional: boolean): value is ShiftClosureResult {
  if (typeof value !== "object" || !value) return false;
  const result = value as Partial<ShiftClosureResult>;
  return result.id === id && result.status === (exceptional ? "forced_close" : "closed")
    && isClosureActor(result.user) && isClosureActor(result.closed_by)
    && typeof result.closed_at === "string" && !Number.isNaN(Date.parse(result.closed_at))
    && (result.business_date == null || (typeof result.business_date === "string" && /^\d{4}-\d{2}-\d{2}$/.test(result.business_date)))
    && (result.business_timezone == null || typeof result.business_timezone === "string")
    && (result.closure_timing === undefined || result.closure_timing === "on_time"
      || result.closure_timing === "late" || result.closure_timing === "unknown")
    && isDecimalString(result.exact?.closing_balance) && isDecimalString(result.exact?.expected_closing)
    && isDecimalString(result.exact?.difference) && typeof result.can_view_history === "boolean";
}

// eslint-disable-next-line @typescript-eslint/no-explicit-any
type InertiaData = any;

export function useCashRegisterClient() {
  // ── Register mutations ──

  const storeRegister = (values: InertiaData) => {
    return router.post(route("cash-registers.store"), values, { preserveScroll: true });
  };

  const updateRegister = (id: number, values: InertiaData) => {
    return router.put(route("cash-registers.update", id), values, { preserveScroll: true });
  };

  const deleteRegister = (id: number) => {
    return router.delete(route("cash-registers.destroy", id), { preserveScroll: true });
  };

  // ── Shift mutations ──

  const { apiClient } = useApi();

  async function reviewClosing(id: number, payload: ReviewShiftClosingPayload): Promise<ReviewedShiftClosing> {
    const { data } = await apiClient.post<{ data: ReviewedShiftClosing }>(route("shifts.closing-summary", id), payload);
    return data.data;
  }

  async function discardClosingDrafts(id: number, saleIds: number[], reason: string | undefined): Promise<{ discarded_count: number }> {
    const { data } = await apiClient.patch<{ discarded_count: number }>(
      route("shifts.drafts.discard", id),
      { sale_ids: saleIds, reason },
      { headers: { Accept: "application/json" } },
    );
    return data;
  }

  const openShift = (values: InertiaData) => {
    return router.post(route("shifts.open"), values, { preserveScroll: true });
  };

  async function closeShift(id: number, payload: CloseShiftPayload, exceptional: boolean): Promise<ShiftClosureResult | null> {
    const { data } = await apiClient.patch<{ data: unknown }>(
      route(exceptional ? "shifts.force-close" : "shifts.close", id),
      payload,
      { headers: { Accept: "application/json", Prefer: "return=representation" } },
    );
    const result = data?.data;
    return isClosureResult(result, id, exceptional) ? result : null;
  }

  const addMovement = (shiftId: number, values: InertiaData) => {
    return router.post(route("shifts.movements.store", shiftId), values, { preserveScroll: true });
  };

  return {
    storeRegister,
    updateRegister,
    deleteRegister,
    openShift,
    reviewClosing,
    discardClosingDrafts,
    closeShift,
    addMovement,
  };
}
