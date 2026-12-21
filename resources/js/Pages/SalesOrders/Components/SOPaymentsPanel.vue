<script setup lang="ts">
import { Button, Select, InputText, Divider } from "primevue";
import { useI18n } from "vue-i18n";
import { useAuth } from "@/Composables/useAuth";
import { useCurrencyFormatter } from "@/Composables/useCurrencyFormatter";
import { formatSaleAmount, MAX_AMOUNT } from "@/Utils/salesOrderTotals";
import type { usePaymentsTotals } from "@/Composables/usePaymentsTotals";
import { computed } from "vue";
import type { SalesOrderPaymentForm } from "@/Types/sales-order-types";

const props = defineProps<{
  modelValue: SalesOrderPaymentForm[];
  totals: ReturnType<typeof usePaymentsTotals>["value"];
  error?: string;
}>();

const emit = defineEmits<{
  (e: "update:modelValue", payments: SalesOrderPaymentForm[]): void;
}>();

const { t } = useI18n();
const { currencyCode } = useCurrencyFormatter();
const { getSetting } = useAuth();
const precision = computed(() => Number(getSetting("finance", "decimal_precision") ?? 2));

const paymentMethodOptions = computed(() => [
  { name: t("Cash"), value: "cash" },
  { name: t("Credit Card"), value: "credit_card" },
  { name: t("QR"), value: "qr" },
  { name: t("Transfer"), value: "transfer" },
]);

const payments = computed(() => props.modelValue);
const money = (value: string) => formatSaleAmount(value, currencyCode, precision.value);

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
  emit("update:modelValue", [...payments.value, { payment_method: "cash", amount: "", reference: null }]);
}

function removePayment(index: number) {
  if (payments.value.length <= 1) return;
  const updated = payments.value.filter((_, i) => i !== index);
  emit("update:modelValue", updated);
}

function applyRemaining(index: number) {
  updatePaymentAmount(index, props.totals.rows[index].remaining.toFixed());
}
</script>

<template>
  <div class="flex flex-col gap-3">
    <div class="flex items-center justify-between gap-3">
      <span class="font-semibold text-lg">{{ t("Payments") }}</span>
      <Button :label="t('Add Payment')" icon="fa fa-plus" size="small" @click="addPayment" />
    </div>
    <div v-for="(payment, index) in payments" :key="index" class="flex flex-col gap-3 sm:flex-row sm:items-end">
      <div class="flex flex-col gap-1 sm:flex-1 min-w-0">
        <label :for="`payment-method-${index}`" class="text-sm">{{ t("Payment Method") }}</label>
        <Select
          :id="`payment-method-${index}`"
          :model-value="payment.payment_method"
          :options="paymentMethodOptions"
          option-label="name"
          option-value="value"
          class="w-full"
          @update:model-value="updatePaymentMethod(index, $event)"
        />
      </div>
      <div class="flex flex-col gap-1 w-full sm:w-auto sm:flex-1 sm:min-w-[140px]">
        <label :for="`payment-amount-${index}`" class="text-sm">{{ t("Amount") }}</label>
        <InputText
          :id="`payment-amount-${index}`"
          :model-value="payment.amount"
          inputmode="decimal"
          :invalid="totals.rows[index].invalid"
          :aria-invalid="totals.rows[index].invalid"
          class="w-full"
          @update:model-value="updatePaymentAmount(index, $event ?? '')"
        />
      </div>
      <div class="flex flex-col gap-1 sm:flex-1 min-w-0">
        <label :for="`payment-reference-${index}`" class="text-sm">{{ t("Reference") }}</label>
        <InputText
          :id="`payment-reference-${index}`"
          :model-value="payment.reference"
          :placeholder="t('Optional')"
          class="w-full"
          @update:model-value="updatePaymentReference(index, $event || null)"
        />
      </div>
      <div class="flex items-center gap-1 self-end sm:mb-1">
        <Button
          v-if="totals.rows[index].remaining.gt(0) && totals.rows[index].remaining.lte(MAX_AMOUNT) && (totals.rows[index].invalid || totals.outstanding.gt(0))"
          :aria-label="t('Apply remaining')"
          v-tooltip.top="t('Apply remaining')"
          icon="fa fa-fill-drip"
          size="small"
          text
          @click="applyRemaining(index)"
        />
        <Button
          v-if="payments.length > 1"
          v-tooltip.top="t('Delete')"
          icon="fa fa-trash"
          text
          severity="danger"
          size="small"
          @click="removePayment(index)"
        />
      </div>
    </div>
    <Divider class="!my-1" />
    <div class="flex justify-between">
      <span class="text-surface-500">{{ t("Payment Total") }}</span>
      <span class="font-medium">{{ money(totals.total.toFixed()) }}</span>
    </div>
    <small v-if="totals.requiresSplit && !totals.valid" role="alert" class="text-red-500 dark:text-red-400">
      {{ t("This amount exceeds the per-payment limit. Split the payment.") }}
    </small>
    <small v-else-if="!totals.valid" role="alert" class="text-red-500 dark:text-red-400">
      {{ totals.excess ? t("Payments cannot exceed the remaining balance.") : t("The payment must be positive and fit the current monetary precision.") }}
    </small>
    <div v-else-if="totals.outstanding.gt(0)" class="flex justify-between">
      <span>{{ t("Outstanding Balance") }}</span>
      <span>{{ money(totals.outstanding.toFixed()) }}</span>
    </div>
    <div v-else-if="totals.rounding.gt(0)" class="flex justify-between">
      <span>{{ t("Collection rounding") }}</span>
      <span>{{ money(totals.rounding.toFixed()) }}</span>
    </div>
    <small v-if="error" class="text-red-500 dark:text-red-400">{{ error }}</small>
  </div>
</template>
