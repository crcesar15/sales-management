<script setup lang="ts">
import { Button, Dialog, useToast } from "primevue";
import { router } from "@inertiajs/vue3";
import { useI18n } from "vue-i18n";
import { computed, shallowRef, watch } from "vue";
import { route } from "ziggy-js";
import { useAuth } from "@composables/useAuth";
import { usePaymentsTotals } from "@composables/usePaymentsTotals";
import { collectionQuote } from "@/Utils/collectionQuote";
import { salePrecision } from "@/Utils/salesOrderTotals";
import type { SalesOrderPaymentForm } from "@/Types/sales-order-types";
import SOPaymentsPanel from "./SOPaymentsPanel.vue";

const props = defineProps<{ saleId: number; balance: string }>();
const visible = defineModel<boolean>("visible", { required: true });
const { t } = useI18n();
const toast = useToast();
const { getSetting } = useAuth();
const precision = computed(() => salePrecision(getSetting("finance", "decimal_precision")));
const balance = computed(() => props.balance);
const quote = computed(() => collectionQuote(balance.value, precision.value));
const payments = shallowRef<SalesOrderPaymentForm[]>(defaultPayments());
const totals = usePaymentsTotals(payments, balance, precision);
const error = shallowRef("");
const processing = shallowRef(false);

function defaultPayments(): SalesOrderPaymentForm[] {
  return [{ payment_method: "cash", amount: quote.value, reference: null }];
}

watch([() => props.saleId, balance, precision], () => {
  payments.value = defaultPayments();
  error.value = "";
});

function payOrder(): void {
  if (processing.value) return;
  error.value = "";
  if (!totals.value.valid) {
    error.value = t("Add a valid payment");
    return;
  }

  processing.value = true;
  const rows = payments.value.map(payment => ({ ...payment, amount: payment.amount.trim().replace(",", ".") }));
  router.post(route("sales-orders.pay", props.saleId), { payments: rows }, {
    preserveScroll: true,
    onSuccess: () => {
      visible.value = false;
      payments.value = defaultPayments();
      toast.add({ severity: "success", summary: t("Success"), detail: t("Payment recorded successfully"), life: 3000 });
    },
    onError: errors => {
      error.value = errors.payments ?? Object.values(errors)[0] ?? t("Please review the errors in the form");
      toast.add({ severity: "error", summary: t("Error"), detail: error.value, life: 3000 });
    },
    onFinish: () => (processing.value = false),
  });
}
</script>

<template>
  <Dialog
    v-model:visible="visible" modal :header="t('Payments')" class="w-full max-w-3xl"
    :closable="!processing" :close-on-escape="!processing"
  >
    <fieldset :disabled="processing" class="m-0 min-w-0 border-0 p-0">
      <SOPaymentsPanel v-model="payments" :totals="totals" :error="error" @update:model-value="error = ''" />
    </fieldset>
    <template #footer>
      <Button :label="t('Close')" severity="secondary" :disabled="processing" @click="visible = false" />
      <Button :label="t('Record Payment')" :loading="processing" @click="payOrder" />
    </template>
  </Dialog>
</template>
