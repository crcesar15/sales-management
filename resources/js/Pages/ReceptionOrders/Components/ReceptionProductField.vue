<script setup lang="ts">
import { DatePicker, InputNumber, InputText } from "primevue";
import { computed, nextTick } from "vue";
import moment from "moment-timezone";
import { useDatetimeFormatter } from "@composables/useDatetimeFormatter";
import ReceptionFieldError from "./ReceptionFieldError.vue";
import type { ProductIssue } from "./receptionProducts";

const { id, label, value, type = "text", name, errorContext, issue, min, max, required, disabled, inactive, incomplete = false, compact, placeholder } = defineProps<{
  id: string;
  label: string;
  value: string;
  type?: "text" | "number" | "date";
  name?: string;
  errorContext?: string;
  issue?: ProductIssue;
  min?: number;
  max?: number;
  required?: boolean;
  disabled?: boolean;
  inactive?: boolean;
  incomplete?: boolean;
  compact?: boolean;
  placeholder?: string;
}>();

const emit = defineEmits<{ input: [value: string, badInput: boolean] }>();

function update(event: Event) {
  const input = event.target as HTMLInputElement;
  emit("input", input.value, input.validity.badInput);
}

const { datePickerFormat, parseDateOnly, toDateOnly } = useDatetimeFormatter();
const expectedDateFormat = computed(() => datePickerFormat.value.toUpperCase().replace("YY", "YYYY"));
// Keep the calendar on the last valid date while an incomplete edit is in progress.
const dateValue = computed<Date | null>((previous) => type === "date" ? (incomplete ? previous ?? null : parseDateOnly(value)) : null);
const dateText = computed(() => incomplete ? value : dateValue.value ? moment(dateValue.value).format(expectedDateFormat.value) : "");

// Keep partial fractions as text: PrimeVue discards a leading dot or treats a comma as grouping.
function captureFraction(event: KeyboardEvent | ClipboardEvent) {
  if (type !== "number" || !(event.target instanceof HTMLInputElement)) return;
  const input = event.target;
  const text = event instanceof KeyboardEvent ? event.key : event.clipboardData?.getData("text/plain");
  if (!text || !/[.,]/.test(text)) return;
  event.preventDefault();
  event.stopPropagation();
  const start = input.selectionStart ?? 0;
  const end = input.selectionEnd ?? start;
  const draft = input.value.slice(0, start) + text.replace(",", ".") + input.value.slice(end);
  if (!/^-?\d*\.\d*$/.test(draft)) return;
  const normalized = draft.replace(/^\./, "0.");
  input.value = normalized;
  const caret = start + text.length + normalized.length - draft.length;
  input.setSelectionRange(caret, caret);
  update(event);
}

function captureDraft(event: Event) {
  // Mobile keyboards can dispatch native input without PrimeVue's keypress event.
  if (type === "number" && event.target instanceof HTMLInputElement) {
    if (event.target.value.includes(",")) event.target.value = event.target.value.replaceAll(",", ".");
    return update(event);
  }
  if (type !== "date" || !(event.target instanceof HTMLInputElement)) return;
  // Own only native typing. PrimeVue parses partial dates and can accept a valid prefix of pasted text.
  event.stopPropagation();
  const raw = event.target.value;
  if (!raw) {
    emit("input", "", false);
    return;
  }
  const parsed = moment(raw, expectedDateFormat.value, true);
  emit("input", parsed.isValid() ? parsed.format("YYYY-MM-DD") : raw, !parsed.isValid());
}

function updateDateModel(date: Date | (Date | null)[] | null | undefined) {
  if (!Array.isArray(date)) emit("input", toDateOnly(date) ?? "", false);
}

// Use the calendar trigger on click, not on programmatic focus after validation.
function openExpiryCalendar(event: MouseEvent) {
  const input = event.target;
  if (!(input instanceof HTMLInputElement) || input.getAttribute("aria-expanded") === "true") return;
  input.parentElement?.querySelector<HTMLButtonElement>(".p-datepicker-dropdown")?.click();
}

