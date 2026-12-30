import { usePage } from "@inertiajs/vue3";
import { useAuth } from "@composables/useAuth";
import { computed } from "vue";
import { route } from "ziggy-js";

export type CustomerListRoute = "customers" | "pos.customers.index";

const sortKeys = new Set([
  "first_name", "last_name", "email", "phone", "tax_id", "tax_id_name", "status", "created_at", "updated_at",
]);

function appliedListQuery(params: URLSearchParams): Record<string, string> {
  function scalar(key: string): string | undefined {
    const values = params.getAll(key);
    let hasArrayValues = false;
    params.forEach((_value, param) => { if (param.startsWith(`${key}[`)) hasArrayValues = true; });
    return values.length === 1 && !hasArrayValues ? values[0] : undefined;
  }

  // The marker carries optional list context, not authority to choose a destination.
  if (scalar("from_customer_list") !== "1") return {};

  const query: Record<string, string> = {};
  const filter = scalar("filter");
  if (filter !== undefined && !/\p{Cc}/u.test(filter)) query.filter = filter;

  const status = scalar("status");
  if (status === "all" || status === "active" || status === "inactive") query.status = status;

  const sort = scalar("order_by");
  if (sort && sortKeys.has(sort)) query.order_by = sort;

  const direction = scalar("order_direction");
  if (direction === "asc" || direction === "desc") query.order_direction = direction;

  const perPage = scalar("per_page");
  const positiveInteger = (value: string | undefined): value is string =>
    value !== undefined && /^[1-9]\d*$/.test(value) && Number.isSafeInteger(Number(value));
  if (positiveInteger(perPage)) query.per_page = perPage;

  const page = scalar("page");
  if (positiveInteger(page)) query.page = page;

  return query;
}

export function useCustomerListReturn(listRoute: CustomerListRoute) {
  const page = usePage();
  const { can } = useAuth();
  const listUrl = computed(() => {
    if (!can("customer.view") || (listRoute === "pos.customers.index" && !can("pos.access"))) return undefined;
    return route(listRoute);
  });
  const backUrl = computed(() => {
    if (!listUrl.value) return undefined;
    const query = appliedListQuery(new URL(page.url, listUrl.value).searchParams);
    return route(listRoute, { _query: query });
  });

  return { backUrl, listUrl };
}
