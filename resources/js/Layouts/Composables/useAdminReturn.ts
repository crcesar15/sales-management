import { router, usePage } from "@inertiajs/vue3";
import { computed, onMounted, onUnmounted, shallowRef } from "vue";
import { route } from "ziggy-js";
import { useAuth } from "@/Composables/useAuth";
import { goBack } from "@/Composables/goBack";
import type { BatchResponse } from "@app-types/batch-types";
import type { PurchaseOrderResponse } from "@app-types/purchase-order-types";
import type { ReceptionOrderResponse } from "@app-types/reception-order-types";
import type { VariantLocationStore } from "@app-types/inventory-variant-types";
import type { SalesOrderResponse, StoreOption } from "@app-types/sales-order-types";

const users = { component: "Users/Index", name: "users", permission: "user.view" };
const roles = { component: "Roles/Index", name: "roles", permission: "role.view" };
const rolePages = { create: "Roles/Create/Index", edit: "Roles/Edit/Index" };
const stores = { component: "Stores/Index", name: "stores", permission: "store.view" };
const storePages = { create: "Stores/Create/Index", edit: "Stores/Edit/Index" };
const products = { component: "Products/Index", name: "products", permission: "product.manage" };
const inventory = { component: "Inventory/Index", name: "inventory.variants", permission: "inventory.view" };
const purchases = { component: "PurchaseOrders/Index", name: "purchase-orders", permission: "purchase_order.view" };
const purchaseDetail = "PurchaseOrders/Show/Index";
const receptions = { component: "ReceptionOrders/Index", name: "reception-orders", permission: "reception_order.view" };
const receptionPages = { create: "ReceptionOrders/Create/Index", edit: "ReceptionOrders/Edit/Index", show: "ReceptionOrders/Show/Index" };
const sales = { component: "SalesOrders/Index", name: "sales-orders", permission: "sales.view" };
const salesPages = { create: "SalesOrders/Create/Index", edit: "SalesOrders/Edit/Index", show: "SalesOrders/Show/Index" };

const listByPage: Record<string, typeof products> = {
  "Users/Create/Index": users,
  "Users/Edit/Index": users,
  [rolePages.create]: roles,
  [rolePages.edit]: roles,
  [storePages.create]: stores,
  [storePages.edit]: stores,
  "Products/Create/Index": products,
  "Products/Edit/Index": products,
  "Inventory/Show/Index": inventory,
  "PurchaseOrders/Create/Index": purchases,
  "PurchaseOrders/Edit/Index": purchases,
  [purchaseDetail]: purchases,
  [receptionPages.create]: receptions,
  [receptionPages.edit]: receptions,
  [receptionPages.show]: receptions,
  [salesPages.create]: sales,
  [salesPages.edit]: sales,
  [salesPages.show]: sales,
};

// Existing contextual links into the pilots, including links from nested components.
const origins: Record<string, { permission?: string; destinations: string[] }> = {
  "Dashboard/Index": { destinations: ["Inventory/Alerts/Index", "Inventory/Show/Index"] },
  [users.component]: { permission: users.permission, destinations: ["Users/Create/Index", "Users/Edit/Index"] },
  [roles.component]: { permission: roles.permission, destinations: [rolePages.create, rolePages.edit] },
  [stores.component]: { permission: stores.permission, destinations: [storePages.create, storePages.edit] },
  [products.component]: { permission: products.permission, destinations: ["Products/Create/Index", "Products/Edit/Index", "Inventory/Show/Index"] },
  "Products/Edit/Index": { permission: products.permission, destinations: ["Inventory/Show/Index"] },
  [inventory.component]: { permission: inventory.permission, destinations: ["Inventory/Show/Index"] },
  "Inventory/Alerts/Index": { permission: "stock_alert.view", destinations: ["Inventory/Show/Index"] },
  "Inventory/Show/Index": { permission: inventory.permission, destinations: ["Inventory/Show/Index", "Products/Edit/Index", "PurchaseOrders/Show/Index"] },
  [purchases.component]: { permission: purchases.permission, destinations: ["PurchaseOrders/Create/Index", "PurchaseOrders/Edit/Index", "PurchaseOrders/Show/Index"] },
  [purchaseDetail]: { permission: purchases.permission, destinations: ["PurchaseOrders/Edit/Index", receptionPages.create, receptionPages.show] },
  "Batches/Show/Index": { permission: "batch.view", destinations: ["Inventory/Show/Index"] },
  [receptions.component]: { permission: receptions.permission, destinations: ["PurchaseOrders/Show/Index", receptionPages.create, receptionPages.edit, receptionPages.show] },
  [receptionPages.show]: { permission: receptions.permission, destinations: ["PurchaseOrders/Show/Index", receptionPages.edit] },
  [receptionPages.edit]: { permission: "reception_order.edit", destinations: ["PurchaseOrders/Show/Index"] },
  [sales.component]: { permission: sales.permission, destinations: [salesPages.create, salesPages.edit, salesPages.show] },
};

