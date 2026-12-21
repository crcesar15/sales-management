<script setup lang="ts">
import { computed, nextTick, ref } from "vue";
import { Badge, Button, Dialog, IconField, InputIcon, InputText, Popover, Select } from "primevue";
import { useI18n } from "vue-i18n";
import type { ProductFilters } from "@/Types/product-types";

const props = defineProps<{ filters: ProductFilters; compact: boolean; perPage: number; pageSizes: number[] }>();
const emit = defineEmits<{ apply: [value: Pick<ProductFilters, "status" | "brand_id" | "category_id" | "order_by" | "order_direction" | "per_page">] }>();
const search = defineModel<string>({ required: true });
const { t } = useI18n();
const overlay = ref<InstanceType<typeof Popover> | InstanceType<typeof Dialog>>();
const controlsOpen = ref(false);
let opener: HTMLElement | null = null;
const defaults = { status: "all", brand_id: null, category_id: null, order_by: "name", order_direction: "asc", per_page: 15 };
const draft = ref({ ...defaults, brand_id: null as number | null, category_id: null as number | null });
const sortOptions = computed(() => [
  { label: t("Name"), value: "name" },
  { label: t("Status"), value: "status" },
  { label: t("Created At"), value: "created_at" },
  { label: t("Updated At"), value: "updated_at" },
]);
const directions = computed(() => [{ label: t("Ascending"), value: "asc" }, { label: t("Descending"), value: "desc" }]);
const count = computed(() => Number(Boolean(props.filters.status && props.filters.status !== "all")) + Number(Boolean(props.filters.brand_id)) + Number(Boolean(props.filters.category_id)));
const options = computed(() => [{ label: t("All"), value: "all" }, { label: t("Active"), value: "active" }, { label: t("Inactive"), value: "inactive" }, { label: t("Archived"), value: "archived" }]);
const overlayId = computed(() => props.compact ? "product-filter-sheet" : "product-filter-popover");
const overlayProps = computed(() => props.compact ? {
  visible: controlsOpen.value,
  header: t("Filter and sort"),
  position: "bottom",
  modal: true,
  draggable: false,
  closeButtonProps: { severity: "secondary", text: true, rounded: true, "aria-label": t("Close"), class: "!min-h-11 !min-w-11" },
  style: { width: "100%", maxHeight: "calc(100dvh - 1rem)", margin: "0", borderBottomLeftRadius: "0", borderBottomRightRadius: "0" },
} : { "aria-label": t("Filters") });

function open(event: Event) {
  if (controlsOpen.value && !props.compact) {
    close();
    return;
  }
  const { status, brand_id, category_id, order_by, order_direction } = props.filters;
  draft.value = {
    status: status ?? defaults.status,
    brand_id: brand_id ?? null,
    category_id: category_id ?? null,
    order_by: order_by ?? defaults.order_by,
    order_direction: order_direction ?? defaults.order_direction,
    per_page: props.perPage,
  };
  opener = event.currentTarget as HTMLElement;
  if (props.compact) controlsOpen.value = true;
  else (overlay.value as InstanceType<typeof Popover> | undefined)?.show(event);
}
function restoreFocus() {
  nextTick(() => {
    if (opener?.isConnected && document.activeElement === document.body) opener.focus();
  });
}
function onHide() {
  controlsOpen.value = false;
  if (!props.compact) restoreFocus();
}
function close() {
  controlsOpen.value = false;
  if (overlay.value && "hide" in overlay.value) overlay.value.hide();
  if (!props.compact && opener?.isConnected) opener.focus();
}
function dismissOnEscape(event: KeyboardEvent) {
  if ((event.currentTarget as HTMLElement).querySelector('[role="combobox"][aria-expanded="true"]')) return;
  event.preventDefault();
  event.stopPropagation();
  close();
}
function resetDraft() {
  draft.value = props.compact ? { ...defaults } : { ...draft.value, status: defaults.status, brand_id: null, category_id: null };
}
function apply() {
  if (!controlsOpen.value) return;
  const { status, brand_id, category_id, order_by, order_direction, per_page } = draft.value;
  const filters = { status: status === "all" ? undefined : status, brand_id, category_id };
  close();
  emit("apply", props.compact ? { ...filters, order_by, order_direction, per_page } : filters);
}
</script>

<template>
  <div class="flex min-w-0 items-center gap-2" :class="{ 'mb-4': compact }">
    <IconField :class="compact ? 'min-w-0 flex-1' : 'mr-auto w-72'">
      <InputIcon class="fa fa-search" aria-hidden="true" />
      <InputText v-model="search" type="search" :aria-label="t('Search')" :placeholder="t('Search')" class="w-full" />
    </IconField>
    <div class="flex shrink-0 items-center gap-2">
      <Button id="product-filter-trigger" type="button" :icon="compact ? 'fa fa-sliders' : 'fa fa-filter'" :label="compact ? undefined : t('Filters')" :aria-label="t(compact ? 'Filter and sort' : 'Filters')" aria-haspopup="dialog" :aria-controls="controlsOpen ? overlayId : undefined" :aria-expanded="controlsOpen" :severity="count ? 'primary' : 'secondary'" outlined class="!min-h-11 !min-w-11" @click="open" />
      <Badge v-if="count" :value="count" severity="primary" />
    </div>
    <component
      :is="compact ? Dialog : Popover" :id="overlayId" ref="overlay" v-bind="overlayProps"
      @update:visible="controlsOpen = $event" @show="controlsOpen = true"
      @hide="onHide" @after-hide="restoreFocus"
    >
      <div class="flex min-w-0 flex-col gap-4" :class="compact ? '' : 'w-64 max-w-[calc(100vw-4rem)]'" @keydown.escape.capture="dismissOnEscape">
        <div><label for="product-status-filter" class="mb-1 block text-sm font-medium">{{ t("Status") }}</label><Select input-id="product-status-filter" v-model="draft.status" :aria-label="t('Status')" :options="options" option-label="label" option-value="value" append-to="self" fluid /></div>
        <template v-if="compact">
          <div><label for="product-sort-filter" class="mb-1 block text-sm font-medium">{{ t("Sort by") }}</label><Select input-id="product-sort-filter" v-model="draft.order_by" :aria-label="t('Sort by')" :options="sortOptions" option-label="label" option-value="value" append-to="self" fluid /></div>
          <div><label for="product-direction-filter" class="mb-1 block text-sm font-medium">{{ t("Direction") }}</label><Select input-id="product-direction-filter" v-model="draft.order_direction" :aria-label="t('Direction')" :options="directions" option-label="label" option-value="value" append-to="self" fluid /></div>
          <div><label for="product-per-page" class="mb-1 block text-sm font-medium">{{ t("Per page") }}</label><Select input-id="product-per-page" v-model="draft.per_page" :aria-label="t('Per page')" :options="pageSizes" append-to="self" fluid /></div>
        </template>
        <div class="flex flex-wrap justify-end gap-2 border-t border-surface-300 pt-3 dark:border-surface-700">
          <Button :label="t(compact ? 'Reset' : 'Clear')" severity="secondary" outlined @click="resetDraft" />
          <Button :label="t('Apply')" @click="apply" />
        </div>
      </div>
    </component>
  </div>
</template>