function restoreAfterBlur({ originalEvent }: { originalEvent: Event }) {
  const input = originalEvent.target;
  // PrimeVue writes its formatted calendar value after emitting blur, even for an incomplete draft.
  nextTick(() => {
    if (input instanceof HTMLInputElement && input.value !== dateText.value) input.value = dateText.value;
  });
}
</script>

<template>
  <div class="grid min-w-0 gap-1" :class="{ 'compact-field': compact }">
    <div v-if="!inactive" class="field-caption">
      <label :for="id" :class="{ 'column-label': compact }" class="text-sm font-medium">{{ label }}</label>
      <ReceptionFieldError
        :id="`${id}-error`" :label="name ?? (errorContext ? `${label} · ${errorContext}` : label)"
        :message="issue?.message" :missing="!!issue?.missingLabel" :disabled="disabled"
      />
    </div>
    <div class="product-control flex min-w-0" @input.capture="captureDraft" @keypress.capture="captureFraction" @paste.capture="captureFraction">
      <DatePicker
        v-if="type === 'date'"
        :input-id="inactive ? undefined : id"
        :model-value="dateValue"
        :date-format="datePickerFormat"
        :placeholder="placeholder ?? expectedDateFormat"
        :required="required"
        :disabled="disabled || inactive"
        :invalid="!!issue"
        :aria-label="name"
        :show-on-focus="false"
        show-icon fluid
        class="w-full min-w-0"
        input-class="min-h-11 min-w-0 px-1!"
        panel-class="max-w-[calc(100vw-1rem)]"
        :pt="{
          pcInputText: { root: { value: dateText, inputmode: 'text', 'aria-describedby': issue && !inactive ? `${id}-error` : undefined } },
          dropdown: { class: 'min-h-11 w-11! shrink-0' },
        }"
        @click="openExpiryCalendar"
        @update:model-value="updateDateModel"
        @blur="restoreAfterBlur"
      />
      <!-- Expose limits without clamping the draft on blur. productIssues validates whole units. -->
      <InputNumber
        v-else-if="type === 'number'"
        :input-id="inactive ? undefined : id"
        :model-value="value === '' ? null : Number(value)"
        :use-grouping="false" :format="false" :max-fraction-digits="20" locale="en-US"
        :required="required" :disabled="disabled" :invalid="!!issue" :aria-label="name"
        class="w-full min-w-0 flex-1" input-class="min-h-11 w-full min-w-0 px-2! text-right tabular-nums"
        :pt="{ pcInputText: { root: {
          value, 'aria-valuemin': min, 'aria-valuemax': max,
          'aria-invalid': issue ? 'true' : undefined,
          'aria-describedby': issue && !inactive ? `${id}-error` : undefined,
        } } }"
        @input="emit('input', String($event.value ?? ''), false)"
      />
      <InputText
        v-else
        :id="inactive ? undefined : id"
        :model-value="value"
        :required="required"
        :disabled="disabled"
        :invalid="!!issue"
        :aria-invalid="issue ? 'true' : undefined"
        :aria-label="name"
        :aria-describedby="issue ? `${id}-error` : undefined"
        :placeholder="placeholder"
        class="min-h-11 w-full min-w-0 flex-1"
        @input="update"
      />
    </div>
  </div>
</template>

<style scoped>
.field-caption { display: flex; min-height: 1.5rem; align-items: center; gap: .25rem; }
.lot-field { grid-row: span 2; grid-template-rows: subgrid; row-gap: 0; }
.lot-field .field-caption { grid-row: 1; padding-bottom: .25rem; }
.lot-field .product-control { grid-row: 2; }

@container reception-products (width < 46rem) {
  .lot-field { padding-bottom: .75rem; }
}

@container reception-products (min-width: 46rem) {
  .compact-field { grid-template-columns: minmax(0,1fr); align-items: center; }
  .compact-field .field-caption:not(:has(.error-help-trigger)) { position: absolute; min-height: 0; }
  .column-label {
    position: absolute;
    width: 1px;
    height: 1px;
    overflow: hidden;
    clip-path: inset(50%);
    white-space: nowrap;
  }
}
</style>
