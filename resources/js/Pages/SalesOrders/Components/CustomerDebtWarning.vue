<script setup lang="ts">
import { Message } from "primevue";
import { computed, shallowRef, watch } from "vue";
import { useI18n } from "vue-i18n";
import { useAuth } from "@composables/useAuth";
import { useCurrencyFormatter } from "@composables/useCurrencyFormatter";
import { type CustomerDebtWarningContext, useSalesOrderClient } from "@composables/useSalesOrderClient";
import { formatSaleAmount, saleDecimal, salePrecision } from "@/Utils/salesOrderTotals";

const props = defineProps<{ customerId: number | null; context: CustomerDebtWarningContext }>();
const { t } = useI18n();
const { currencyCode } = useCurrencyFormatter();
const { getSetting } = useAuth();
const { fetchCustomerDebtApi } = useSalesOrderClient();
const balance = shallowRef<string | null>(null);
const unavailable = shallowRef(false);
const warningAmount = computed(() => balance.value === null ? null :
  formatSaleAmount(balance.value, currencyCode, salePrecision(getSetting("finance", "decimal_precision"))));

watch(
  [
    () => props.customerId,
    () => props.context.channel,
    () => props.context.channel === "administration" ? props.context.store_id : null,
    () => "sales_order_id" in props.context ? props.context.sales_order_id : null,
  ],
  async ([customerId], _, onCleanup) => {
    balance.value = null;
    unavailable.value = false;
    if (customerId === null) return;

    const request = new AbortController();
    onCleanup(() => request.abort());

    try {
      const { data } = await fetchCustomerDebtApi(customerId, props.context, request.signal);
      if (request.signal.aborted) return;

      const amount = data.data.outstanding_balance;
      if (saleDecimal(amount).gt(0)) balance.value = amount;
    } catch {
      if (!request.signal.aborted) unavailable.value = true;
    }
  },
  { immediate: true },
);
</script>

<template>
  <Message v-if="warningAmount" severity="warn" :closable="false">
    {{ t("Customer debt on delivered sales: {amount}", { amount: warningAmount }) }}
  </Message>
  <small v-else-if="unavailable" role="status" class="text-surface-600 dark:text-surface-300">
    {{ t("Could not check customer debt.") }}
  </small>
</template>
