import { computed, onBeforeUnmount, onMounted, shallowRef, watch } from "vue";
import { router } from "@inertiajs/vue3";
import { route } from "ziggy-js";

export interface StoreListFilters {
  filter?: string | null;
  status?: string;
  order_by?: string;
  order_direction?: string;
  per_page?: number;
}

export interface StoreListMeta {
  current_page: number;
  last_page: number;
  per_page: number;
  total: number;
}

export const defaults = { status: "active", order_by: "name", order_direction: "asc", per_page: 20 };
export type StoreListSettings = typeof defaults;

type Query = StoreListSettings & { filter?: string; page: number };

export function useStoreListQuery(filters: () => StoreListFilters, meta: () => StoreListMeta) {
  const applied = computed<Query>(() => ({
    filter: filters().filter || undefined,
    status: filters().status ?? defaults.status,
    order_by: filters().order_by ?? defaults.order_by,
    order_direction: filters().order_direction?.toLowerCase() === "desc" ? "desc" : "asc",
    per_page: meta().per_page,
    page: meta().current_page,
  }));
  const search = shallowRef(applied.value.filter ?? "");
  const pending = shallowRef<Query>();
  const failed = shallowRef<Query>();
  let timer: ReturnType<typeof setTimeout> | undefined;
  let stopNavigation: (() => void) | undefined;

  function clearTimer() {
    clearTimeout(timer);
    timer = undefined;
  }

  function syncControls() {
    clearTimer();
    search.value = applied.value.filter ?? "";
    failed.value = undefined;
  }

  watch(applied, () => {
    if (!pending.value && timer === undefined) syncControls();
  }, { flush: "sync" });

  onMounted(() => {
    stopNavigation = router.on("navigate", ({ detail }) => {
      if (detail.type === "history" && detail.page.component === "Stores/Index") syncControls();
    });
  });
  onBeforeUnmount(() => {
    clearTimer();
    stopNavigation?.();
  });

  function visit(query: Query) {
    if (pending.value && (Object.keys(query) as (keyof Query)[]).every(key => pending.value?.[key] === query[key])) return;
    pending.value = query;
    failed.value = undefined;
    const report = () => {
      if (pending.value === query) failed.value = query;
      return false;
    };
    router.visit(route("stores"), {
      data: { ...query, page: query.page === 1 ? undefined : query.page },
      preserveState: true,
      preserveScroll: true,
      replace: true,
      onError: report,
      onHttpException: report,
      onNetworkError: report,
      onFinish: () => {
        if (pending.value === query) pending.value = undefined;
      },
    });
  }

  function change(changes: Partial<StoreListSettings> & { page?: number }) {
    clearTimer();
    const previous = pending.value ?? failed.value ?? applied.value;
    const filter = search.value || undefined;
    const page = filter === previous.filter && (changes.per_page === undefined || changes.per_page === previous.per_page)
      ? changes.page ?? 1 : 1;
    visit({ ...previous, ...changes, filter, page });
  }

  function updateSearch(value: string | undefined) {
    search.value = value ?? "";
    clearTimer();
    timer = setTimeout(() => {
      timer = undefined;
      if ((search.value || undefined) !== (pending.value ?? applied.value).filter || failed.value) change({});
    }, 300);
  }

  function clearFilters() {
    search.value = "";
    change(defaults);
  }

  function retry() {
    if (!failed.value) return;
    clearTimer();
    const filter = search.value || undefined;
    visit({ ...failed.value, filter, page: filter === failed.value.filter ? failed.value.page : 1 });
  }

  function restoreContext(query: Query) {
    clearTimer();
    search.value = query.filter ?? "";
    if ((Object.keys(query) as (keyof Query)[]).some(key => applied.value[key] !== query[key])) visit(query);
  }

  return { applied, search, loading: computed(() => pending.value !== undefined), failed, change, updateSearch, clearFilters, retry, restoreContext };
}
