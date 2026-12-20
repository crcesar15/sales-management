<script setup lang="ts">
import { Badge, Button, DatePicker, Dialog, Popover, Select } from "primevue";
import { computed, nextTick, ref, shallowRef, useTemplateRef, watch } from "vue";
import { useI18n } from "vue-i18n";
import moment from "moment-timezone";
import { useDatetimeFormatter } from "@composables/useDatetimeFormatter";
import type { ReceptionOrderFilters } from "@/Types/reception-order-types";

type SortSettings = Required<Pick<ReceptionOrderFilters, "order_by" | "order_direction" | "per_page">>;

const props = defineProps<{
  applied: ReceptionOrderFilters & SortSettings;
  defaults: SortSettings;
  compact: boolean;
  activeCount: number;
  vendors: Array<{ id: number; fullname: string }>;
  stores: Array<{ id: number; name: string }>;
  pageSizes: number[];
}>();
const emit = defineEmits<{ apply: [settings: ReceptionOrderFilters]; focusResults: [] }>();
const { t } = useI18n();
const { parseDateOnly, toDateOnly, datePickerFormat } = useDatetimeFormatter();

const open = shallowRef(false);
const overlay = useTemplateRef<InstanceType<typeof Popover>>("overlay");

// A nonempty selection lets PrimeVue resolve the localized "All" option.
const all = "all";

function makeDraft(settings: typeof props.applied) {
  return {
    status: settings.status || all,
    vendor_id: settings.vendor_id ?? all,
    store_id: settings.store_id ?? all,
    purchase_order_id: settings.purchase_order_id,
    from: parseDateOnly(settings.from),
    to: parseDateOnly(settings.to),
    order_by: settings.order_by,
    order_direction: settings.order_direction,
    per_page: settings.per_page,
  };
}
const draft = ref(makeDraft(props.applied));
type DateField = "from" | "to";
const invalidDateText = ref<Record<DateField, string>>({ from: "", to: "" });
const checkedDates = shallowRef(false);
const dateInputRevision = shallowRef(0);
// These are PrimeVue's configured day/month/four-digit-year tokens, expressed for typed input.
const expectedDateFormat = computed(() => datePickerFormat.value.toUpperCase().replace("YY", "YYYY"));
const dateError = computed(() => {
  if (invalidDateText.value.from || invalidDateText.value.to) {
    return t("Enter valid dates in {format} format.", { format: expectedDateFormat.value });
  }
  const { from, to } = draft.value;
  return from && to && from > to
    ? t("The start date must be on or before the end date. Use {format} format.", { format: expectedDateFormat.value })
    : "";
});

function onDateInput(field: DateField, event: Event) {
  const { value } = event.target as HTMLInputElement;
  invalidDateText.value[field] = value && !moment(value, expectedDateFormat.value, true).isValid() ? value : "";
}

function retainInvalidDate(field: DateField, event: Event) {
  const input = event.target as HTMLInputElement;
  // DatePicker restores its last parsed value on blur; retain the draft text that it rejected.
  if (invalidDateText.value[field]) void nextTick(() => {
    if (invalidDateText.value[field]) input.value = invalidDateText.value[field];
  });
}

function resetDateFeedback() {
  invalidDateText.value = { from: "", to: "" };
  checkedDates.value = false;
}
const statusOptions = computed(() => [
  { label: t("All"), value: all },
  { label: t("Pending"), value: "pending" },
  { label: t("Completed"), value: "completed" },
  { label: t("Cancelled"), value: "cancelled" },
]);
const vendorOptions = computed(() => [
  { label: t("All Vendors"), value: all }, ...props.vendors.map(v => ({ label: v.fullname, value: v.id })),
]);
const storeOptions = computed(() => [
  { label: t("All Stores"), value: all }, ...props.stores.map(s => ({ label: s.name, value: s.id })),
]);
const sortOptions = computed(() => [
  { label: t("Reception Order"), value: "id" },
  { label: t("Reception Date"), value: "reception_date" },
  { label: t("Status"), value: "status" },
  { label: t("Created At"), value: "created_at" },
]);
const directionOptions = computed(() => [
  { label: t("Ascending"), value: "asc" },
  { label: t("Descending"), value: "desc" },
]);
const reducedMotion = "motion-reduce:!animate-none motion-reduce:!transition-none";
const overlayProps = computed(() => props.compact ? {
  visible: open.value,
  header: t("Filter and sort"),
  position: "bottom",
  modal: true,
  draggable: false,
  style: { width: "100%", maxHeight: "calc(100dvh - 1rem)", margin: "0", borderBottomLeftRadius: "0", borderBottomRightRadius: "0" },
  pt: {
    root: { class: reducedMotion },
    mask: { class: reducedMotion },
    content: { class: "!pb-0 scroll-pb-20" },
  },
} : {
  "aria-label": t("Filters"),
  style: { width: "min(22rem, calc(100vw - 2rem))" },
  pt: { root: { class: reducedMotion } },
});

