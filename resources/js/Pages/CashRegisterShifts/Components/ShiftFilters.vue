<script setup lang="ts">
import { Badge, Button, DatePicker, Dialog, Popover, Select } from "primevue";
import { computed, nextTick, onBeforeUnmount, onMounted, ref, shallowRef, triggerRef, useTemplateRef, watch } from "vue";
import { useI18n } from "vue-i18n";
import moment from "moment-timezone";
import { useDatetimeFormatter } from "@composables/useDatetimeFormatter";
import type { RegisterOption, ShiftFilters } from "@app-types/cash-register-types";

const props = defineProps<{
  applied: ShiftFilters;
  count: number;
  compact: boolean;
  loading: boolean;
  stores: Array<{ id: number; name: string }>;
  registers: RegisterOption[];
  cashiers: Array<{ id: number; full_name: string }>;
  pageSizes: number[];
}>();
const emit = defineEmits<{ apply: [filters: ShiftFilters] }>();
const { t } = useI18n();
const { datePickerFormat, parseDateOnly, toDateOnly } = useDatetimeFormatter();

function toDraft(filters: ShiftFilters = {}) {
  return {
    store: filters.store_id ?? 0,
    register: props.registers.some(({ id }) => id === filters.cash_register_id) ? filters.cash_register_id ?? 0 : 0,
    cashier: props.cashiers.some(({ id }) => id === filters.user_id) ? filters.user_id ?? 0 : 0,
    status: filters.status || "all",
    basis: filters.date_basis ?? "opened",
    from: parseDateOnly(filters.date_from ?? null),
    to: parseDateOnly(filters.date_to ?? null),
    reportTo: filters.report_to,
    perPage: filters.per_page ?? 20,
  };
}

const draft = ref(toDraft());
type DateField = "from" | "to";
const invalidDateText = shallowRef<Record<DateField, string>>({ from: "", to: "" });
const expectedDateFormat = computed(() => datePickerFormat.value.toUpperCase().replace("YY", "YYYY"));
const dates = computed(() => ({ from: toDateOnly(draft.value.from), to: toDateOnly(draft.value.to) }));
const hasInvalidDates = computed(() => !!(invalidDateText.value.from || invalidDateText.value.to));
const invalidRange = computed(() => !hasInvalidDates.value && !!dates.value.from && !!dates.value.to && dates.value.to < dates.value.from);

function onDateInput(field: DateField, event: Event) {
  if (!(event.target instanceof HTMLInputElement)) return;
  const { value } = event.target;
  const invalidText = value && !moment(value, expectedDateFormat.value, true).isValid() ? value : "";
  invalidDateText.value = { ...invalidDateText.value, [field]: invalidText };
}

function dateInputPt(field: DateField) {
  const invalidText = invalidDateText.value[field];
  const date = draft.value[field];
  const rangeError = field === "to" && invalidRange.value;
  return { pcInputText: { root: {
    value: invalidText || (date ? moment(date).format(expectedDateFormat.value) : ""),
    autofocus: autofocusFilter(`shift-date-${field}`),
    "aria-invalid": !!invalidText || rangeError,
    "aria-describedby": invalidText ? "shift-date-format shift-invalid-date" : rangeError ? "shift-date-format shift-date-error" : "shift-date-format",
  } } };
}

function retainInvalidDate(field: DateField) {
  // PrimeVue emits blur before writing its formatted calendar value to the input.
  // Invalidate the value binding even though the rejected draft itself did not change.
  if (invalidDateText.value[field]) triggerRef(invalidDateText);
}

function clearInvalidDate(field: DateField) {
  if (invalidDateText.value[field]) invalidDateText.value = { ...invalidDateText.value, [field]: "" };
}

function resetDateFeedback() {
  invalidDateText.value = { from: "", to: "" };
}

