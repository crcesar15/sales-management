<script setup lang="ts">
import { Button, InputText, Message, SelectButton } from "primevue";
import { shallowRef, watch } from "vue";
import { useI18n } from "vue-i18n";
import { useCurrencyFormatter } from "@composables/useCurrencyFormatter";
import type { PosDiscountType } from "@/Types/pos";
import { formatSaleAmount, saleAmount, saleDecimal } from "@/Utils/salesOrderTotals";

const props = defineProps<{
  subTotal: string | null;
  discountAmount: string | null;
  taxAmount: string | null;
  taxRate: string | null;
  total: string | null;
  precision: number;
  previewError: string | null;
  discountType: PosDiscountType;
  discountValue: string;
  customerChoiceMade: boolean;
  canPay: boolean;
  processing: boolean;
  showPayAction: boolean;
}>();

const emit = defineEmits<{
  (e: "updateDiscount", type: PosDiscountType, value: string): void;
  (e: "pay"): void;
}>();

const { t } = useI18n();
const { currencyCode } = useCurrencyFormatter();
const discountEditing = shallowRef(saleAmount(props.discountValue)?.gt(0) ?? false);

const discountOptions = [
  { label: currencyCode, value: "flat" },
  { label: "%", value: "percentage" },
];

watch(
  () => props.discountValue,
  (value) => {
    if (saleAmount(value)?.gt(0)) discountEditing.value = true;
  },
);

function updateDiscountType(type: PosDiscountType): void {
  emit("updateDiscount", type, "0");
}

function removeDiscount(): void {
  emit("updateDiscount", "flat", "0");
  discountEditing.value = false;
}
</script>

<template>
  <section class="pos-cart-summary border-t border-surface-200 p-4 dark:border-surface-700" :aria-label="t('Sale summary')">
    <div class="flex items-center justify-between gap-4 text-surface-600 dark:text-surface-300">
      <span>{{ t("Subtotal after line discounts") }}</span>
      <span class="font-medium tabular-nums">{{ formatSaleAmount(subTotal, currencyCode, precision) }}</span>
    </div>

    <div class="sr-only mt-3 flex items-center justify-between gap-4 text-surface-600 dark:text-surface-300">
      <span>{{ t("Tax") }} <template v-if="taxRate !== null"> ({{ taxRate }}%)</template></span>
      <span class="font-medium tabular-nums">{{ formatSaleAmount(taxAmount, currencyCode, precision) }}</span>
    </div>

    <div class="mt-3">
      <div v-if="!discountEditing" class="flex items-center justify-between gap-3">
        <span class="font-medium">{{ t("Order discount") }}</span>
        <Button
          :label="t('Add discount')"
          icon="fa fa-plus"
          text
          class="min-h-11 !pr-0"
          :disabled="subTotal === null || saleDecimal(subTotal).isZero()"
          @click="discountEditing = true"
        />
      </div>

      <div v-else class="flex flex-wrap items-center justify-between gap-3">
        <span class="font-medium">{{ t("Order discount") }}</span>
        <div class="flex items-center gap-2">
          <SelectButton
            :model-value="discountType"
            :options="discountOptions"
            option-label="label"
            option-value="value"
            :aria-label="t('Discount type')"
            @update:model-value="updateDiscountType($event)"
          />
          <InputText
            :model-value="discountValue"
            inputmode="decimal"
            :aria-label="t('Discount value')"
            class="min-h-11 w-18 text-right tabular-nums"
            @update:model-value="emit('updateDiscount', discountType, $event ?? '')"
          />
        </div>
      </div>

      <div v-if="discountAmount !== null && saleDecimal(discountAmount).gt(0)" class="mt-2 flex items-center justify-between gap-3 text-sm text-surface-500 dark:text-surface-400">
        <span>{{ t("Discount applied") }}: −{{ formatSaleAmount(discountAmount, currencyCode, precision) }}</span>
        <Button :label="t('Remove discount')" icon="fa fa-times" text class="min-h-11 !pr-0" @click="removeDiscount" />
      </div>
    </div>

    <Message v-if="previewError" severity="warn" :closable="false">{{ previewError }}</Message>

    <div v-if="showPayAction" class="pos-cart-summary__checkout mt-4 border-t border-surface-200 pt-4 dark:border-surface-700">
      <div class="flex items-center justify-between gap-4 text-lg font-bold">
        <span>{{ t("Total") }}</span>
        <span class="tabular-nums">{{ formatSaleAmount(total, currencyCode, precision) }}</span>
      </div>
      <Button
        :label="t('Continue to payment')"
        icon="fa fa-credit-card"
        :disabled="!canPay"
        :loading="processing"
        raised
        class="pos-cart-summary__pay-button min-h-12 w-full uppercase"
        @click="emit('pay')"
      />
    </div>
    <small v-if="showPayAction && total !== null" class="mt-2 block text-center text-surface-500 dark:text-surface-400">
      {{
        !customerChoiceMade
          ? t("Select a customer or Walk-in before payment")
          : saleDecimal(total ?? "0").lte(0)
            ? t("A draft can be saved, but the total must be greater than zero to pay")
            : customerChoiceMade
              ? t("Payment will be available on the next step")
              : ""
      }}
    </small>
  </section>
</template>

<style scoped>
.pos-cart-summary__pay-button {
  margin-top: 1rem;
}
</style>
