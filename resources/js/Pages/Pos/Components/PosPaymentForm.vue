<script setup lang="ts">
import { toTypedSchema } from "@vee-validate/yup";
import Decimal from "decimal.js";
import { Button, Checkbox, InputText, Message, useToast } from "primevue";
import { computed, nextTick, ref, useTemplateRef, watch } from "vue";
import { useForm } from "vee-validate";
import { useI18n } from "vue-i18n";
import { boolean, mixed, object, string } from "yup";
import { useCurrencyFormatter } from "@composables/useCurrencyFormatter";
import type { PosPaymentMode, PosPaymentPayload } from "@/Types/pos";
import { formatSaleAmount, MAX_AMOUNT, saleDecimal } from "@/Utils/salesOrderTotals";
import PosPaymentMethodSelector from "./PosPaymentMethodSelector.vue";

const props = defineProps<{
  quote: string;
  precision: number;
  processing: boolean;
  disabled?: boolean;
  locked?: boolean;
  serverError?: string;
  serverErrors?: Record<string, string>;
}>();

const emit = defineEmits<{
  submit: [payload: PosPaymentPayload];
  qrReported: [];
}>();

const { t } = useI18n();
const { currencyCode } = useCurrencyFormatter();
const toast = useToast();
const form = useTemplateRef<HTMLFormElement>("form");
const amountDue = computed(() => saleDecimal(props.quote));
const qrWasReported = ref(false);
const maxProofBytes = 5 * 1024 * 1024;

function declaredMoney(input: string | null | undefined): Decimal | null {
  const value = input?.trim().replace(",", ".") ?? "";
  return /^(?:\d+(?:\.\d*)?|\.\d+)$/.test(value) ? saleDecimal(value) : null;
}

function validAmount(amount: Decimal | null): amount is Decimal {
  return amount !== null && amount.gt(0) && amount.lte(MAX_AMOUNT) && amount.decimalPlaces() <= props.precision;
}

function exactCashDefault(): string | null {
  return validAmount(amountDue.value) ? props.quote : null;
}

function moneyField(kind: "cash" | "split" | "tender" | "qr") {
  return string().nullable().test("payment-money", function (value) {
    const mode = this.parent.payment_mode;
    if ((kind === "cash" && mode !== "cash") ||
        ((kind === "split" || kind === "tender") && mode !== "split") ||
        (kind === "qr" && mode === "cash")) return true;
    if (kind === "tender" && !value?.trim()) return true;

    const amount = declaredMoney(value);
    if (amount && amount.decimalPlaces() > props.precision) {
      return this.createError({ message: t("The amount must fit the current monetary precision ({precision} decimal places).", { precision: props.precision }) });
    }
    if (kind === "cash" && amount?.lt(amountDue.value)) {
      return this.createError({ message: t("Cash received must cover the total") });
    }
    if (kind === "split" && amount && (amount.lte(0) || amount.gte(amountDue.value))) {
      return this.createError({ message: t("Cash amount must be between zero and the total") });
    }
    if (!validAmount(amount)) return this.createError({ message: t("Enter a valid monetary amount.") });

    if (kind === "tender") {
      const cash = declaredMoney(this.parent.cash_amount);
      if (validAmount(cash) && amount.lt(cash)) return this.createError({ message: t("Cash tender must cover the amount received.") });
    }
    return true;
  });
}

function referenceField(component: "cash" | "qr") {
  return string().nullable().test("reference-length", function (value) {
    return this.parent.payment_mode === (component === "cash" ? "qr" : "cash") ||
      !value || [...value.trim()].length <= 255 || this.createError({ message: t("Use at most 255 characters for the reference.") });
  });
}

function proofField(component: "cash" | "qr") {
  return mixed<File>().nullable().test("proof-size", function (value) {
    return this.parent.payment_mode === (component === "cash" ? "qr" : "cash") ||
      !value || value.size <= maxProofBytes || this.createError({ message: t("The proof must be 5 MiB or less.") });
  });
}