type ScopeField = "store" | "register" | "cashier";
const storeChanged = computed(() => draft.value.store !== (props.applied.store_id ?? 0));
const scopes = computed<Array<{
  key: ScopeField;
  label: string;
  options: Array<{ label: string; value: number }>;
}>>(() => [
  { key: "store", label: "Store", options: [{ label: t("All permitted stores"), value: 0 }, ...props.stores.map(({ id, name }) => ({ label: name, value: id }))] },
  { key: "register", label: "Cash Register", options: [{ label: t("All Registers"), value: 0 }, ...props.registers.map(({ id, name }) => ({ label: name, value: id }))] },
  { key: "cashier", label: "Cashier", options: [{ label: t("All Cashiers"), value: 0 }, ...props.cashiers.map(({ id, full_name }) => ({ label: full_name, value: id }))] },
]);
function selectScope(field: ScopeField, value: number) {
  if (field === "store" && value !== draft.value.store) {
    draft.value.register = 0;
    draft.value.cashier = 0;
  }
  draft.value[field] = value;
}

const statuses = computed(() => [
  { label: t("All"), value: "all" }, { label: t("Open"), value: "open" },
  { label: t("Closed"), value: "closed" }, { label: t("Forced Close"), value: "forced_close" },
]);
const dateBases = computed(() => [{ label: t("Opening Time"), value: "opened" }, { label: t("Closing Time"), value: "closed" }]);

const open = ref(false);
let trigger: HTMLElement | undefined;
const overlay = useTemplateRef<InstanceType<typeof Popover>>("overlay");

function readFilterFocus() {
  const input = document.activeElement;
  if (!(input instanceof HTMLElement) || !input.id || !input.closest("#shift-filters")) return;
  const selection = input instanceof HTMLInputElement && input.selectionStart !== null && input.selectionEnd !== null
    ? { start: input.selectionStart, end: input.selectionEnd, direction: input.selectionDirection }
    : undefined;
  return { id: input.id, selection };
}

const focusHandoff = shallowRef<ReturnType<typeof readFilterFocus>>();
let resizeFrame: number | undefined;
let reopenAfterResize = false;

function autofocusFilter(id: string) {
  // PrimeVue's focus trap and Dialog focus pass must target the same field as the handoff.
  return id === (focusHandoff.value?.id ?? "shift-store");
}

const vRestoreFilterFocus = {
  mounted(form: HTMLFormElement) {
    const focus = focusHandoff.value;
    if (!focus) return;
    // The DatePicker model and raw-text binding both update during the mount flush.
    void nextTick(() => {
      if (!form.isConnected || !open.value || focusHandoff.value !== focus) return;
      const input = form.querySelector<HTMLElement>(`#${CSS.escape(focus.id)}`);
      input?.focus({ preventScroll: !props.compact });
      if (input instanceof HTMLInputElement && focus.selection) {
        const { start, end, direction } = focus.selection;
        input.setSelectionRange(start, end, direction ?? undefined);
      }
    });
  },
};

function reopenPopover() {
  if (open.value && !props.compact) trigger?.dispatchEvent(new Event("filter-reanchor"));
}

function capturePopoverResize() {
  if (!open.value || props.compact) return;
  // Capture before PrimeVue's window listener hides the desktop popover.
  focusHandoff.value = readFilterFocus() ?? focusHandoff.value;
  if (resizeFrame !== undefined) cancelAnimationFrame(resizeFrame);
  resizeFrame = requestAnimationFrame(() => {
    resizeFrame = undefined;
    if (!reopenAfterResize) return;
    reopenAfterResize = false;
    reopenPopover();
  });
}

onMounted(() => window.addEventListener("resize", capturePopoverResize, true));
onBeforeUnmount(() => {
  window.removeEventListener("resize", capturePopoverResize, true);
  if (resizeFrame !== undefined) cancelAnimationFrame(resizeFrame);
});
const overlayProps = computed(() => props.compact ? {
  visible: open.value,
  header: t("Filters"),
  position: "bottom",
  modal: true,
  draggable: false,
  onHide: () => onHide(true),
  style: {
    width: "100%", margin: "0", maxHeight: "calc(100dvh - 1rem)",
    borderBottomLeftRadius: "0", borderBottomRightRadius: "0", paddingBottom: "env(safe-area-inset-bottom)",
  },
} : {
  "aria-label": t("Filters"),
  onHide: () => onHide(false),
  style: { width: "min(32rem, calc(100vw - 2rem))" },
});