function focusFilters() {
  const trigger = document.getElementById("reception-list-settings-button");
  trigger?.focus();
  if (!trigger || document.activeElement !== trigger) emit("focusResults");
}

function toggle(event: Event) {
  if (!open.value) {
    draft.value = makeDraft(props.applied);
    resetDateFeedback();
  }
  if (props.compact) {
    focusFilters();
    open.value = true;
  } else {
    overlay.value?.toggle(event);
  }
}

function close() {
  if (props.compact) open.value = false;
  else {
    overlay.value?.hide();
    focusFilters();
  }
}

function onHide() {
  const panel = document.getElementById("reception-list-settings");
  open.value = false;
  // Popover can hide on window resize before the results ResizeObserver runs.
  void nextTick(() => {
    if (document.activeElement === document.body || panel?.contains(document.activeElement)) focusFilters();
  });
}

watch(() => props.compact, () => {
  const panel = document.getElementById("reception-list-settings");
  if (!open.value && !panel?.contains(document.activeElement)) return;
  open.value = false;
  void nextTick(focusFilters);
});

function onEscape(event: KeyboardEvent) {
  const fields = event.currentTarget as HTMLElement;
  if (fields.querySelector('[aria-haspopup][aria-expanded="true"]')) return;
  event.preventDefault();
  event.stopPropagation();
  close();
}

function clear() {
  // An invalid string can be visible even when the stored date is already null.
  if (invalidDateText.value.from || invalidDateText.value.to) dateInputRevision.value++;
  resetDateFeedback();
  Object.assign(draft.value, {
    status: all, vendor_id: all, store_id: all, purchase_order_id: null, from: null, to: null,
    ...(props.compact ? props.defaults : {}),
  });
}

function apply() {
  checkedDates.value = true;
  if (dateError.value) return;

  const { status, vendor_id, store_id, purchase_order_id, from, to, order_by, order_direction, per_page } = draft.value;
  close();
  emit("apply", {
    status: status === all ? "" : status,
    vendor_id: typeof vendor_id === "number" ? vendor_id : null,
    store_id: typeof store_id === "number" ? store_id : null,
    purchase_order_id,
    from: toDateOnly(from) ?? "", to: toDateOnly(to) ?? "",
    ...(props.compact ? { order_by, order_direction, per_page } : {}),
  });
}
</script>