const schema = toTypedSchema(object({
  payment_mode: string<PosPaymentMode>().required().oneOf(["cash", "qr", "split"]),
  cash_received: moneyField("cash"),
  cash_amount: moneyField("split"),
  split_tender: moneyField("tender"),
  qr_amount: moneyField("qr"),
  cash_reference: referenceField("cash"),
  qr_reference: referenceField("qr"),
  cash_proof: proofField("cash"),
  qr_proof: proofField("qr"),
  qr_confirmed: boolean().required().test("manual-confirmation", function (value) {
    return this.parent.payment_mode === "cash" || value || this.createError({ message: t("Confirm that the QR payment was received") });
  }),
}));

const { defineField, errors, handleSubmit, setErrors, setFieldValue } = useForm({
  validationSchema: schema,
  initialValues: { payment_mode: "cash", cash_received: exactCashDefault(), qr_confirmed: false },
});

const [paymentModeField] = defineField("payment_mode");
const [cashReceived, cashReceivedAttrs] = defineField("cash_received");
const [cashAmount, cashAmountAttrs] = defineField("cash_amount");
const [splitTender, splitTenderAttrs] = defineField("split_tender");
const [qrAmount, qrAmountAttrs] = defineField("qr_amount");
const [cashReference, cashReferenceAttrs] = defineField("cash_reference");
const [qrReference, qrReferenceAttrs] = defineField("qr_reference");
const [cashProof] = defineField("cash_proof");
const [qrProof] = defineField("qr_proof");
const [qrConfirmed, qrConfirmedAttrs] = defineField("qr_confirmed");
const paymentMode = computed<PosPaymentMode>({
  get: () => paymentModeField.value ?? "cash",
  set: (value) => {
    if (!qrWasReported.value || value !== "cash") paymentModeField.value = value;
  },
});

const requiresSplit = computed(() => paymentMode.value !== "split" && amountDue.value.gt(MAX_AMOUNT));
const netCash = computed(() => {
  if (paymentMode.value === "cash") return amountDue.value;
  const cash = declaredMoney(cashAmount.value);
  return validAmount(cash) && cash.lt(amountDue.value) ? cash : null;
});
const cashPreview = computed(() => {
  const net = netCash.value;
  const tender = paymentMode.value === "cash" ? cashReceived.value : splitTender.value;
  const amount = paymentMode.value === "split" && !tender?.trim() ? net : declaredMoney(tender);
  if (!net || !validAmount(amount) || amount.lt(net)) return null;
  return { change: amount.minus(net), net };
});
const expectedQr = computed(() => paymentMode.value === "split"
  ? (netCash.value && amountDue.value.minus(netCash.value))
  : amountDue.value);
const qrDifference = computed(() => {
  const actual = declaredMoney(qrAmount.value);
  return validAmount(actual) && expectedQr.value?.gt(0) ? actual.minus(expectedQr.value) : null;
});
const halfCash = computed(() => amountDue.value.div(2).toDecimalPlaces(props.precision, Decimal.ROUND_FLOOR));
const cashEdited = ref(false);

watch([paymentMode, cashAmount, splitTender, qrAmount, () => props.quote, () => props.precision], () => {
  setFieldValue("qr_confirmed", false, false);
}, { flush: "sync" });
watch(qrConfirmed, (confirmed) => {
  if (!confirmed || qrWasReported.value) return;
  qrWasReported.value = true;
  emit("qrReported");
}, { flush: "sync" });
watch([() => props.quote, () => props.precision], () => {
  if (!cashEdited.value) setFieldValue("cash_received", exactCashDefault(), false);
});

function formatCurrency(amount: Decimal | null): string {
  return formatSaleAmount(amount?.toFixed() ?? null, currencyCode, props.precision);
}

function applyExactCash(): void {
  cashEdited.value = true;
  setFieldValue("cash_received", exactCashDefault());
}