interface ReturnOrigin {
  component: string;
  userId: number;
  storeId: number | null;
  purchaseId?: number;
  destinationPath: string;
  destinationHash: string;
  salesDestinationUrl?: string;
}

const rememberKey = "admin.contextual-return";
const navigationRevision = shallowRef(0);

function pageUrl(url: string | URL): URL {
  return new URL(url, window.location.origin);
}

function normalizedVisitUrl(url: string | URL): string {
  const normalized = pageUrl(url);
  normalized.searchParams.sort();
  return normalized.href;
}

type ReturnDestination = Pick<ReturnType<typeof usePage>, "component" | "url" | "props">;

function salesOriginStore(params: URLSearchParams, appliedFilters: unknown): number | null | undefined {
  const filters = appliedFilters as { store_id?: unknown; report_period?: unknown } | undefined;
  const stores = params.getAll("store_id");
  const periods = params.getAll("report_period");
  let hasArrayScope = false;
  params.forEach((_value, key) => {
    if (key.startsWith("store_id[") || key.startsWith("report_period[")) hasArrayScope = true;
  });
  if (hasArrayScope || stores.length > 1 || periods.length > 1) return undefined;

  const rawStore = stores[0];
  const urlStore = rawStore === undefined ? null : Number(rawStore);
  if (rawStore !== undefined && (!/^[1-9]\d*$/.test(rawStore) || !Number.isSafeInteger(urlStore))) return undefined;

  const period = periods[0];
  const appliedStore = filters?.store_id;
  if (period !== undefined) {
    // The server projects the effective store for the opaque dashboard selection.
    if (!period.trim() || filters?.report_period !== period ||
      (appliedStore !== null && (typeof appliedStore !== "number" || !Number.isSafeInteger(appliedStore) || appliedStore <= 0)) ||
      (urlStore !== null && urlStore !== appliedStore)) return undefined;
    return appliedStore;
  }

  if (filters?.report_period !== undefined) return undefined;
  if (urlStore !== null) return urlStore === appliedStore ? urlStore : undefined;
  return appliedStore == null ? null : undefined;
}

function hasSalesReturnScope(
  destination: ReturnDestination,
  storeId: number | null,
  can: (permission: string) => boolean,
): boolean {
  const path = pageUrl(destination.url).pathname;
  if (destination.component === salesPages.create) {
    const stores = destination.props.stores as StoreOption[] | undefined;
    return can("sales.create") && path === pageUrl(route("sales-orders.create")).pathname &&
      (storeId === null || (Array.isArray(stores) && stores.some((store) => store?.id === storeId)));
  }
  if (destination.component === salesPages.edit) {
    const order = destination.props.order as SalesOrderResponse | undefined;
    return can("sales.manage") && !!order && Number.isSafeInteger(order.id) && order.id > 0 &&
      path === pageUrl(route("sales-orders.edit", order.id)).pathname &&
      (storeId === null || order.store_id === storeId);
  }
  if (destination.component === salesPages.show) {
    // Show's current server-authorized record attests its own store, not the origin's scope.
    const order = destination.props.order as SalesOrderResponse | undefined;
    return can(sales.permission) && !!order && Number.isSafeInteger(order.id) && order.id > 0 &&
      path === pageUrl(route("sales-orders.show", order.id)).pathname &&
      Number.isSafeInteger(order.store_id) && order.store_id > 0 && (storeId === null || order.store_id === storeId);
  }
  return false;
}

