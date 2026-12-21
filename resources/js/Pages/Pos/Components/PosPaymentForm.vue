<script setup lang="ts">
import { toTypedSchema } from "@vee-validate/yup";
import Decimal from "decimal.js";
import { Button, Checkbox, InputText, Message, useToast } from "primevue";
import { computed, useTemplateRef, watch } from "vue";
import { useForm } from "vee-validate";
import { useI18n } from "vue-i18n";
import { boolean, object, string } from "yup";
import { useCurrencyFormatter } from "@composables/useCurrencyFormatter";
import type { PosPaymentMode, PosPaymentPayload } from "@/Types/pos";
import { formatSaleAmount, MAX_AMOUNT, saleDecimal } from "@/Utils/salesOrderTotals";
import PosPaymentMethodSelector from "./PosPaymentMethodSelector.vue";

const props = defineProps<{
  quote: string;
  precision: number;
  processing: boolean;
  disabled?: boolean;
  serverError?: string;
}>();

const emit = defineEmits<{
  submit: [payload: PosPaymentPayload];
}>();

const { t } = useI18n();
const { currencyCode } = useCurrencyFormatter();
const toast = useToast();
const form = useTemplateRef<HTMLFormElement>("form");
const amountDue = computed(() => saleDecimal(props.quote));

function declaredMoney(input: string | null | undefined): Decimal | null {
  const value = input?.trim().replace(",", ".") ?? "";
  return /^(?:\d+(?:\.\d*)?|\.\d+)$/.test(value) ? saleDecimal(value) : null;
}

function cashField(mode: "cash" | "split") {
  return string().nullable().test("cash-money", function (value) {
    if (this.parent.payment_mode !== mode) return true;
    const amount = declaredMoney(value);
    if (amount === null) return this.createError({ message: t("Enter a valid monetary amount.") });
    if (amount.decimalPlaces() > props.precision) {
      return this.createError({ message: t("The amount must fit the current monetary precision ({precision} decimal places).", { precision: props.precision }) });
    }
    if (amount.gt(MAX_AMOUNT)) return this.createError({ message: t("Enter a valid monetary amount.") });
    if (mode === "cash" && (amount.lte(0) || amount.lt(amountDue.value))) {
      return this.createError({ message: t("Cash received must cover the total") });
    }
    if (mode === "split" && (amount.lte(0) || amount.gte(amountDue.value))) {
      return this.createError({ message: t("Cash amount must be between zero and the total") });
    }
    return true;
  });
}

const schema = toTypedSchema(
  object({
    payment_mode: string().required().oneOf(["cash", "qr", "split"]),
    cash_received: cashField("cash"),
    cash_amount: cashField("split"),
    qr_reference: string().nullable().max(255),
    qr_confirmed: boolean().required().test("manual-confirmation", function (value) {
      return this.parent.payment_mode === "cash" || value || this.createError({ message: t("Confirm that the QR payment was received") });
    }),
  }),
);

const { defineField, errors, handleSubmit, setFieldValue } = useForm({
  validationSchema: schema,
  initialValues: {
    payment_mode: "cash",
    cash_received: null,
    cash_amount: null,
    qr_reference: null,
    qr_confirmed: false,
  },
});

const [paymentModeField] = defineField("payment_mode");
const [cashReceived, cashReceivedAttrs] = defineField("cash_received");
const [cashAmount, cashAmountAttrs] = defineField("cash_amount");
const [qrReference, qrReferenceAttrs] = defineField("qr_reference");
const [qrConfirmed, qrConfirmedAttrs] = defineField("qr_confirmed");

const paymentMode = computed<PosPaymentMode>({
  get: () => (paymentModeField.value as PosPaymentMode | undefined) ?? "cash",
  set: (value) => {
    paymentModeField.value = value;
  },
});

const requiresSplit = computed(() => paymentMode.value !== "split" && amountDue.value.gt(MAX_AMOUNT));