function toggle(event: Event) {
  if (open.value) {
    close();
    return;
  }
  if (event.currentTarget instanceof HTMLElement) trigger = event.currentTarget;
  focusHandoff.value = undefined;
  resetDateFeedback();
  draft.value = toDraft(props.applied);
  if (props.compact) open.value = true;
  else showPopover(event);
}

function showPopover(event: Event) {
  overlay.value?.show(event);
}

function close() {
  open.value = false;
  if (!props.compact) overlay.value?.hide();
}

function onHide(wasCompact: boolean) {
  if (wasCompact !== props.compact) return;
  if (!wasCompact && open.value && resizeFrame !== undefined) {
    reopenAfterResize = true;
    return;
  }
  open.value = false;
  focusHandoff.value = undefined;
  nextTick(() => {
    const dialog = document.getElementById("shift-filters");
    if (!open.value && (document.activeElement === document.body || dialog?.contains(document.activeElement))) trigger?.focus();
  });
}

watch(() => props.compact, (compact) => {
  if (!open.value) return;
  focusHandoff.value = readFilterFocus() ?? focusHandoff.value;
  reopenAfterResize = false;
  if (!compact) void nextTick(reopenPopover);
});

function dismissOnEscape(event: KeyboardEvent) {
  if (event.key !== "Escape") return;
  const dialog = event.currentTarget as HTMLElement;
  if (dialog.querySelector('[aria-expanded="true"]')) return;
  event.preventDefault();
  event.stopPropagation();
  close();
}

function reset() {
  resetDateFeedback();
  draft.value = toDraft({ per_page: props.compact ? undefined : props.applied.per_page });
}

function apply() {
  if (props.loading || hasInvalidDates.value || invalidRange.value) return;
  const { from, to } = dates.value;
  const { basis, store, register, cashier, status, reportTo, perPage } = draft.value;
  const samePeriod = from === (props.applied.date_from ?? null) && to === (props.applied.date_to ?? null) && basis === props.applied.date_basis;
  const reportPeriod = samePeriod && !storeChanged.value ? props.applied.report_period : undefined;
  emit("apply", {
    store_id: store || undefined,
    cash_register_id: register || undefined,
    user_id: cashier || undefined,
    status: status === "all" ? undefined : status,
    date_basis: basis,
    date_from: from ?? undefined,
    date_to: to ?? undefined,
    report_to: samePeriod && !props.applied.report_period ? reportTo : undefined,
    report_period: reportPeriod,
    per_page: perPage,
  });
  if (props.compact) close();
}
</script>