function matchesSalesVisit(requested: URL, destination: ReturnDestination): boolean {
  if (normalizedVisitUrl(requested) === normalizedVisitUrl(destination.url)) return true;
  if (destination.component !== salesPages.edit) return false;

  // The list opens Show; the server may redirect to Edit for this same sale.
  const order = destination.props.order as SalesOrderResponse | undefined;
  if (!order) return false;
  const showUrl = pageUrl(destination.url);
  showUrl.pathname = pageUrl(route("sales-orders.show", order.id)).pathname;
  return normalizedVisitUrl(requested) === normalizedVisitUrl(showUrl);
}

export function trackAdminReturn(): void {
  const page = usePage();
  const { user, can } = useAuth();
  let pending: {
    from: string;
    to: URL;
    userId: number;
    storeId: number | null;
    purchaseHistory?: Pick<PurchaseOrderResponse, "id" | "reception_orders">;
  } | undefined;
  let visitId: string | undefined;
  let stop: (() => void)[] = [];
  const updateNavigation = () => { navigationRevision.value++; };

  onMounted(() => {
    window.addEventListener("hashchange", updateNavigation);
    stop = [
      router.on("before", ({ detail: { visit } }) => {
        // Ignore background requests and retain the original URL if Inertia follows a redirect with this ID.
        if (visit.async || visit.id === visitId) return;
        visitId = visit.id;
        pending = undefined;

        const from = pageUrl(page.url);
        if (!user.value || !origins[page.component] || visit.method !== "get" || visit.replace ||
          visit.preserveUrl || visit.url.origin !== window.location.origin ||
          visit.url.href === from.href || from.href !== window.location.href) return;

        const batchOrigin = page.component === "Batches/Show/Index";
        const reception = page.component === receptionPages.show ? page.props.receptionOrder as ReceptionOrderResponse | undefined : undefined;
        const editingFromReception = reception && visit.url.pathname === pageUrl(route("reception-orders.edit", reception.id)).pathname;
        const queryStore = from.searchParams.get("store_id");
        const fromSales = page.component === sales.component;
        if (fromSales && (!can(sales.permission) || from.pathname !== pageUrl(route(sales.name)).pathname)) return;
        const storeId = fromSales
          ? salesOriginStore(from.searchParams, page.props.filters)
          : batchOrigin
            ? (page.props.batch as BatchResponse | undefined)?.store?.id
            : editingFromReception
              ? reception.store_id
              : queryStore ? Number(queryStore) : null;
        if (batchOrigin || editingFromReception || storeId !== null) {
          if (typeof storeId !== "number" || !Number.isSafeInteger(storeId) || storeId <= 0) return;
        }
        const purchase = page.component === purchaseDetail ? page.props.purchaseOrder as PurchaseOrderResponse | undefined : undefined;
        const purchaseHistory = purchase?.can_view_reception_history && can(purchases.permission) && can(receptions.permission) &&
          from.pathname === pageUrl(route("purchase-orders.show", purchase.id)).pathname ? purchase : undefined;
        pending = { from: page.component, to: visit.url, userId: user.value.id, storeId, purchaseHistory };
      }),
      router.on("navigate", ({ detail: { page: destination, type, visitId: committedId } }) => {
        const attempt = pending;
        pending = undefined;

        // Only a committed push for the requested URL can establish an origin.
        if (type === "visit" && attempt && visitId === committedId && origins[attempt.from].destinations.includes(destination.component)) {
          const fromSales = attempt.from === sales.component;
          const sameVisit = fromSales
            ? attempt.userId === user.value?.id && can(sales.permission) && hasSalesReturnScope(destination, attempt.storeId, can) &&
              matchesSalesVisit(attempt.to, destination)
            : normalizedVisitUrl(attempt.to) === normalizedVisitUrl(destination.url);
          if (!sameVisit) {
            updateNavigation();
            return;
          }
          const fromPurchaseHistory = attempt.from === purchaseDetail && destination.component === receptionPages.show;
          const reception = fromPurchaseHistory ? destination.props.receptionOrder as ReceptionOrderResponse | undefined : undefined;
          const history = attempt.purchaseHistory;
          const purchaseId = reception && history && history.id === reception.purchase_order_id &&
            history.reception_orders?.some((entry) => entry.id === reception.id) ? history.id : undefined;
          if (!fromPurchaseHistory || purchaseId !== undefined) {
            const target = fromSales ? pageUrl(destination.url) : attempt.to;
            router.remember({
              component: attempt.from,
              userId: attempt.userId,
              storeId: attempt.storeId,
              ...(purchaseId !== undefined ? { purchaseId } : {}),
              destinationPath: target.pathname,
              destinationHash: target.hash,
              ...(fromSales ? { salesDestinationUrl: normalizedVisitUrl(target) } : {}),
            } satisfies ReturnOrigin, rememberKey);
          }
        }
        updateNavigation();
      }),
    ];
  });

  onUnmounted(() => {
    window.removeEventListener("hashchange", updateNavigation);
    stop.forEach((unsubscribe) => unsubscribe());
  });
}