const cashPreview = computed(() => {
  const amount = declaredMoney(cashReceived.value);
  if (!amount || amount.lte(0) || amount.gt(MAX_AMOUNT) || amount.decimalPlaces() > props.precision || amount.lt(amountDue.value)) return null;
  const change = amount.minus(amountDue.value);
  return { change, net: amount.minus(change) };
});
const qrRemainder = computed(() => {
  if (!cashAmount.value) return amountDue.value;
  const cash = declaredMoney(cashAmount.value);
  return cash && cash.decimalPlaces() <= props.precision && cash.gt(0) && cash.lt(amountDue.value)
    ? amountDue.value.minus(cash)
    : null;
});
const halfCash = computed(() => amountDue.value.div(2).toDecimalPlaces(props.precision, Decimal.ROUND_FLOOR));

watch(paymentMode, (mode) => {
  setFieldValue("qr_confirmed", false, false);
  setFieldValue(mode === "cash" ? "cash_received" : "cash_amount", null, false);
});

watch(cashAmount, () => {
  if (paymentMode.value === "split") setFieldValue("qr_confirmed", false, false);
});
watch(() => props.quote, () => setFieldValue("qr_confirmed", false, false));

function formatCurrency(amount: Decimal | null): string {
  return formatSaleAmount(amount?.toFixed() ?? null, currencyCode, props.precision);
}

function applyExactCash(): void {
  setFieldValue("cash_received", props.quote);
}

function applyHalfCash(): void {
  setFieldValue("cash_amount", halfCash.value.toFixed(props.precision));
}

const submit = handleSubmit((values) => {
  if (requiresSplit.value) return;
  const mode = values.payment_mode as PosPaymentMode;
  emit("submit", {
    payment_mode: mode,
    collection_precision: props.precision,
    cash_received: mode === "cash" ? declaredMoney(values.cash_received)?.toFixed() ?? null : null,
    cash_amount: mode === "split" ? declaredMoney(values.cash_amount)?.toFixed() ?? null : null,
    qr_reference: mode === "cash" ? null : values.qr_reference || null,
    qr_confirmed: mode !== "cash" && values.qr_confirmed,
  });
}, ({ errors: invalid }) => {
  const count = Object.keys(invalid).length;
  toast.add({ severity: "error", summary: t("{count} fields need attention", count), life: 3000, group: "pos" });
  const fields = ["cash_received", "cash_amount", "qr_reference", "qr_confirmed"] as const;
  const first = fields.find((field) => invalid[field]);
  if (first) form.value?.querySelector<HTMLElement>(`#${first.replace("_", "-")}`)?.focus();
});
</script>

