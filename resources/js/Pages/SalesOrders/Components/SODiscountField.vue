<script setup lang="ts">
import { InputText, SelectButton } from "primevue";
import { useI18n } from "vue-i18n";
import { useCurrencyFormatter } from "@/Composables/useCurrencyFormatter";
import { computed, ref, watch } from "vue";
import { formatSaleAmount, saleAmount, saleDecimal } from "@/Utils/salesOrderTotals";

const props = defineProps<{
  subTotal: string | null;
  discountValue: string | null | undefined;
  discountAttrs: Record<string, unknown>;
  precision: number;
}>();

const emit = defineEmits<{
  "update:discountValue": [value: string | null];
}>();

const { t } = useI18n();
const { currencyCode } = useCurrencyFormatter();

const mode = ref<"amount" | "percentage">("amount");
const modeOptions = [
  { label: currencyCode, value: "amount" },
  { label: "%", value: "percentage" },
];

const percentageInput = ref("");
const numericSubtotal = computed(() => props.subTotal === null ? null : saleDecimal(props.subTotal).toFixed());
watch([mode, numericSubtotal], () => {
  if (mode.value !== "percentage") return;
  const amount = saleAmount(props.discountValue || "0");
  if (!amount) return;
  percentageInput.value = props.subTotal && !saleDecimal(props.subTotal).isZero()
    ? amount.div(props.subTotal).times(100).toDecimalPlaces(6).toFixed()
    : "";
});

function updateDiscount(value: string | undefined): void {
  if (mode.value === "amount") {
    emit("update:discountValue", value ?? "");
    return;
  }
  percentageInput.value = value ?? "";
  const percentage = saleAmount(percentageInput.value || "0", "100");
  if (percentage === null || props.subTotal === null) {
    // Preserve invalid input so the page blocks submission rather than saving the old value.
    emit("update:discountValue", "-");
    return;
  }
  // This mode's fixed amount is derived from a percentage, not entered as money.
  emit("update:discountValue", saleDecimal(props.subTotal).times(percentage).times("0.01").toFixed(props.precision));
}

const discountHint = computed(() => {
  const amount = saleAmount(props.discountValue || "0");
  if (!amount?.gt(0)) return null;
  if (mode.value === "amount") {
    return props.subTotal && !saleDecimal(props.subTotal).isZero() ? `(${amount.div(props.subTotal).times(100).toFixed(1)}%)` : null;
  }
  return `(${formatSaleAmount(amount.toFixed(), currencyCode, props.precision)})`;
});
</script>

<template>
  <div class="flex items-center justify-between gap-2">
    <span class="text-lg lg:text-base">{{ t("Discount") }}</span>
    <div class="flex items-center gap-2">
      <SelectButton
        v-model="mode"
        :allow-empty="false"
        :options="modeOptions"
        option-label="label"
        option-value="value"
      />
      <InputText
        :model-value="mode === 'percentage' ? percentageInput : discountValue ?? ''"
        v-bind="discountAttrs"
        :aria-label="t('Discount') + (mode === 'percentage' ? ' (%)' : ` (${currencyCode})`)"
        inputmode="decimal"
        class="w-28 text-right"
        @update:model-value="updateDiscount"
      />
      <span v-if="discountHint" class="text-sm text-surface-500 whitespace-nowrap dark:text-surface-400">
        {{ discountHint }}
      </span>
    </div>
  </div>
</template>
