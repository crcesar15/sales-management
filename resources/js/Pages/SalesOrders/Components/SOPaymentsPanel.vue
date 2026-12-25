<script setup lang="ts">
import { Button, Select, InputText } from "primevue";
import { useI18n } from "vue-i18n";
import { useCurrencyFormatter } from "@/Composables/useCurrencyFormatter";
import { formatSaleAmount, MAX_AMOUNT, saleAmount } from "@/Utils/salesOrderTotals";
import type { usePaymentsTotals } from "@/Composables/usePaymentsTotals";
import { computed, nextTick, useId, useTemplateRef } from "vue";
import type { SalesOrderPaymentForm } from "@/Types/sales-order-types";

const props = defineProps<{
  modelValue: SalesOrderPaymentForm[];
  totals: ReturnType<typeof usePaymentsTotals>["value"];
  precision: number;
  processing: boolean;
  error?: string;
}>();

const emit = defineEmits<{
  (e: "update:modelValue", payments: SalesOrderPaymentForm[]): void;
}>();

const { t } = useI18n();
const { currencyCode } = useCurrencyFormatter();
const panel = useTemplateRef<HTMLElement>("panel");
const issueId = useId();
const limitId = `${issueId}-limit`;
const excessId = `${issueId}-excess`;

const paymentMethodOptions = computed(() => [
  { name: t("Cash"), value: "cash" },
  { name: t("QR"), value: "qr" },
]);

const payments = computed(() => props.modelValue);
const money = (value: string) => formatSaleAmount(value, currencyCode, props.precision);
const amountIssues = computed(() => payments.value.map(({ amount }, index) => {
  if (!props.totals.rows[index].invalid) return null;
  // Totals own validity. Relax only the parser's cap to identify an overflow for display.
  const parsed = saleAmount(amount.trim().replace(",", "."), "Infinity");
  if (parsed?.gt(MAX_AMOUNT)) return "limit";
  return props.totals.excess && parsed ? "excess" : "precision";
}));

function amountDescription(index: number): string | undefined {
  switch (amountIssues.value[index]) {
    case "limit": return limitId;
    case "excess": return excessId;
    case "precision": return `${issueId}-precision-${index}`;
  }
}

async function focusAmount(index: number) {
  await nextTick();
  panel.value?.querySelector<HTMLInputElement>(`#payment-amount-${index}`)?.focus();
}

function focusFirstInvalidAmount() {
  const index = props.totals.rows.findIndex(row => row.invalid);
  if (index !== -1) void focusAmount(index);
}

defineExpose({ focusFirstInvalidAmount });

function updatePaymentMethod(index: number, method: string) {
  const updated = [...payments.value];
  updated[index] = { ...updated[index], payment_method: method as SalesOrderPaymentForm["payment_method"] };
  emit("update:modelValue", updated);
}

function updatePaymentAmount(index: number, amount: string) {
  const updated = [...payments.value];
  updated[index] = { ...updated[index], amount };
  emit("update:modelValue", updated);
}

function updatePaymentReference(index: number, reference: string | null) {
  const updated = [...payments.value];
  updated[index] = { ...updated[index], reference };
  emit("update:modelValue", updated);
}

function addPayment() {
  const index = payments.value.length;
  emit("update:modelValue", [...payments.value, { payment_method: "cash", amount: "", reference: null }]);
  void focusAmount(index);
}

function removePayment(index: number) {
  if (payments.value.length <= 1) return;
  const updated = payments.value.filter((_, i) => i !== index);
  emit("update:modelValue", updated);
  void focusAmount(Math.min(index, updated.length - 1));
}

function applyRemaining(index: number) {
  updatePaymentAmount(index, props.totals.rows[index].remaining.toFixed());
  void focusAmount(index);
}
</script>

