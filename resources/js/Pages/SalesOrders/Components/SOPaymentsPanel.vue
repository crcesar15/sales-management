<script setup lang="ts">
import { toTypedSchema } from "@vee-validate/yup";
import { router } from "@inertiajs/vue3";
import moment from "moment-timezone";
import { Button, Checkbox, InputText, useToast } from "primevue";
import { useForm } from "vee-validate";
import { computed, nextTick, onMounted, onUnmounted, shallowRef, useId, useTemplateRef, watch } from "vue";
import { useI18n } from "vue-i18n";
import { boolean, mixed, object, string } from "yup";
import { route } from "ziggy-js";
import { useCurrencyFormatter } from "@/Composables/useCurrencyFormatter";
import type { AdminCollectionContext } from "@/Types/sales-order-types";
import { collectionQuote } from "@/Utils/collectionQuote";
import { formatSaleAmount, MAX_AMOUNT, saleAmount, saleDecimal } from "@/Utils/salesOrderTotals";
import SaleCollectionDialog from "./SaleCollectionDialog.vue";

const props = defineProps<{
  saleId: number;
  balance: string;
  collection: AdminCollectionContext;
  disabled?: boolean;
}>();

const emit = defineEmits<{ pendingChange: [saleId: number, pending: boolean] }>();
const { t } = useI18n();
const toast = useToast();
const { currencyCode } = useCurrencyFormatter();
const precision = computed(() => props.collection.monetary_precision);
const settled = computed(() => saleDecimal(props.balance).lte(0));
const quote = computed(() => collectionQuote(props.balance, precision.value));
const money = (amount: string) => formatSaleAmount(amount, currencyCode, precision.value);
const normalizeAmount = (value: string) => value.trim().replace(",", ".");
const proofLimit = 5 * 1024 * 1024;

type Method = "cash" | "qr";
interface Payload {
  operation_id: string;
  payment_method: Method;
  amount: string;
  effective_business_date: string;
  tendered_amount?: string;
  effective_at?: string;
  qr_confirmed?: true;
  reference?: string;
  proof?: File;
}

function validAmount(value: string | undefined) {
  const normalized = normalizeAmount(value ?? "");
  if (!/^\d{1,10}(?:\.\d{1,6})?$/.test(normalized)) return null;
  const amount = saleAmount(normalized);
  return amount?.gt(0) && amount.decimalPlaces() <= precision.value ? amount : null;
}

const clockFormat = "YYYY-MM-DD HH:mm:ss";
function effectiveTimestamp(date: string, time: string) {
  const parts = /^((?:[01]\d|2[0-3]):[0-5]\d(?::[0-5]\d)?)(Z|(?!-00:00)[+-](?:(?:0\d|1[0-3]):[0-5]\d|14:00))?$/.exec(time);
  if (!parts || !validDate(date)) return null;
  const [, clock, knownOffset] = parts;
  const local = `${date} ${clock.length === 5 ? `${clock}:00` : clock}`;
  if (knownOffset) return moment.parseZone(`${local}${knownOffset}`, `${clockFormat}Z`, true);

  const zone = moment.tz.zone(props.collection.business_timezone);
  const wall = moment.utc(local, clockFormat, true);
  if (!zone || !wall.isValid()) return null;

  // Try the zone's actual offsets and round-trip the wall time. A skipped or
  // repeated local time has zero or multiple matches; never guess an offset.
  const matches = [...new Set(zone.offsets)].map((offset) => wall.valueOf() + offset * 60_000)
    .filter((instant) => moment.tz(instant, zone.name).format(clockFormat) === wall.format(clockFormat));
  if (matches.length !== 1) return null;
  const instant = moment.tz(matches[0], zone.name);
  const offset = instant.utcOffset();
  return Number.isInteger(offset) && Math.abs(offset) <= 14 * 60 ? instant : null;
}

const dateFormat = "YYYY-MM-DD";
function validDate(date: string) {
  return /^[1-9]\d{3}-\d{2}-\d{2}$/.test(date) && moment.utc(date, dateFormat, true).isValid();
}