<template>
  <div>
    <Button
      type="button" :label="t('Filters')" icon="fa fa-filter"
      :severity="count ? 'primary' : 'secondary'" aria-haspopup="dialog" :aria-expanded="open"
      :aria-controls="open ? 'shift-filters' : undefined" :aria-describedby="count ? 'shift-filter-count' : undefined"
      outlined @click="toggle" @filter-reanchor="showPopover"
    >
      <i class="fa fa-filter" aria-hidden="true" />
      <span>{{ t("Filters") }}</span>
      <Badge v-if="count" :value="count" severity="primary" aria-hidden="true" />
    </Button>
    <span v-if="count" id="shift-filter-count" class="sr-only">{{ t("Applied filters: {count}", { count }) }}</span>
    <component
      :is="compact ? Dialog : Popover" id="shift-filters" ref="overlay" v-bind="overlayProps" :close-on-escape="false"
      :pt="{ root: { onKeydownCapture: dismissOnEscape } }" @show="open = true" @update:visible="open = $event"
    >
      <form v-restore-filter-focus class="@container grid gap-3" @submit.prevent="apply">
        <p v-if="applied.report_period" class="m-0 text-sm text-surface-600 dark:text-surface-300">
          {{ t("Changing the store, dates or date basis leaves the Dashboard reporting period.") }}
        </p>
        <div class="grid gap-3" :class="{ 'grid-cols-2': !compact }">
          <div v-for="field in scopes" :key="field.key" class="min-w-0">
            <label :id="`shift-${field.key}-label`" :for="`shift-${field.key}`" class="mb-1 block text-sm font-medium">{{ t(field.label) }}</label>
            <Select
              :model-value="draft[field.key]" :input-id="`shift-${field.key}`" :aria-labelledby="`shift-${field.key}-label`"
              :options="field.options" option-label="label" option-value="value" append-to="self" fluid
              :disabled="field.key !== 'store' && storeChanged"
              :pt="{ label: { autofocus: autofocusFilter(`shift-${field.key}`), 'aria-describedby': field.key !== 'store' && storeChanged ? 'shift-store-hint' : undefined } }"
              @update:model-value="selectScope(field.key, $event)"
            />
          </div>
          <div class="min-w-0">
            <label id="shift-status-label" for="shift-status" class="mb-1 block text-sm font-medium">{{ t("Status") }}</label>
            <Select
              v-model="draft.status" input-id="shift-status" aria-labelledby="shift-status-label" :options="statuses"
              :pt="{ label: { autofocus: autofocusFilter('shift-status') } }" option-label="label" option-value="value" append-to="self" fluid
            />
          </div>
          <div class="min-w-0">
            <label id="shift-basis-label" for="shift-basis" class="mb-1 block text-sm font-medium">{{ t("Date basis") }}</label>
            <Select
              v-model="draft.basis" input-id="shift-basis" aria-labelledby="shift-basis-label" :options="dateBases"
              :pt="{ label: { autofocus: autofocusFilter('shift-basis') } }" option-label="label" option-value="value" append-to="self" fluid
            />
          </div>
          <div v-if="compact || focusHandoff?.id === 'shift-size'">
            <label id="shift-size-label" for="shift-size" class="mb-1 block text-sm font-medium">{{ t("Per page") }}</label>
            <Select
              v-model="draft.perPage" input-id="shift-size" aria-labelledby="shift-size-label" :options="pageSizes"
              :pt="{ label: { autofocus: autofocusFilter('shift-size') } }" append-to="self" fluid
            />
          </div>
        </div>
        <p v-if="storeChanged" id="shift-store-hint" class="m-0 text-sm text-surface-600 dark:text-surface-300">
          {{ t("Apply the store filter to update register and cashier options.") }}
        </p>
        <div class="grid gap-3 @min-[360px]:grid-cols-2">
          <div class="min-w-0">
            <label for="shift-date-from" class="mb-1 block text-sm font-medium">{{ t("Date From") }}</label>
            <DatePicker
              v-model="draft.from" input-id="shift-date-from" :date-format="datePickerFormat"
              :invalid="!!invalidDateText.from" :pt="dateInputPt('from')"
              show-icon :show-on-focus="false" show-button-bar fluid
              @input="onDateInput('from', $event)" @blur="retainInvalidDate('from')"
              @date-select="clearInvalidDate('from')" @clear-click="clearInvalidDate('from')"
            />
          </div>
          <div class="min-w-0">
            <label for="shift-date-to" class="mb-1 block text-sm font-medium">{{ t("Date To") }}</label>
            <DatePicker
              v-model="draft.to" input-id="shift-date-to" :date-format="datePickerFormat"
              :invalid="!!invalidDateText.to || invalidRange" :pt="dateInputPt('to')"
              show-icon :show-on-focus="false" show-button-bar fluid
              @input="onDateInput('to', $event)" @blur="retainInvalidDate('to')"
              @date-select="clearInvalidDate('to')" @clear-click="clearInvalidDate('to')"
            />
          </div>
        </div>
        <p id="shift-date-format" class="m-0 text-sm text-surface-600 dark:text-surface-300">{{ t("Date format: {format}", { format: expectedDateFormat }) }}</p>
        <p v-if="hasInvalidDates" id="shift-invalid-date" class="m-0 text-sm">{{ t("Enter valid dates in {format} format.", { format: expectedDateFormat }) }}</p>
        <p v-else-if="invalidRange" id="shift-date-error" role="alert" class="m-0 text-sm">{{ t("The end date must be on or after the start date.") }}</p>
        <div class="flex flex-wrap justify-end gap-2 border-t border-surface-300 pt-3 dark:border-surface-700">
          <Button
            type="button" :label="t(compact ? 'Reset' : 'Clear')" severity="secondary" outlined
            @click="reset"
          />
          <Button type="submit" :label="t('Apply')" :disabled="loading || hasInvalidDates || invalidRange" />
        </div>
      </form>
    </component>
  </div>
</template>