const cashFields = ["cash_received", "cash_amount", "split_tender", "cash_reference", "cash_proof"] as const;
const qrFields = ["qr_amount", "qr_reference", "qr_proof", "qr_confirmed"] as const;
type Field = (typeof cashFields)[number] | (typeof qrFields)[number];

function visibleFields(): readonly Field[] {
  if (paymentMode.value === "cash") return cashFields.filter((field) => field !== "cash_amount" && field !== "split_tender");
  if (paymentMode.value === "qr") return qrFields;
  return [...cashFields.filter((field) => field !== "cash_received"), ...qrFields];
}

function fieldId(field: Field): string {
  return field.replaceAll("_", "-");
}

function errorId(field: Field): string | undefined {
  return errors.value[field] ? `${fieldId(field)}-error` : undefined;
}

function reportInvalid(invalid: Partial<Record<Field, string>>): void {
  const fields = visibleFields().filter((field) => invalid[field]);
  if (!fields.length) return;
  toast.add({ severity: "error", summary: t("{count} fields need attention", fields.length), life: 3000, group: "pos" });
  void nextTick(() => form.value?.querySelector<HTMLElement>(`#${fieldId(fields[0])}`)?.focus());
}

watch(() => props.serverErrors, (serverErrors) => {
  if (!serverErrors) return;
  const invalid = Object.fromEntries(visibleFields().flatMap((field) => {
    const message = serverErrors[field === "split_tender" ? "cash_received" : field];
    return message ? [[field, message]] : [];
  }));
  setErrors(invalid);
  reportInvalid(invalid);
});

function setProof(field: "cash_proof" | "qr_proof", event: Event): void {
  setFieldValue(field, (event.target as HTMLInputElement).files?.[0] ?? null);
}

function removeProof(field: "cash_proof" | "qr_proof"): void {
  const input = form.value?.querySelector<HTMLInputElement>(`#${fieldId(field)}`);
  if (!input) return;
  input.value = "";
  setFieldValue(field, null);
  input.focus();
}

const submit = handleSubmit((values) => {
  if (props.locked || props.processing || props.disabled || requiresSplit.value) return;
  const mode = values.payment_mode;
  const qr = declaredMoney(values.qr_amount);
  if (mode !== "cash" && (!validAmount(qr) || !values.qr_confirmed || !qrDifference.value || qrDifference.value.lt(0))) return;
  const cashReferenceValue = values.cash_reference?.trim();
  emit("submit", {
    payment_mode: mode,
    collection_precision: props.precision,
    cash_received: declaredMoney(mode === "cash" ? values.cash_received : mode === "split" ? values.split_tender : null)?.toFixed() ?? null,
    cash_amount: mode === "split" ? declaredMoney(values.cash_amount)?.toFixed() ?? null : null,
    qr_reference: mode !== "cash" ? values.qr_reference?.trim() || null : null,
    qr_confirmed: mode !== "cash" && values.qr_confirmed,
    ...(mode !== "cash" && qr ? { qr_amount: qr.toFixed(props.precision) } : {}),
    ...(mode !== "qr" && cashReferenceValue ? { cash_reference: cashReferenceValue } : {}),
    ...(mode !== "qr" && values.cash_proof ? { cash_proof: values.cash_proof } : {}),
    ...(mode !== "cash" && values.qr_proof ? { qr_proof: values.qr_proof } : {}),
  });
}, ({ errors: invalid }) => reportInvalid(invalid));
</script>