function exceedsReceiptLimit(value: string | undefined) {
  const normalized = normalizeAmount(value ?? "");
  return /^\d+(?:\.\d+)?$/.test(normalized) && saleDecimal(normalized).gt(MAX_AMOUNT);
}

const limitError = () => t("This amount exceeds the per-payment limit. Split the payment.");
const precisionError = () => t("Enter a positive amount with up to {precision} decimal places.", { precision: precision.value });
const amountRule = string().defined().test("amount", function (value) {
  return validAmount(value) !== null || this.createError({ message: exceedsReceiptLimit(value) ? limitError() : precisionError() });
});
const schema = toTypedSchema(object({
  payment_method: mixed<Method>().oneOf(["cash", "qr"]).defined().test("available", () => t("Only a distinct QR receipt can be recorded on a settled sale."),
    (value) => value === "qr" || !settled.value),
  amount: amountRule.test("cash-limit", () => t("Cash cannot exceed the amount to collect."), (value, { parent }) => {
    const amount = validAmount(value);
    return parent.payment_method !== "cash" || !amount || amount.lte(quote.value);
  }),
  tendered_amount: string().defined().when("payment_method", {
    is: "cash",
    then: (rule) => rule.test("tender", function (value, { parent }) {
      const amount = validAmount(parent.amount);
      if (!amount && value === parent.amount) return true; // An invalid mirrored amount is one error.
      const tendered = validAmount(value);
      if (!tendered) return this.createError({ message: exceedsReceiptLimit(value) ? limitError() : precisionError() });
      return !amount || tendered.gte(amount) || this.createError({
        message: t("Cash tender must cover the amount to collect. Edit the amount or complete the tender."),
      });
    }),
  }),
  qr_confirmed: boolean().defined().test("confirmation", () => t("Confirm that the QR payment was received"),
    (value, { parent }) => parent.payment_method !== "qr" || value),
  effective_business_date: string().defined()
    .test("date", () => t("Enter a valid effective date."), validDate)
    .test("not-future", () => t("The effective date cannot be in the future."), (value) =>
      !validDate(value) || value <= moment().tz(props.collection.business_timezone).format(dateFormat)),
  effective_at: string().defined().test("effective-time", () => t("Enter a valid, unambiguous receipt time, include the known offset if needed, or leave it blank."),
    (value, { parent }) => !value || !validDate(parent.effective_business_date) || effectiveTimestamp(parent.effective_business_date, value) !== null)
    .test("not-future", () => t("The effective time cannot be in the future."), (value, { parent }) => {
      const instant = value ? effectiveTimestamp(parent.effective_business_date, value) : null;
      return instant === null || !instant.isAfter();
    }),
  reference: string().defined().max(255, () => t("Use 255 characters or fewer for the reference.")),
  proof: mixed<File>().nullable().defined().test("proof", () => t("Choose a JPG, PNG or PDF file no larger than 5 MiB."), (file) =>
    file === null || (file.size <= proofLimit && /\.(jpe?g|png|pdf)$/i.test(file.name))),
}));

function initialValues() {
  return {
    payment_method: settled.value ? "qr" as const : "cash" as const,
    amount: settled.value ? "" : quote.value,
    tendered_amount: settled.value ? "" : quote.value,
    qr_confirmed: false,
    effective_business_date: props.collection.effective_business_date ?? "",
    effective_at: "",
    reference: "",
    proof: null,
  };
}

const { errors: clientErrors, values, handleSubmit, isSubmitting, resetForm, setFieldError, setFieldValue, validateField } = useForm({
  validationSchema: schema,
  initialValues: initialValues(),
});

const visible = shallowRef(false);
const processing = shallowRef(false);
const uncertain = shallowRef(false);
const pending = shallowRef<Payload | null>(null);
const formError = shallowRef("");
const serverErrors = shallowRef<Partial<Record<Field, string>>>({});
const errors = computed(() => ({
  ...clientErrors.value,
  ...(exceedsReceiptLimit(values.amount) ? { amount: limitError() } : {}),
  ...serverErrors.value,
}));
const locked = computed(() => processing.value || uncertain.value);
const cash = computed(() => values.payment_method === "cash");
const uid = useId();
const form = useTemplateRef<HTMLFormElement>("form");
const proofInput = useTemplateRef<HTMLInputElement>("proofInput");
const status = useTemplateRef<HTMLElement>("status");
let operationId: string | undefined;
let customTender = false;

