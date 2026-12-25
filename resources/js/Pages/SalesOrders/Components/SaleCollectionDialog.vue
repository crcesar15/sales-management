<script setup lang="ts">
import { Button, Dialog, useToast } from "primevue";
import { router } from "@inertiajs/vue3";
import { useI18n } from "vue-i18n";
import { computed, shallowRef, useId, useTemplateRef, watch } from "vue";
import { route } from "ziggy-js";
import { useAuth } from "@composables/useAuth";
import { useCurrencyFormatter } from "@composables/useCurrencyFormatter";
import { usePaymentsTotals } from "@composables/usePaymentsTotals";
import { collectionQuote } from "@/Utils/collectionQuote";
import { formatSaleAmount, salePrecision } from "@/Utils/salesOrderTotals";
import type { SalesOrderPaymentForm } from "@/Types/sales-order-types";
import SOPaymentsPanel from "./SOPaymentsPanel.vue";

const props = defineProps<{ saleId: number; balance: string }>();
const visible = defineModel<boolean>("visible", { required: true });
const { t } = useI18n();
const toast = useToast();
const { getSetting } = useAuth();
const { currencyCode } = useCurrencyFormatter();
const formId = useId();
const panel = useTemplateRef<InstanceType<typeof SOPaymentsPanel>>("panel");
const precision = computed(() => salePrecision(getSetting("finance", "decimal_precision")));
const balance = computed(() => props.balance);
const quote = computed(() => collectionQuote(balance.value, precision.value));
const payments = shallowRef<SalesOrderPaymentForm[]>(defaultPayments());
const totals = usePaymentsTotals(payments, balance, precision);
const error = shallowRef("");
const processing = shallowRef(false);
const money = (value: string) => formatSaleAmount(value, currencyCode, precision.value);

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
    panel.value?.focusFirstInvalidAmount();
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
    v-model:visible="visible" modal :header="t('Payments')" class="w-[calc(100%_-_2rem)] max-w-3xl"
    :closable="!processing" :close-on-escape="!processing" :draggable="false"
    :close-button-props="{ severity: 'secondary', text: true, rounded: true, class: 'min-h-11 min-w-11' }"
  >
    <div class="rounded-lg border border-surface-200 bg-surface-50 p-4 dark:border-surface-700 dark:bg-surface-800">
      <p class="m-0 font-semibold">{{ t("Sale #{id}", { id: saleId }) }}</p>
      <dl class="m-0 mt-3 flex flex-wrap items-end justify-between gap-x-6 gap-y-3">
        <div>
          <dt class="text-sm text-surface-600 dark:text-surface-300">{{ t("Original outstanding balance") }}</dt>
          <dd class="m-0 break-words text-xl font-semibold tabular-nums">{{ money(balance) }}</dd>
        </div>
        <div>
          <dt class="text-sm text-surface-600 dark:text-surface-300">{{ t("Rounded collection quote") }}</dt>
          <dd class="m-0 break-words font-medium tabular-nums">{{ money(quote) }}</dd>
        </div>
      </dl>
    </div>
    <form :id="formId" class="mt-4" novalidate @submit.prevent="payOrder">
      <fieldset :disabled="processing" class="m-0 min-w-0 border-0 p-0">
        <SOPaymentsPanel
          ref="panel" v-model="payments" :totals="totals" :precision="precision" :processing="processing"
          :error="error" @update:model-value="error = ''"
        />
      </fieldset>
    </form>
    <template #footer>
      <div class="flex w-full flex-wrap justify-end gap-2">
        <Button type="button" :label="t('Close')" severity="secondary" outlined class="min-h-11" :disabled="processing" @click="visible = false" />
        <Button type="submit" :form="formId" :label="t('Record Payment')" class="min-h-11" :disabled="processing" :loading="processing" />
      </div>
    </template>
  </Dialog>
</template>