export function useAdminReturn() {
  const page = usePage();
  const { user, can } = useAuth();

  const origin = computed(() => {
    // remember() writes Inertia's history entry, not the Vue adapter's reactive page.
    void navigationRevision.value;
    const remembered = router.restore<ReturnOrigin>(rememberKey);
    if (!remembered || remembered.userId !== user.value?.id || remembered.destinationPath !== pageUrl(page.url).pathname ||
      remembered.destinationHash !== window.location.hash) return undefined;
    const source = origins[remembered.component];
    if (!source?.destinations.includes(page.component) || (source.permission && !can(source.permission))) return undefined;

    if (remembered.component === sales.component) {
      return remembered.salesDestinationUrl === normalizedVisitUrl(page.url) &&
        remembered.salesDestinationUrl === normalizedVisitUrl(window.location.href) &&
        hasSalesReturnScope(page, remembered.storeId, can) ? remembered : undefined;
    }

    const reception = page.component === receptionPages.show || page.component === receptionPages.edit
      ? page.props.receptionOrder as ReceptionOrderResponse | undefined : undefined;
    if (remembered.component === purchaseDetail && page.component === receptionPages.show &&
      (!can(receptions.permission) || remembered.purchaseId === undefined || reception?.purchase_order_id !== remembered.purchaseId)) return undefined;

    if (remembered.storeId !== null) {
      // Only these destination props are known to be scoped by the server.
      const locations = page.props.locationStores as VariantLocationStore[] | undefined;
      const stores = page.props.stores as { id: number }[] | undefined;
      if (page.component === receptionPages.show || page.component === receptionPages.edit) {
        // The current scoped record attests its own store, not another store from history.
        if (reception?.store_id !== remembered.storeId) return undefined;
      } else if (page.component === receptionPages.create && remembered.component === receptions.component) {
        // Create's server-provided destinations are current, active assignments.
        if (!Array.isArray(stores) || !stores.some((store) => store?.id === remembered.storeId)) return undefined;
      } else {
        const permitted = page.component === "Inventory/Show/Index"
          ? Array.isArray(locations) && locations.some((store) => store?.store_id === remembered.storeId)
          : page.component === "Inventory/Alerts/Index" &&
            Array.isArray(stores) && stores.some((store) => store?.id === remembered.storeId);
        if (!permitted) return undefined;
      }
    }
    return remembered;
  });

  const canGoBack = computed(() => origin.value !== undefined);
  const listUrl = computed(() => {
    const list = page.component === "Inventory/Show/Index" && !can(inventory.permission) ? products : listByPage[page.component];
    return list && user.value && can(list.permission) && list.component !== origin.value?.component ? route(list.name) : undefined;
  });

  function returnToOrigin(mayLeave?: () => boolean) {
    if (origin.value && origin.value.destinationHash === window.location.hash && (!mayLeave || mayLeave())) goBack();
  }

  function viewList() {
    // Inertia's normal visit goes through the current page's existing before guard.
    if (listUrl.value) router.visit(listUrl.value);
  }

  return { canGoBack, listUrl, returnToOrigin, viewList };
}