const amountSummary = computed(() => {
  const amount = validAmount(values.amount);
  const tender = validAmount(values.tendered_amount);
  const balance = saleDecimal(props.balance);
  const maximum = saleDecimal(quote.value);
  if (!amount || (cash.value && amount.gt(maximum))) return null;
  const applied = amount.lt(balance) ? amount : balance;
  const rounding = (amount.lt(maximum) ? amount : maximum).minus(applied);
  return {
    received: amount.toFixed(),
    applied: applied.toFixed(),
    outstanding: balance.minus(applied).toFixed(),
    rounding: rounding.gt(0) ? rounding.toFixed() : null,
    excess: amount.gt(maximum) ? amount.minus(maximum).toFixed() : null,
    change: cash.value && tender?.gte(amount) ? tender.minus(amount).toFixed() : null,
  };
});

function open() {
  if (!pending.value) {
    resetForm({ values: initialValues() });
    operationId = undefined;
    customTender = false;
    formError.value = "";
    serverErrors.value = {};
  }
  visible.value = true;
}

function focusDialog() {
  void nextTick(() => {
    if (uncertain.value) {
      status.value?.focus();
      return;
    }
    const input = form.value?.querySelector<HTMLInputElement>(`[id="${fieldId("amount")}"]`);
    input?.focus({ preventScroll: true });
    input?.select();
  });
}

function restoreFocus() {
  const trigger = document.getElementById(`${uid}-trigger`);
  (trigger?.getClientRects().length ? trigger : document.getElementById(`payment-history-${props.saleId}`))?.focus();
}

function setMethod(method: Method) {
  if (values.payment_method === method) return;
  customTender = false;
  setFieldValue("payment_method", method, false);
  setFieldValue("amount", method === "cash" ? quote.value : "", false);
  setFieldValue("tendered_amount", method === "cash" ? quote.value : "", false);
  setFieldValue("qr_confirmed", false, false);
  for (const field of ["payment_method", "amount", "tendered_amount", "qr_confirmed"] as const) {
    setFieldError(field, undefined);
    clearServerError(field);
  }
}

function clearServerError(field: Field) {
  if (!serverErrors.value[field]) return;
  const remaining = { ...serverErrors.value };
  delete remaining[field];
  serverErrors.value = remaining;
}

function confirmQr(value: unknown) {
  clearServerError("qr_confirmed");
  setFieldValue("qr_confirmed", Boolean(value));
}

type TextField = "amount" | "tendered_amount" | "effective_business_date" | "effective_at" | "reference";
function updateText(field: TextField, value: string | undefined) {
  const text = value ?? "";
  if (values[field] !== text) clearServerError(field);
  setFieldValue(field, text, Boolean(clientErrors.value[field]));
  if (field === "amount") {
    if (cash.value && !customTender) {
      clearServerError("tendered_amount");
      setFieldValue("tendered_amount", text, Boolean(clientErrors.value.tendered_amount));
    }
    if (!cash.value && values.qr_confirmed) setFieldValue("qr_confirmed", false, false);
  }
  if (field === "tendered_amount") customTender = true;
  if (field === "effective_business_date" && values.effective_at && errors.value.effective_at) void validateField("effective_at");
}

function setProof(event: Event) {
  const input = event.target as HTMLInputElement;
  clearServerError("proof");
  setFieldValue("proof", input.files?.[0] ?? null);
}

function removeProof() {
  if (proofInput.value) proofInput.value.value = "";
  clearServerError("proof");
  setFieldValue("proof", null);
  proofInput.value?.focus();
}

const fieldOrder = ["payment_method", "amount", "tendered_amount", "qr_confirmed", "effective_business_date", "effective_at", "reference", "proof"] as const;
type Field = typeof fieldOrder[number];
const fieldId = (field: Field) => `${uid}-${field}`;
const errorId = (field: Field) => `${fieldId(field)}-error`;
const describedBy = (field: Field, help?: string) => [help, errors.value[field] ? errorId(field) : null].filter(Boolean).join(" ") || undefined;

