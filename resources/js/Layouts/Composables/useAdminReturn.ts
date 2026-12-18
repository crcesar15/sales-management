import { router, usePage } from "@inertiajs/vue3";
import { computed, onMounted, onUnmounted, shallowRef } from "vue";
import { route } from "ziggy-js";
import { useAuth } from "@/Composables/useAuth";
import { goBack } from "@/Composables/goBack";
import type { BatchResponse } from "@app-types/batch-types";
import type { VariantLocationStore } from "@app-types/inventory-variant-types";

const products = { component: "Products/Index", name: "products", permission: "product.view" };
const inventory = { component: "Inventory/Index", name: "inventory.variants", permission: "inventory.view" };
const purchases = { component: "PurchaseOrders/Index", name: "purchase-orders", permission: "purchase_order.view" };

const listByPage: Record<string, typeof products> = {
  "Products/Create/Index": products,
  "Products/Edit/Index": products,
  "Inventory/Show/Index": inventory,
  "PurchaseOrders/Create/Index": purchases,
  "PurchaseOrders/Edit/Index": purchases,
  "PurchaseOrders/Show/Index": purchases,
};

// Existing contextual links into the pilots, including links from nested components.
const origins: Record<string, { permission?: string; destinations: string[] }> = {
  "Dashboard/Index": { destinations: ["Inventory/Alerts/Index", "Inventory/Show/Index"] },
  [products.component]: { permission: products.permission, destinations: ["Products/Create/Index", "Products/Edit/Index"] },
  [inventory.component]: { permission: inventory.permission, destinations: ["Inventory/Show/Index"] },
  "Inventory/Alerts/Index": { permission: "stock_alert.view", destinations: ["Inventory/Show/Index"] },
  "Inventory/Show/Index": { permission: inventory.permission, destinations: ["Inventory/Show/Index", "Products/Edit/Index", "PurchaseOrders/Show/Index"] },
  [purchases.component]: { permission: purchases.permission, destinations: ["PurchaseOrders/Create/Index", "PurchaseOrders/Edit/Index", "PurchaseOrders/Show/Index"] },
  "PurchaseOrders/Show/Index": { permission: purchases.permission, destinations: ["PurchaseOrders/Edit/Index"] },
  "Batches/Show/Index": { permission: "batch.view", destinations: ["Inventory/Show/Index"] },
  "ReceptionOrders/Index": { permission: "reception_order.view", destinations: ["PurchaseOrders/Show/Index"] },
  "ReceptionOrders/Show/Index": { permission: "reception_order.view", destinations: ["PurchaseOrders/Show/Index"] },
  "ReceptionOrders/Edit/Index": { permission: "reception_order.edit", destinations: ["PurchaseOrders/Show/Index"] },
};

interface ReturnOrigin {
  component: string;
  userId: number;
  storeId: number | null;
  destinationPath: string;
  destinationHash: string;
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

export function trackAdminReturn(): void {
  const page = usePage();
  const { user } = useAuth();
  let pending: { from: string; to: URL; userId: number; storeId: number | null } | undefined;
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
        const queryStore = from.searchParams.get("store_id");
        const storeId = batchOrigin
          ? (page.props.batch as BatchResponse | undefined)?.store?.id
          : queryStore ? Number(queryStore) : null;
        if (batchOrigin || storeId !== null) {
          if (typeof storeId !== "number" || !Number.isSafeInteger(storeId) || storeId <= 0) return;
        }
        pending = { from: page.component, to: visit.url, userId: user.value.id, storeId };
      }),
      router.on("navigate", ({ detail: { page: destination, type, visitId: committedId } }) => {
        const attempt = pending;
        pending = undefined;

        // Only a committed push for the requested URL can establish an origin.
        if (type === "visit" && attempt && visitId === committedId && normalizedVisitUrl(attempt.to) === normalizedVisitUrl(destination.url) &&
          origins[attempt.from].destinations.includes(destination.component)) {
          router.remember({
            component: attempt.from,
            userId: attempt.userId,
            storeId: attempt.storeId,
            destinationPath: attempt.to.pathname,
            destinationHash: attempt.to.hash,
          } satisfies ReturnOrigin, rememberKey);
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

    if (remembered.storeId !== null) {
      // Only these destination props are known to be scoped by the server.
      const locations = page.props.locationStores as VariantLocationStore[] | undefined;
      const alertStores = page.props.stores as { id: number }[] | undefined;
      const permitted = page.component === "Inventory/Show/Index"
        ? Array.isArray(locations) && locations.some((store) => store?.store_id === remembered.storeId)
        : page.component === "Inventory/Alerts/Index" &&
          Array.isArray(alertStores) && alertStores.some((store) => store?.id === remembered.storeId);
      if (!permitted) return undefined;
    }
    return remembered;
  });

  const canGoBack = computed(() => origin.value !== undefined);
  const listUrl = computed(() => {
    const list = listByPage[page.component];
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