<template>
  <div class="flex shrink-0 items-center gap-2">
    <Button
      id="reception-list-settings-button" :label="compact ? undefined : t('Filters')" :aria-label="compact ? t('Filter and sort') : t('Filters')"
      :icon="compact ? 'fa fa-sliders' : 'fa fa-filter'" :severity="activeCount ? 'primary' : 'secondary'"
      aria-haspopup="dialog" :aria-expanded="open" :aria-controls="open ? 'reception-list-settings' : undefined"
      class="min-h-11 min-w-11" outlined @click="toggle"
    />
    <Badge v-if="activeCount" :value="activeCount" severity="primary" />
    <component
      :is="compact ? Dialog : Popover" id="reception-list-settings" ref="overlay" v-bind="overlayProps"
      @show="open = true" @update:visible="open = $event" @hide="onHide" @after-hide="onHide"
    >
      <div class="grid gap-3" @keydown.escape.capture="onEscape" @keydown.escape.stop>
        <div class="grid gap-1">
          <label id="reception-filter-status-label" for="reception-filter-status" class="text-sm font-medium">{{ t("Status") }}</label>
          <Select
            v-model="draft.status" input-id="reception-filter-status" aria-labelledby="reception-filter-status-label"
            :options="statusOptions" option-label="label" option-value="value" append-to="self" :pt="{ label: { autofocus: true } }" fluid />
        </div>
        <div class="grid gap-1">
          <label id="reception-filter-vendor-label" for="reception-filter-vendor" class="text-sm font-medium">{{ t("Vendor") }}</label>
          <Select
            v-model="draft.vendor_id" input-id="reception-filter-vendor" aria-labelledby="reception-filter-vendor-label"
            :options="vendorOptions" option-label="label" option-value="value" append-to="self" fluid />
        </div>
        <div class="grid gap-1">
          <label id="reception-filter-store-label" for="reception-filter-store" class="text-sm font-medium">{{ t("Store") }}</label>
          <Select
            v-model="draft.store_id" input-id="reception-filter-store" aria-labelledby="reception-filter-store-label"
            :options="storeOptions" option-label="label" option-value="value" append-to="self" fluid />
        </div>
        <div class="grid gap-1">
          <label for="reception-filter-from" class="text-sm font-medium">{{ t("Date From") }}</label>
          <DatePicker
            :key="dateInputRevision" v-model="draft.from" input-id="reception-filter-from" :date-format="datePickerFormat"
            :invalid="checkedDates && !!dateError"
            :pt="{ pcInputText: { root: { 'aria-describedby': checkedDates && dateError ? 'reception-date-format reception-date-error' : 'reception-date-format' } } }"
            show-icon append-to="self" fluid
            @input="onDateInput('from', $event)"
            @blur="retainInvalidDate('from', $event.originalEvent)"
            @date-select="invalidDateText.from = ''" />
        </div>
        <div class="grid gap-1">
          <label for="reception-filter-to" class="text-sm font-medium">{{ t("Date To") }}</label>
          <DatePicker
            :key="dateInputRevision" v-model="draft.to" input-id="reception-filter-to" :date-format="datePickerFormat"
            :invalid="checkedDates && !!dateError"
            :pt="{ pcInputText: { root: { 'aria-describedby': checkedDates && dateError ? 'reception-date-format reception-date-error' : 'reception-date-format' } } }"
            show-icon append-to="self" fluid
            @input="onDateInput('to', $event)"
            @blur="retainInvalidDate('to', $event.originalEvent)"
            @date-select="invalidDateText.to = ''" />
        </div>
        <p id="reception-date-format" class="text-sm text-surface-600 dark:text-surface-300">{{ t("Date format: {format}", { format: expectedDateFormat }) }}</p>
        <p v-if="checkedDates && dateError" id="reception-date-error" role="alert" class="text-sm text-red-700 dark:text-red-300">
          <i class="fa fa-circle-exclamation mr-1" aria-hidden="true" /> {{ dateError }}
        </p>
        <template v-if="compact">
          <div class="grid gap-1">
            <label id="reception-sort-label" for="reception-sort" class="text-sm font-medium">{{ t("Sort by") }}</label>
            <Select
              v-model="draft.order_by" input-id="reception-sort" aria-labelledby="reception-sort-label"
              :options="sortOptions" option-label="label" option-value="value" append-to="self" fluid />
          </div>
          <div class="grid gap-1">
            <label id="reception-sort-direction-label" for="reception-sort-direction" class="text-sm font-medium">{{ t("Sort direction") }}</label>
            <Select
              v-model="draft.order_direction" input-id="reception-sort-direction" aria-labelledby="reception-sort-direction-label"
              :options="directionOptions" option-label="label" option-value="value" append-to="self" fluid />
          </div>
          <div class="grid gap-1">
            <label id="reception-page-size-label" for="reception-page-size" class="text-sm font-medium">{{ t("Per page") }}</label>
            <Select
              v-model="draft.per_page" input-id="reception-page-size" aria-labelledby="reception-page-size-label"
              :options="pageSizes" append-to="self" fluid />
          </div>
        </template>
      </div>
      <div
        class="mt-3 flex flex-wrap justify-end gap-2 border-t border-surface-300 pt-3 dark:border-surface-700"
        :class="compact ? 'sticky bottom-0 bg-surface-0 pb-[max(1rem,env(safe-area-inset-bottom))] dark:bg-surface-900' : ''"
      >
        <Button :label="t(compact ? 'Reset' : 'Clear')" severity="secondary" class="min-h-11" outlined @click="clear" />
        <Button :label="t('Apply')" class="min-h-11" @click="apply" />
      </div>
    </component>
  </div>
</template>