async function invalid(fields: Partial<Record<Field, string | undefined>>) {
  const controls = fieldOrder.filter((field) => fields[field]);
  if (!controls.length) return;
  toast.add({ severity: "error", summary: t("{count} fields need attention", controls.length), life: 3000 });
  await nextTick();
  const first = controls[0] === "payment_method"
    ? form.value?.querySelector<HTMLElement>('input[type="radio"]:checked')
    : form.value?.querySelector<HTMLElement>(`[id="${fieldId(controls[0])}"]`);
  first?.scrollIntoView({ block: "center" });
  first?.focus({ preventScroll: true });
}

function reject(errors: Record<string, unknown>, replay: boolean): Partial<Record<Field, string>> | undefined {
  const message = (value: unknown) => typeof value === "string" ? value : Array.isArray(value) && typeof value[0] === "string" ? value[0] : undefined;
  const fields = Object.fromEntries(fieldOrder.flatMap((field) => {
    const detail = message(errors[field]);
    return detail ? [[field, detail]] : [];
  }));
  const detail = Object.entries(errors).find(([field]) => !fieldOrder.some((key) => key === field))?.[1];
  // A replay can fail before the server checks the original operation. That
  // does not prove the earlier attempt failed; keep its snapshot locked.
  if (replay) {
    formError.value = Object.values(fields)[0] ?? message(detail) ?? "";
    markUncertain();
    return;
  }
  pending.value = null;
  uncertain.value = false;
  formError.value = message(detail) ?? (Object.keys(fields).length ? "" : t("The collection was rejected. Review the details and try again."));
  serverErrors.value = fields;
  return fields;
}

function markUncertain() {
  uncertain.value = true;
  nextTick(() => status.value?.focus());
}

function send(payload: Payload) {
  if (processing.value) return;
  const replay = uncertain.value;
  formError.value = "";
  serverErrors.value = {};
  let handled = false;
  let rejectedFields: Partial<Record<Field, string>> | undefined;
  const lost = () => {
    handled = true;
    markUncertain();
    return false;
  };
  router.post(route("sales-orders.pay", props.saleId), { ...payload }, {
    preserveState: true,
    preserveScroll: true,
    forceFormData: Boolean(payload.proof),
    onStart: () => {
      pending.value = payload;
      processing.value = true;
    },
    onSuccess: (page) => {
      const order = page.props.order as { id?: number } | undefined;
      if (!/^SalesOrders\/(Edit|Show)\/Index$/.test(page.component) || order?.id !== props.saleId) return lost();
      handled = true;
      pending.value = null;
      uncertain.value = false;
      visible.value = false;
      toast.add({ severity: "success", summary: t("Success"), detail: t("Payment recorded successfully"), life: 3000 });
    },
    onError: (errors) => {
      handled = true;
      rejectedFields = reject(errors, replay);
    },
    onHttpException: (response) => {
      if (response.status !== 422) return lost();
      handled = true;
      const errors = response.data && typeof response.data === "object" ? response.data.errors : undefined;
      rejectedFields = reject(errors && typeof errors === "object" ? Object.fromEntries(Object.entries(errors)) : {}, replay);
      return false;
    },
    onNetworkError: lost,
    onCancel: lost,
    onFinish: () => {
      processing.value = false;
      if (!handled) markUncertain();
      if (rejectedFields) void invalid(rejectedFields);
    },
  });
}

const submit = handleSubmit((draft) => {
  if (locked.value || !props.collection.can_collect) return;
  const instant = draft.effective_at ? effectiveTimestamp(draft.effective_business_date, draft.effective_at) : null;
  if (draft.effective_at && !instant) return;
  operationId ??= crypto.randomUUID();
  const reference = draft.reference.trim();
  send({
    operation_id: operationId,
    payment_method: draft.payment_method,
    amount: normalizeAmount(draft.amount),
    effective_business_date: draft.effective_business_date,
    ...(draft.payment_method === "cash" ? { tendered_amount: normalizeAmount(draft.tendered_amount) } : { qr_confirmed: true as const }),
    ...(instant ? { effective_at: instant.format("YYYY-MM-DD[T]HH:mm:ssZ") } : {}),
    ...(reference ? { reference } : {}),
    ...(draft.proof ? { proof: draft.proof } : {}),
  });
}, ({ errors }) => void invalid(errors));