<template>
  <div ref="panel" class="@container flex flex-col gap-4">
    <div class="flex flex-wrap items-center justify-between gap-2">
      <p class="m-0 text-sm text-surface-600 dark:text-surface-300">{{ t("Fields marked * are required.") }}</p>
      <Button type="button" :label="t('Add Payment')" icon="fa fa-plus" severity="secondary" outlined class="min-h-11" @click="addPayment" />
    </div>
    <fieldset
      v-for="(payment, index) in payments" :key="index"
      class="m-0 min-w-0 rounded-lg border border-surface-200 p-3 dark:border-surface-700"
    >
      <legend class="px-1 font-semibold">{{ t("Payment {number}", { number: index + 1 }) }}</legend>
      <div class="grid grid-cols-1 gap-3 @xl:grid-cols-3">
        <div class="flex min-w-0 flex-col gap-1">
          <span :id="`payment-method-label-${index}`" class="text-sm font-medium">
            {{ t("Payment Method") }} <span aria-hidden="true">*</span>
          </span>
          <Select
            :input-id="`payment-method-${index}`"
            :aria-labelledby="`payment-method-label-${index}`"
            :model-value="payment.payment_method"
            :options="paymentMethodOptions"
            :disabled="processing"
            :pt="{ label: { 'aria-required': true, class: 'min-h-[44px]' } }"
            option-label="name"
            option-value="value"
            class="min-h-11 w-full"
            @update:model-value="updatePaymentMethod(index, $event)"
          />
        </div>
        <div class="flex min-w-0 flex-col gap-1">
          <label :for="`payment-amount-${index}`" class="text-sm font-medium">
            {{ t("Amount") }} <span aria-hidden="true">*</span>
          </label>
          <InputText
            :id="`payment-amount-${index}`"
            :model-value="payment.amount"
            inputmode="decimal"
            required
            :autofocus="index === 0"
            :invalid="totals.rows[index].invalid"
            :aria-invalid="totals.rows[index].invalid"
            :aria-describedby="amountDescription(index)"
            class="min-h-11 w-full scroll-my-3 tabular-nums"
            @update:model-value="updatePaymentAmount(index, $event ?? '')"
          />
          <small
            v-if="amountIssues[index] === 'precision'" :id="`${issueId}-precision-${index}`"
            class="flex items-baseline gap-2 text-sm text-red-700 dark:text-red-300"
          >
            <i class="fa fa-circle-exclamation" aria-hidden="true" />
            <span>{{ t("Enter an amount greater than zero with up to {precision} decimal places.", { precision }) }}</span>
          </small>
        </div>
        <div class="flex min-w-0 flex-col gap-1">
          <label :for="`payment-reference-${index}`" class="text-sm font-medium">{{ t("Reference (optional)") }}</label>
          <InputText
            :id="`payment-reference-${index}`"
            :model-value="payment.reference"
            class="min-h-11 w-full"
            @update:model-value="updatePaymentReference(index, $event || null)"
          />
        </div>
      </div>
      <div class="flex flex-wrap items-center justify-end gap-2 [&:not(:empty)]:mt-2">
        <Button
          v-if="totals.rows[index].remaining.gt(0) && totals.rows[index].remaining.lte(MAX_AMOUNT) && (totals.rows[index].invalid || totals.outstanding.gt(0))"
          type="button"
          :label="t('Apply remaining')"
          icon="fa fa-fill-drip"
          severity="secondary"
          class="min-h-11"
          text
          @click="applyRemaining(index)"
        />
        <Button
          v-if="payments.length > 1"
          v-tooltip.top="t('Remove payment {number}', { number: index + 1 })"
          type="button"
          :aria-label="t('Remove payment {number}', { number: index + 1 })"
          icon="fa fa-trash"
          class="min-h-11 min-w-11"
          text
          rounded
          severity="secondary"
          @click="removePayment(index)"
        />
      </div>
    </fieldset>
    <small v-if="amountIssues.includes('limit')" :id="limitId" role="alert" class="text-sm text-red-700 dark:text-red-300">
      {{ t("This amount exceeds the per-payment limit. Split the payment.") }}
    </small>
    <small v-if="totals.excess" :id="excessId" role="alert" class="text-sm text-red-700 dark:text-red-300">
      {{ t("Payments cannot exceed the remaining balance.") }}
    </small>
    <dl class="m-0 flex flex-col gap-2 border-t border-surface-200 pt-3 dark:border-surface-700">
      <div class="flex flex-wrap justify-between gap-x-3 font-semibold">
        <dt>{{ t("Payment Total") }}</dt>
        <dd class="m-0 break-words tabular-nums">{{ money(totals.total.toFixed()) }}</dd>
      </div>
      <div class="flex flex-wrap justify-between gap-x-3">
        <dt>{{ t("Remaining after payment") }}</dt>
        <dd class="m-0 break-words tabular-nums">{{ totals.valid ? money(totals.outstanding.toFixed()) : "—" }}</dd>
      </div>
      <div v-if="totals.rounding.gt(0)" class="flex flex-wrap justify-between gap-x-3">
        <dt>{{ t("Collection rounding") }}</dt>
        <dd class="m-0 break-words tabular-nums">{{ money(totals.rounding.toFixed()) }}</dd>
      </div>
    </dl>
    <small v-if="error" role="alert" class="text-sm text-red-700 dark:text-red-300">{{ error }}</small>
  </div>
</template>