<template>
  <form ref="form" novalidate @submit.prevent="submit">
    <fieldset class="flex min-w-0 flex-col gap-6" :disabled="processing || locked">
      <PosPaymentMethodSelector v-model="paymentMode" :cash-disabled="qrWasReported" :disabled="processing || locked" />
      <Message v-if="requiresSplit" severity="error" :closable="false">
        {{ t("This amount exceeds the per-payment limit. Split the payment.") }}
      </Message>
      <Message v-if="serverError" severity="error" :closable="false">{{ serverError }}</Message>

      <p v-if="paymentMode === 'split'" class="m-0 text-sm text-surface-700 dark:text-surface-200">
        {{ t("Agree on the split and verify the cash before confirming the QR payment.") }}
      </p>

      <section v-show="paymentMode !== 'qr'" class="flex flex-col gap-4" :aria-label="t('Cash payment')">
        <div v-if="paymentMode === 'cash'" class="flex flex-col gap-3 sm:flex-row sm:items-end">
          <div class="min-w-0 flex-1">
            <label for="cash-received" class="mb-2 block font-medium">{{ t("Cash received") }} ({{ currencyCode }})</label>
            <InputText
              v-model="cashReceived" v-bind="cashReceivedAttrs" id="cash-received"
              inputmode="decimal" aria-required="true" :invalid="Boolean(errors.cash_received)"
              :aria-invalid="Boolean(errors.cash_received)" :aria-describedby="errorId('cash_received')"
              fluid class="min-h-14 text-xl tabular-nums" @input="cashEdited = true"
            />
          </div>
          <Button type="button" :label="t('Exact')" :disabled="requiresSplit" outlined class="min-h-12 sm:min-h-14" @click="applyExactCash" />
        </div>
        <small v-if="paymentMode === 'cash' && errors.cash_received" id="cash-received-error" class="text-red-700 dark:text-red-300">
          <i class="fa fa-circle-exclamation" aria-hidden="true" /> {{ errors.cash_received }}
        </small>
        <div v-if="paymentMode === 'split'">
          <div class="mb-2 flex items-center justify-between gap-2">
            <label for="cash-amount" class="font-medium">{{ t("Cash amount") }} ({{ currencyCode }})</label>
            <Button type="button" :label="t('Half')" :disabled="!validAmount(halfCash)" text class="min-h-12" @click="setFieldValue('cash_amount', halfCash.toFixed(precision))" />
          </div>
          <InputText
            v-model="cashAmount" v-bind="cashAmountAttrs" id="cash-amount"
            inputmode="decimal" aria-required="true" :invalid="Boolean(errors.cash_amount)"
            :aria-invalid="Boolean(errors.cash_amount)" :aria-describedby="errorId('cash_amount')"
            fluid class="min-h-14 text-lg tabular-nums"
          />
          <small v-if="errors.cash_amount" id="cash-amount-error" class="mt-1 block text-red-700 dark:text-red-300">
            <i class="fa fa-circle-exclamation" aria-hidden="true" /> {{ errors.cash_amount }}
          </small>
        </div>
        <div v-if="paymentMode === 'split'">
          <label for="split-tender" class="mb-2 block font-medium">{{ t("Cash tendered (optional)") }} ({{ currencyCode }})</label>
          <InputText
            v-model="splitTender" v-bind="splitTenderAttrs" id="split-tender" inputmode="decimal"
            :invalid="Boolean(errors.split_tender)" :aria-invalid="Boolean(errors.split_tender)"
            :aria-describedby="errorId('split_tender')" fluid class="min-h-14 tabular-nums"
          />
          <small v-if="errors.split_tender" id="split-tender-error" class="mt-1 block text-red-700 dark:text-red-300">
            <i class="fa fa-circle-exclamation" aria-hidden="true" /> {{ errors.split_tender }}
          </small>
        </div>

        <div class="rounded-lg bg-surface-100 p-4 dark:bg-surface-800">
          <div class="flex flex-wrap items-center justify-between gap-x-2">
            <span class="font-medium">{{ t("Change due") }}</span>
            <span class="text-2xl font-bold tabular-nums">{{ formatCurrency(cashPreview?.change ?? null) }}</span>
          </div>
          <div v-if="cashPreview" class="mt-1 flex flex-wrap justify-between gap-x-2 text-sm tabular-nums">
            <span>{{ t("Net cash received") }}</span>
            <strong>{{ formatCurrency(cashPreview.net) }}</strong>
          </div>
        </div>
        <div>
          <label for="cash-reference" class="mb-2 block font-medium">{{ t("Cash reference (optional)") }}</label>
          <InputText
            v-model="cashReference" v-bind="cashReferenceAttrs" id="cash-reference" class="min-h-12 w-full"
            :invalid="Boolean(errors.cash_reference)" :aria-invalid="Boolean(errors.cash_reference)" :aria-describedby="errorId('cash_reference')"
          />
          <small v-if="errors.cash_reference" id="cash-reference-error" class="mt-1 block text-red-700 dark:text-red-300">
            <i class="fa fa-circle-exclamation" aria-hidden="true" /> {{ errors.cash_reference }}
          </small>
        </div>
        <div>
          <label for="cash-proof" class="mb-2 block font-medium">{{ t("Cash proof (optional)") }}</label>
          <input
            id="cash-proof" type="file" accept=".jpg,.jpeg,.png,.pdf"
            class="block min-h-12 w-full rounded-md border border-surface-500 p-2 focus-visible:outline-2 focus-visible:outline-primary-600 dark:focus-visible:outline-primary-300"
            :class="{ 'border-red-700 dark:border-red-300': errors.cash_proof }" :aria-invalid="Boolean(errors.cash_proof)"
            :aria-describedby="['cash-proof-help', errorId('cash_proof')].filter(Boolean).join(' ')" @change="setProof('cash_proof', $event)"
          />
          <small id="cash-proof-help" class="mt-1 block text-surface-700 dark:text-surface-200">{{ t("JPG, PNG or PDF, up to 5 MiB.") }}</small>
          <Button v-if="cashProof" type="button" text severity="secondary" class="min-h-11" :label="t('Remove cash proof')" @click="removeProof('cash_proof')" />
          <small v-if="errors.cash_proof" id="cash-proof-error" class="mt-1 block text-red-700 dark:text-red-300">
            <i class="fa fa-circle-exclamation" aria-hidden="true" /> {{ errors.cash_proof }}
          </small>
        </div>
      </section>

      <section v-show="paymentMode !== 'cash'" class="flex flex-col gap-4" :aria-label="t('QR payment')">
        <div class="flex flex-wrap items-center justify-between gap-x-2 rounded-lg bg-surface-100 p-4 dark:bg-surface-800">
          <span class="font-medium">{{ t(paymentMode === 'split' ? "Expected QR remainder" : "Expected QR amount") }}</span>
          <span class="text-2xl font-bold tabular-nums">{{ formatCurrency(expectedQr) }}</span>
        </div>
        <div>
          <label for="qr-amount" class="mb-2 block font-medium">{{ t("Actual QR amount received") }} ({{ currencyCode }})</label>
          <InputText
            v-model="qrAmount" v-bind="qrAmountAttrs" id="qr-amount" inputmode="decimal" aria-required="true"
            :invalid="Boolean(errors.qr_amount)" :aria-invalid="Boolean(errors.qr_amount)"
            :aria-describedby="errorId('qr_amount')" fluid class="min-h-14 text-lg tabular-nums"
          />
          <small v-if="errors.qr_amount" id="qr-amount-error" class="mt-1 block text-red-700 dark:text-red-300">
            <i class="fa fa-circle-exclamation" aria-hidden="true" /> {{ errors.qr_amount }}
          </small>
        </div>
        <div aria-live="polite">
          <p v-if="qrDifference?.lt(0)" class="m-0 text-red-700 dark:text-red-300">
            {{ t("Still to collect: {amount}. Complete the shortfall in this sale.", { amount: formatCurrency(qrDifference.negated()) }) }}
          </p>
          <p v-else-if="qrDifference?.gt(0)" class="m-0 text-surface-700 dark:text-surface-200">
            {{ t("QR excess received: {amount}. No automatic refund.", { amount: formatCurrency(qrDifference) }) }}
          </p>
        </div>
        <div>
          <label for="qr-reference" class="mb-2 block font-medium">{{ t("QR reference") }}</label>
          <InputText
            v-model="qrReference" v-bind="qrReferenceAttrs" id="qr-reference" :placeholder="t('Optional transaction reference')"
            class="min-h-12 w-full" :invalid="Boolean(errors.qr_reference)" :aria-invalid="Boolean(errors.qr_reference)"
            :aria-describedby="errorId('qr_reference')"
          />
          <small v-if="errors.qr_reference" id="qr-reference-error" class="mt-1 block text-red-700 dark:text-red-300">
            <i class="fa fa-circle-exclamation" aria-hidden="true" /> {{ errors.qr_reference }}
          </small>
        </div>
        <div>
          <label for="qr-proof" class="mb-2 block font-medium">{{ t("QR proof (optional)") }}</label>
          <input
            id="qr-proof" type="file" accept=".jpg,.jpeg,.png,.pdf"
            class="block min-h-12 w-full rounded-md border border-surface-500 p-2 focus-visible:outline-2 focus-visible:outline-primary-600 dark:focus-visible:outline-primary-300"
            :class="{ 'border-red-700 dark:border-red-300': errors.qr_proof }" :aria-invalid="Boolean(errors.qr_proof)"
            :aria-describedby="['qr-proof-help', errorId('qr_proof')].filter(Boolean).join(' ')" @change="setProof('qr_proof', $event)"
          />
          <small id="qr-proof-help" class="mt-1 block text-surface-700 dark:text-surface-200">{{ t("JPG, PNG or PDF, up to 5 MiB.") }}</small>
          <Button v-if="qrProof" type="button" text severity="secondary" class="min-h-11" :label="t('Remove QR proof')" @click="removeProof('qr_proof')" />
          <small v-if="errors.qr_proof" id="qr-proof-error" class="mt-1 block text-red-700 dark:text-red-300">
            <i class="fa fa-circle-exclamation" aria-hidden="true" /> {{ errors.qr_proof }}
          </small>
        </div>
        <div class="flex items-start gap-3 rounded-lg border border-surface-200 p-4 dark:border-surface-700">
          <Checkbox
            v-model="qrConfirmed" v-bind="qrConfirmedAttrs" input-id="qr-confirmed" :invalid="Boolean(errors.qr_confirmed)"
            :pt="{ input: { 'aria-required': true, 'aria-invalid': Boolean(errors.qr_confirmed), 'aria-describedby': ['qr-confirmed-help', errorId('qr_confirmed')].filter(Boolean).join(' ') } }"
            binary :disabled="processing || locked"
          />
          <div class="min-w-0 flex-1">
            <label for="qr-confirmed" class="block min-h-11 cursor-pointer font-medium">
              {{ t("QR payment received") }}
              <small id="qr-confirmed-help" class="mt-1 block font-normal text-surface-700 dark:text-surface-200">{{ t("Confirm only after verifying the payment") }}</small>
            </label>
            <small v-if="errors.qr_confirmed" id="qr-confirmed-error" class="mt-1 block text-red-700 dark:text-red-300">
              <i class="fa fa-circle-exclamation" aria-hidden="true" /> {{ errors.qr_confirmed }}
            </small>
          </div>
        </div>
        <Message v-if="qrWasReported || qrDifference?.lt(0)" severity="warn" :closable="false">
          {{ t("If you cannot complete this sale, keep the proof and contact the register supervisor. Do not discard the sale.") }}
        </Message>
      </section>

      <Button
        type="submit" :label="t('Confirm payment and handover')" icon="fa fa-check" :loading="processing"
        :disabled="processing || locked || disabled || requiresSplit || Boolean(qrDifference?.lt(0) && paymentMode !== 'cash' && qrWasReported)"
        class="min-h-14 w-full"
      />
    </fieldset>
  </form>
</template>