function warnOnUnload(event: BeforeUnloadEvent) {
  event.preventDefault();
  event.returnValue = true;
}

watch(pending, (request) => {
  emit("pendingChange", props.saleId, request !== null);
  if (request) window.addEventListener("beforeunload", warnOnUnload);
  else window.removeEventListener("beforeunload", warnOnUnload);
});

let removeNavigationGuard: (() => void) | undefined;
onMounted(() => {
  removeNavigationGuard = router.on("before", ({ detail: { visit } }) => {
    if (!pending.value) return;
    const collectionUrl = new URL(route("sales-orders.pay", props.saleId), window.location.href);
    if (visit.method === "post" && visit.url.href === collectionUrl.href) return;
    return window.confirm(t("This collection has not been reconciled. Leave without keeping the pending attempt?"));
  });
});
onUnmounted(() => {
  removeNavigationGuard?.();
  window.removeEventListener("beforeunload", warnOnUnload);
});

const evidenceFields = computed<{ key: TextField; label: string; help?: string }[]>(() => [
  { key: "effective_business_date", label: `${t("Effective date")} *`, help: t("Business time zone: {zone}", { zone: props.collection.business_timezone }) },
  { key: "effective_at", label: `${t("Receipt time")} (${t("Optional")})`, help: t("Use HH:mm or HH:mm:ss in the displayed time zone. If the receipt shows a different UTC offset, include it (e.g. 14:30-04:00). Leave blank if unknown.") },
  { key: "reference", label: `${t("Reference")} (${t("Optional")})` },
]);
</script>

