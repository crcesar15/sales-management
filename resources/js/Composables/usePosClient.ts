import { useApi } from "@composables/useApi";
import { route } from "ziggy-js";
import type {
  CashRegister,
  PosCloseShiftPayload,
  PosCloseShiftResponse,
  PosDiscardDraftsResponse,
  PosMovementPayload,
  PosSession,
} from "@/Types/pos";
import type { ReviewedShiftClosing, ReviewShiftClosingPayload } from "@app-types/cash-register-types";
import { PosError, PosPermissionError, PosNetworkError } from "@/Types/pos";
import type { SalesOrderHandoverPreview } from "@/Types/sales-order-types";
import { router } from "@inertiajs/vue3";
import axios from "axios";

export function usePosClient() {
  const { apiClient, loading } = useApi();

  async function getSession(): Promise<PosSession> {
    try {
      const { data } = await apiClient.get<PosSession>(route("api.v1.pos.session"));
      return data;
    } catch (error) {
      handleApiError(error);
      throw error;
    }
  }

  async function getRegisters(storeId?: number): Promise<CashRegister[]> {
    try {
      const { data } = await apiClient.get<{ data: CashRegister[] }>(route("api.v1.pos.registers"), {
        params: { store_id: storeId },
      });
      return data.data;
    } catch (error) {
      handleApiError(error);
      throw error;
    }
  }

  async function openShift(registerId: number, openingBalance: string, openingNotes?: string | null): Promise<PosSession> {
    try {
      const { data } = await apiClient.post<PosSession>(route("api.v1.pos.session.shift.open"), {
        register_id: registerId,
        opening_balance: openingBalance,
        opening_notes: openingNotes,
      });
      return data;
    } catch (error) {
      handleApiError(error);
      throw error;
    }
  }

  async function reviewClosing(payload: ReviewShiftClosingPayload & { shift_id: number }): Promise<ReviewedShiftClosing> {
    try {
      const { data } = await apiClient.post<{ data: ReviewedShiftClosing }>(route("api.v1.pos.session.shift.closing-summary"), payload);
      return data.data;
    } catch (error) {
      handleApiError(error);
      throw error;
    }
  }

  async function closeShift(payload: PosCloseShiftPayload): Promise<PosCloseShiftResponse> {
    try {
      const { data } = await apiClient.patch<PosCloseShiftResponse>(route("api.v1.pos.session.shift.close"), payload);
      return data;
    } catch (error) {
      handleApiError(error);
      throw error;
    }
  }

  async function discardCurrentShiftDrafts(saleIds?: number[]): Promise<PosDiscardDraftsResponse> {
    try {
      const { data } = await apiClient.delete<PosDiscardDraftsResponse>(route("api.v1.pos.session.shift.drafts.discard"), {
        data: saleIds === undefined ? undefined : { sale_ids: saleIds },
      });
      return data;
    } catch (error) {
      handleApiError(error);
      throw error;
    }
  }

  async function addMovement(payload: PosMovementPayload): Promise<PosSession> {
    try {
      const { data } = await apiClient.post<PosSession>(route("api.v1.pos.session.shift.movements.store"), payload);
      return data;
    } catch (error) {
      handleApiError(error);
      throw error;
    }
  }

  async function generateHandoverPreview(salesOrderId: number): Promise<SalesOrderHandoverPreview> {
    try {
      const { data } = await apiClient.post<{ data: SalesOrderHandoverPreview }>(route("api.v1.pos.sales.handover-preview", salesOrderId));
      return data.data;
    } catch (error) {
      handleApiError(error);
      throw error;
    }
  }

  return {
    loading,
    getSession,
    getRegisters,
    openShift,
    reviewClosing,
    closeShift,
    discardCurrentShiftDrafts,
    addMovement,
    generateHandoverPreview,
  };
}

export function getPosRequestError(error: unknown): { fields: Record<string, string>; message?: string } {
  if (axios.isAxiosError<{ message?: string; errors?: Record<string, string | string[]> }>(error)) {
    const response = error.response?.data;
    return {
      message: response?.message,
      fields: Object.fromEntries(Object.entries(response?.errors ?? {}).flatMap(([key, value]) => {
        const first = Array.isArray(value) ? value[0] : value;
        return first ? [[key, first]] : [];
      })),
    };
  }

  return { fields: {}, message: error instanceof Error ? error.message : undefined };
}

function handleApiError(error: unknown): void {
  if (axios.isAxiosError(error)) {
    const status = error.response?.status;

    if (status === 401) {
      // Session expired — redirect to login
      router.visit(route("login"));
      throw new PosError("Session expired", "UNAUTHORIZED");
    }

    if (status === 403) {
      throw new PosPermissionError((error.response?.data as { message?: string })?.message || "You do not have permission for this action");
    }

    if (status === 422) {
      // Validation errors — let the caller handle field-level errors
      throw error;
    }

    if (status && status >= 500) {
      throw new PosNetworkError("Something went wrong. Please try again.");
    }
  }

  // Network error or timeout
  throw new PosNetworkError("Unable to connect. Please check your network connection.");
}
