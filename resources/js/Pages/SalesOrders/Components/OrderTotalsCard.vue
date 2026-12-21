<script setup lang="ts">
import { Card, Divider } from "primevue";
import { useI18n } from "vue-i18n";
import { useCurrencyFormatter } from "@/Composables/useCurrencyFormatter";
import { computed } from "vue";
import type { DiscountType } from "@/Types/sales-order-types";
import { useAuth } from "@/Composables/useAuth";
import { formatSaleAmount, saleDecimal, salePrecision } from "@/Utils/salesOrderTotals";

const props = withDefaults(
  defineProps<{
    subTotal: string | number | null;
    discount: string | number | null;
    taxAmount: string | number | null;
    total: string | number | null;
    precision?: number;
    discountType?: DiscountType;
    discountValue?: string | number;
  }>(),
  { discountType: "flat", discountValue: 0 },
);

defineSlots<{
  discount?: () => unknown;
  notes?: () => unknown;
}>();

const { t } = useI18n();
const { currencyCode } = useCurrencyFormatter();
const { getSetting } = useAuth();
const formatAmount = (value: string | number | null) =>
  formatSaleAmount(value, currencyCode, props.precision ?? salePrecision(getSetting("finance", "decimal_precision")));

const discountPercentage = computed(() => {
  if (props.discountType === "percentage" && saleDecimal(props.discountValue).gt(0)) {
    return saleDecimal(props.discountValue).toFixed(1);
  }
  if (props.discount === null || props.subTotal === null || saleDecimal(props.subTotal).isZero()) return null;
  return saleDecimal(props.discount).div(props.subTotal).times(100).toFixed(1);
});
</script>

<template>
  <Card>
    <template #title>{{ t("Order Summary") }}</template>
    <template #content>
      <div class="flex flex-col gap-3">
        <div class="flex justify-between">
          <span class="text-lg lg:text-base">{{ t("Subtotal after line discounts") }}</span>
          <span class="text-lg lg:text-base">{{ formatAmount(subTotal) }}</span>
        </div>
        <slot v-if="$slots.discount" name="discount" />
        <div v-else-if="discount !== null && saleDecimal(discount).gt(0)" class="flex justify-between items-center">
          <span class="text-lg lg:text-base">{{ t("Order discount") }}</span>
          <div class="text-right">
            <span class="text-red-500 dark:text-red-400 font-medium">-{{ formatAmount(discount) }}</span>
            <span v-if="discountPercentage" class="text-surface-400 text-sm ml-1">({{ discountPercentage }}%)</span>
          </div>
        </div>
        <div class="flex justify-between">
          <span class="text-lg lg:text-base">{{ t("Tax Amount") }}</span>
          <span class="text-lg lg:text-base">{{ formatAmount(taxAmount) }}</span>
        </div>
        <Divider class="!my-1" />
        <div class="flex justify-between">
          <span class="text-2xl font-bold lg:text-base">{{ t("Total") }}</span>
          <span class="text-2xl font-bold lg:text-base">{{ formatAmount(total) }}</span>
        </div>
        <template v-if="$slots.notes">
          <Divider class="!my-1" />
          <slot name="notes" />
        </template>
      </div>
    </template>
  </Card>
</template>