<template>
  <Button
    v-if="collection.can_collect || pending"
    :id="`${uid}-trigger`" type="button" icon="fa fa-credit-card" outlined class="min-h-11"
    :label="t(pending ? 'Resolve pending collection' : 'Record Payment')" :disabled="disabled || processing" @click="open"
  />
  <SaleCollectionDialog
    v-model:visible="visible" :processing="processing"
    @show="focusDialog" @after-hide="restoreFocus"
  >
    <form ref="form" novalidate class="flex min-w-0 flex-col gap-4" @submit.prevent>
      <div v-if="uncertain || formError" ref="status" tabindex="-1" :autofocus="uncertain" role="alert" class="rounded-md border border-surface-300 p-3 dark:border-surface-600">
        <p v-if="uncertain">{{ t("The collection result is unknown. Retry the same attempt to check it. Do not collect again.") }}</p>
        <p v-if="formError" class="wrap-break-word">{{ t(formError) }}</p>
      </div>
      <div class="rounded-md border border-surface-200 p-3 dark:border-surface-700">
        <p class="m-0 font-semibold">{{ t("Sale #{id}", { id: saleId }) }}</p>
        <dl class="mt-2 grid grid-cols-[minmax(0,1fr)_auto] gap-x-4 gap-y-1 tabular-nums wrap-anywhere">
          <dt>{{ t("Original outstanding balance") }}</dt><dd class="text-right font-semibold">{{ money(balance) }}</dd>
          <template v-if="!settled && !saleDecimal(quote).eq(balance)">
            <dt>{{ t("Rounded amount to settle") }}</dt><dd class="text-right">{{ money(quote) }}</dd>
          </template>
        </dl>
      </div>
      <fieldset :disabled="locked || !collection.can_collect" class="flex min-w-0 flex-col gap-4">
        <p class="text-sm text-surface-600 dark:text-surface-300">{{ t("* Required fields") }}</p>
        <fieldset class="flex flex-col gap-1">
          <legend class="mb-1 text-sm font-medium">{{ t("Payment Method") }} *</legend>
          <div class="flex flex-wrap gap-3">
            <label v-for="method in settled && !cash ? (['qr'] as const) : (['cash', 'qr'] as const)" :key="method" class="inline-flex min-h-11 min-w-11 cursor-pointer items-center gap-2 rounded-md border border-surface-300 px-3 dark:border-surface-600">
              <input
                :id="method === (settled ? 'qr' : 'cash') ? fieldId('payment_method') : undefined"
                type="radio" :name="`${uid}-method`" :value="method" :checked="values.payment_method === method"
                required :disabled="method === 'cash' && settled" :aria-invalid="Boolean(errors.payment_method)"
                :aria-describedby="describedBy('payment_method')" class="accent-primary focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary"
                @change="setMethod(method)"
              />
              {{ t(method === "cash" ? "Cash" : "QR") }}
            </label>
          </div>
          <small v-if="errors.payment_method" :id="errorId('payment_method')" class="text-red-700 dark:text-red-300">
            <i class="fa fa-circle-exclamation" aria-hidden="true" /> {{ t(errors.payment_method) }}
          </small>
        </fieldset>
        <p v-if="!cash && settled" class="rounded-md border border-surface-300 p-3 dark:border-surface-600">
          {{ t("This sale is already paid. Only record a different successful QR transaction. Its full amount will be pending return.") }}
        </p>
        <div v-for="field in (cash ? (['amount', 'tendered_amount'] as const) : (['amount'] as const))" :key="field" class="flex flex-col gap-1">
          <label :for="fieldId(field)" class="text-sm font-medium">
            {{ t(field === "tendered_amount" ? "Cash tendered" : cash ? "Amount to collect" : "Actual QR amount received") }} ({{ currencyCode }}) *
          </label>
          <InputText
            :id="fieldId(field)" :model-value="values[field]" :autofocus="field === 'amount' && !uncertain" inputmode="decimal" autocomplete="off" required class="min-h-11 w-full min-w-0"
            :invalid="Boolean(errors[field])" :aria-invalid="Boolean(errors[field])" :aria-describedby="describedBy(field)"
            @update:model-value="updateText(field, $event)" @blur="validateField(field)"
          />
          <small v-if="errors[field]" :id="errorId(field)" class="text-red-700 dark:text-red-300">
            <i class="fa fa-circle-exclamation" aria-hidden="true" /> {{ t(errors[field]) }}
          </small>
        </div>
        <dl v-if="amountSummary && !uncertain" class="grid grid-cols-[minmax(0,1fr)_auto] gap-x-4 gap-y-1 rounded-md border border-surface-200 p-3 tabular-nums wrap-anywhere dark:border-surface-700" aria-live="polite">
          <template v-if="cash">
            <dt>{{ t("Change due") }}</dt><dd class="text-right font-semibold">{{ amountSummary.change === null ? "—" : money(amountSummary.change) }}</dd>
          </template>
          <dt>{{ t("Amount applied") }}</dt><dd class="text-right">{{ money(amountSummary.applied) }}</dd>
          <template v-if="amountSummary.rounding !== null">
            <dt>{{ t("Collection rounding") }}</dt><dd class="text-right">{{ money(amountSummary.rounding) }}</dd>
          </template>
          <dt>{{ t("Balance after this collection") }}</dt><dd class="text-right">{{ money(amountSummary.outstanding) }}</dd>
          <template v-if="amountSummary.excess !== null">
            <dt>{{ t("Excess pending return") }}</dt><dd class="text-right font-semibold">{{ money(amountSummary.excess) }}</dd>
          </template>
        </dl>
        <div v-if="!cash" class="flex flex-col gap-1">
          <div class="flex min-h-11 items-center gap-2">
            <Checkbox
              :input-id="fieldId('qr_confirmed')" :model-value="values.qr_confirmed" binary :disabled="locked"
              :invalid="Boolean(errors.qr_confirmed)"
              :pt="{ input: { 'aria-required': 'true', 'aria-invalid': Boolean(errors.qr_confirmed), 'aria-describedby': describedBy('qr_confirmed', `${uid}-qr-help`) } }"
              @update:model-value="confirmQr"
            />
            <label :for="fieldId('qr_confirmed')" class="flex min-h-11 cursor-pointer items-center text-sm font-medium">
              {{ amountSummary ? t("I verified that {amount} was received successfully via QR.", { amount: money(amountSummary.received) }) : t("I verified a successful QR receipt.") }} *
            </label>
          </div>
          <small :id="`${uid}-qr-help`" class="text-surface-600 dark:text-surface-300">{{ t("Check the account or provider. A claim, reference or attachment is not confirmation.") }}</small>
          <small v-if="errors.qr_confirmed" :id="errorId('qr_confirmed')" class="text-red-700 dark:text-red-300">
            <i class="fa fa-circle-exclamation" aria-hidden="true" /> {{ t(errors.qr_confirmed) }}
          </small>
        </div>
        <div v-for="{ key, label, help } in evidenceFields" :key="key" class="flex flex-col gap-1">
          <label :for="fieldId(key)" class="text-sm font-medium">{{ label }}</label>
          <InputText
            :id="fieldId(key)" :type="key === 'effective_business_date' ? 'date' : 'text'" :model-value="values[key]"
            class="min-h-11 w-full min-w-0" :required="key === 'effective_business_date'" :maxlength="key === 'reference' ? 255 : undefined"
            :invalid="Boolean(errors[key])" :aria-invalid="Boolean(errors[key])" :aria-describedby="describedBy(key, help ? `${fieldId(key)}-help` : undefined)"
            @update:model-value="updateText(key, $event)" @blur="validateField(key)"
          />
          <small v-if="help" :id="`${fieldId(key)}-help`" class="text-surface-600 dark:text-surface-300">{{ help }}</small>
          <small v-if="errors[key]" :id="errorId(key)" class="text-red-700 dark:text-red-300">
            <i class="fa fa-circle-exclamation" aria-hidden="true" /> {{ t(errors[key]) }}
          </small>
        </div>
        <div class="flex min-w-0 flex-col gap-1">
          <label :for="fieldId('proof')" class="text-sm font-medium">{{ t("Proof of payment") }} ({{ t("Optional") }})</label>
          <input
            :id="fieldId('proof')" ref="proofInput" type="file" accept=".jpg,.jpeg,.png,.pdf"
            class="min-h-11 w-full min-w-0 rounded-md border border-surface-300 p-2 file:me-2 file:cursor-pointer file:rounded-sm file:border-0 file:bg-surface-100 file:px-2 file:py-1 file:text-surface-900 dark:border-surface-600 dark:file:bg-surface-800 dark:file:text-surface-0"
            :class="{ 'border-red-600 dark:border-red-400': errors.proof }"
            :aria-invalid="Boolean(errors.proof)" :aria-describedby="describedBy('proof', `${uid}-proof-help`)" @change="setProof"
          />
          <small :id="`${uid}-proof-help`" class="text-surface-600 dark:text-surface-300">{{ t("One JPG, PNG or PDF, up to 5 MiB.") }}</small>
          <span v-if="uncertain && pending?.proof" class="text-sm wrap-anywhere">{{ pending.proof.name }}</span>
          <small v-if="errors.proof" :id="errorId('proof')" class="text-red-700 dark:text-red-300">
            <i class="fa fa-circle-exclamation" aria-hidden="true" /> {{ t(errors.proof) }}
          </small>
          <Button v-if="values.proof" type="button" :disabled="locked" severity="secondary" text class="min-h-11 self-start" :label="t('Remove attachment')" @click="removeProof" />
        </div>
      </fieldset>
    </form>
    <template #footer>
      <div class="flex w-full flex-col-reverse gap-2 sm:flex-row sm:justify-end">
        <Button type="button" class="min-h-11" :label="t(uncertain ? 'Close' : 'Cancel')" severity="secondary" outlined :disabled="processing" @click="visible = false" />
        <Button
          v-if="uncertain && pending" type="button" class="min-h-11" :label="t('Retry same collection')" :loading="processing" :disabled="processing"
          @click="send(pending)"
        />
        <Button
          v-else type="button" class="min-h-11" :label="t(cash ? 'Confirm cash collection' : 'Record QR collection')"
          :loading="processing" :disabled="processing || isSubmitting || !collection.can_collect" @click="submit()"
        />
      </div>
    </template>
  </SaleCollectionDialog>
</template>
