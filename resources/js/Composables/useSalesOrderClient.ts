import { useApi } from "@composables/useApi";
import { route } from "ziggy-js";
import type { CustomerDebtContext, SaleVariantSearchScope, SalesOrderHandoverPreview, VariantSearchResult } from "@/Types/sales-order-types";

export type CustomerDebtWarningContext = CustomerDebtContext | { channel: "administration"; store_id: number; sales_order_id: number };

export function useSalesOrderClient() {
  const { apiClient, loading } = useApi();

  /**
   * Search product variants by name/identifier.
   * Returns enriched data including stock, price, brand, and sale units for AutoComplete suggestions.
   * When `storeId` is provided, stock is scoped to that store's active batches only.
   * When `withThumbnail` is enabled, each result also carries a `thumbnail_url`.
   */
  const searchVariantsApi = async (
    filter: string,
    storeId?: number | null,
    signal?: AbortSignal,
    options: { withThumbnail?: boolean; withLocation?: boolean } = {},
  ) => {
    if (!filter || filter.length < 2) return { data: [] };
    return await apiClient.get<{ data: VariantSearchResult<number>[] }>(route("api.v1.variants.search"), {
      signal,
      params: {
        filter,
        includes: ["saleUnits", ...(options.withThumbnail ? ["thumbnail"] : []), ...(options.withLocation ? ["location"] : [])].join(","),
        ...(storeId ? { store_id: storeId } : {}),
      },
    });
  };

  const searchSaleVariantsApi = (filter: string, scope: SaleVariantSearchScope, signal: AbortSignal) =>
    apiClient.get<{ data: VariantSearchResult<string>[] }>(route("api.v1.sales-orders.variants.search"), {
      signal,
      params: { filter, ...scope, includes: "thumbnail,location" },
    });

  /**
   * Fetch full variant details including sale units and pricing.
   * Used after a variant is selected from search results.
   */
  const fetchVariantDetailsApi = async (variantId: number) => {
    return await apiClient.get(route("api.v1.variants.search"), {
      params: {
        filter: String(variantId),
        filter_by: "id",
        per_page: 1,
        includes: "saleUnits",
      },
    });
  };

  const generateHandoverPreviewApi = async (salesOrderId: number) => {
    return await apiClient.get<{ data: SalesOrderHandoverPreview }>(route("api.v1.sales-orders.handover-preview", salesOrderId));
  };

  const fetchCustomerDebtApi = (customerId: number, context: CustomerDebtWarningContext, signal: AbortSignal) =>
    apiClient.get<{ data: { outstanding_balance: string } }>(route("api.v1.sales-orders.customer-debt"), {
      signal,
      params: { customer_id: customerId, ...context },
    });

  return {
    loading,
    fetchCustomerDebtApi,
    searchVariantsApi,
    searchSaleVariantsApi,
    fetchVariantDetailsApi,
    generateHandoverPreviewApi,
  };
}