<template>
  <form ref="form" class="flex flex-col gap-6" @submit.prevent="submit">
    <PosPaymentMethodSelector v-model="paymentMode" />
    <Message v-if="requiresSplit" severity="error" :closable="false">
      {{ t("This amount exceeds the per-payment limit. Split the payment.") }}
    </Message>

    <Message v-if="serverError" severity="error" :closable="false">{{ serverError }}</Message>

    <section v-if="paymentMode === 'cash'" class="flex flex-col gap-4" :aria-label="t('Cash payment')">
      <div class="flex flex-col gap-3 sm:flex-row sm:items-end">
        <div class="min-w-0 flex-1">
          <label for="cash-received" class="mb-2 block font-medium">{{ t("Cash received") }} ({{ currencyCode }})</label>
          <InputText
            v-model="cashReceived"
            v-bind="cashReceivedAttrs"
            id="cash-received"
            inputmode="decimal"
            aria-required="true"
            :invalid="Boolean(errors.cash_received)"
            :aria-invalid="Boolean(errors.cash_received)"
            :aria-describedby="errors.cash_received ? 'cash-received-error' : undefined"
            fluid
            class="min-h-14 text-xl tabular-nums"
          />
        </div>
        <Button type="button" :label="t('Exact')" outlined class="min-h-12 sm:min-h-14" @click="applyExactCash" />
      </div>
      <small v-if="errors.cash_received" id="cash-received-error" class="text-red-400 dark:text-red-300">{{ errors.cash_received }}</small>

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
    </section>

    <section v-else class="flex flex-col gap-4" :aria-label="t('QR payment')">
      <div v-if="paymentMode === 'split'" class="grid grid-cols-1 gap-4 sm:grid-cols-2">
        <div>
          <div class="mb-2 flex items-center justify-between gap-2">
            <label for="cash-amount" class="font-medium">{{ t("Cash amount") }} ({{ currencyCode }})</label>
            <Button type="button" :label="t('Half')" :disabled="halfCash.isZero()" size="small" text @click="applyHalfCash" />
          </div>
          <InputText
            v-model="cashAmount"
            v-bind="cashAmountAttrs"
            id="cash-amount"
            inputmode="decimal"
            aria-required="true"
            :invalid="Boolean(errors.cash_amount)"
            :aria-invalid="Boolean(errors.cash_amount)"
            :aria-describedby="errors.cash_amount ? 'cash-amount-error' : undefined"
            fluid
            class="min-h-14 text-lg tabular-nums"
          />
          <small v-if="errors.cash_amount" id="cash-amount-error" class="mt-1 block text-red-400 dark:text-red-300">{{ errors.cash_amount }}</small>
        </div>
        <div class="rounded-lg bg-surface-100 p-4 dark:bg-surface-800">
          <span class="block text-sm text-surface-500 dark:text-surface-400">{{ t("QR remainder") }}</span>
          <span class="mt-1 block text-2xl font-bold tabular-nums">{{ formatCurrency(qrRemainder) }}</span>
        </div>
      </div>

      <div v-else class="flex items-center justify-between rounded-lg bg-surface-100 p-4 dark:bg-surface-800">
        <span class="font-medium">{{ t("QR amount") }}</span>
        <span class="text-2xl font-bold tabular-nums">{{ formatCurrency(amountDue) }}</span>
      </div>

      <div>
        <label for="qr-reference" class="mb-2 block font-medium">{{ t("QR reference") }}</label>
        <InputText
          v-model="qrReference"
          v-bind="qrReferenceAttrs"
          id="qr-reference"
          :placeholder="t('Optional transaction reference')"
          class="min-h-12 w-full"
          :invalid="Boolean(errors.qr_reference)"
          :aria-invalid="Boolean(errors.qr_reference)"
          :aria-describedby="errors.qr_reference ? 'qr-reference-error' : undefined"
        />
        <small v-if="errors.qr_reference" id="qr-reference-error" class="mt-1 block text-red-400 dark:text-red-300">{{ errors.qr_reference }}</small>
      </div>

      <div class="flex items-start gap-3 rounded-lg border border-surface-200 p-4 dark:border-surface-700">
        <Checkbox
          v-model="qrConfirmed"
          v-bind="qrConfirmedAttrs"
          input-id="qr-confirmed"
          :invalid="Boolean(errors.qr_confirmed)"
          :pt="{ input: { 'aria-required': true, 'aria-invalid': Boolean(errors.qr_confirmed), 'aria-describedby': errors.qr_confirmed ? 'qr-confirmed-help qr-confirmed-error' : 'qr-confirmed-help' } }"
          binary
        />
        <div>
          <label for="qr-confirmed" class="cursor-pointer font-medium">{{ t("QR payment received") }}</label>
          <small id="qr-confirmed-help" class="mt-1 block text-surface-500 dark:text-surface-400">{{ t("Confirm only after verifying the payment") }}</small>
          <small v-if="errors.qr_confirmed" id="qr-confirmed-error" class="mt-1 block text-red-400 dark:text-red-300">{{ errors.qr_confirmed }}</small>
        </div>
      </div>
    </section>

    <Button
      type="submit"
      :label="t('Confirm payment and handover')"
      icon="fa fa-check"
      :loading="processing"
      :disabled="processing || disabled || requiresSplit"
      raised
      class="min-h-14 w-full uppercase"
    />
  </form>
</template>
