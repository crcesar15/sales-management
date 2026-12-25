<script setup lang="ts">
import { Link } from "@inertiajs/vue3";
import { useI18n } from "vue-i18n";
import { route } from "ziggy-js";
import { useAuth } from "@composables/useAuth";
import { useCurrencyFormatter } from "@composables/useCurrencyFormatter";
import { useDatetimeFormatter } from "@composables/useDatetimeFormatter";
import { formatSaleAmount, salePrecision } from "@/Utils/salesOrderTotals";
import type { ReceiptCorrection } from "@app-types/sales-order-types";

defineProps<{ corrections: ReceiptCorrection[]; saleId?: number; labelPaymentApplication?: boolean }>();

const { t } = useI18n();
const { can, getSetting } = useAuth();
const { currencyCode } = useCurrencyFormatter();
const { formatDateOnly, formatDatetimeWithOffset } = useDatetimeFormatter();

function amount(value: string | null) {
  return formatSaleAmount(value, currencyCode, salePrecision(getSetting("finance", "decimal_precision")));
}
</script>

<template>
  <section v-if="corrections.length" aria-labelledby="receipt-correction-history" class="min-w-0 border-t border-surface-300 pt-4 dark:border-surface-700">
    <h3 id="receipt-correction-history" class="mb-2 text-xl font-semibold">{{ t("Receipt reassignments") }}</h3>
    <p class="mb-3 text-surface-600 dark:text-surface-300">{{ t("Reassignment changes the sale balance, not the original receipt or shift close.") }}</p>
    <ol class="m-0 list-none divide-y divide-surface-300 p-0 dark:divide-surface-700" role="list">
      <li v-for="entry in corrections" :key="entry.receipt_id" class="flex flex-col gap-2 py-3">
        <h4 class="m-0 font-semibold">{{ t(labelPaymentApplication ? "Payment application #{id}" : "Receipt #{id}", { id: entry.receipt_id }) }}</h4>
        <dl class="m-0 grid grid-cols-1 gap-x-4 gap-y-1 sm:grid-cols-[auto_minmax(0,1fr)] [&_dd]:m-0 [&_dd]:mb-2 [&_dd]:wrap-anywhere [&_dt]:font-medium sm:[&_dd]:mb-0">
          <dt>{{ t("Original application (annulled)") }}</dt>
          <dd>
            <Link v-if="saleId !== entry.original.sales_order_id && can('sales.manage')" :href="route('sales-orders.show', entry.original.sales_order_id)" class="underline underline-offset-2">
              {{ t("Sale #{id}", { id: entry.original.sales_order_id }) }}
            </Link>
            <span v-else>{{ t("Sale #{id}", { id: entry.original.sales_order_id }) }}</span>
          </dd>
          <dt>{{ t("Replacement application") }}</dt>
          <dd>
            <Link v-if="saleId !== entry.replacement.sales_order_id && can('sales.manage')" :href="route('sales-orders.show', entry.replacement.sales_order_id)" class="underline underline-offset-2">
              {{ t("Sale #{id}", { id: entry.replacement.sales_order_id }) }}
            </Link>
            <span v-else>{{ t("Sale #{id}", { id: entry.replacement.sales_order_id }) }}</span>
            <span v-if="entry.replacement.applied_amount !== null" class="tabular-nums"> · {{ amount(entry.replacement.applied_amount) }}</span>
          </dd>
          <dt>{{ t("Original collector") }}</dt>
          <dd>{{ entry.receipt?.collector_id != null ? t("User #{id}", { id: entry.receipt.collector_id }) : t("Unknown") }}</dd>
          <dt>{{ t("Effective business date") }}</dt>
          <dd>{{ entry.receipt?.effective_business_date ? formatDateOnly(entry.receipt.effective_business_date) : t("Unknown") }}</dd>
          <dt>{{ t("Effective receipt time") }}</dt>
          <dd>
            <time v-if="entry.receipt?.effective_at" :datetime="entry.receipt.effective_at">{{ formatDatetimeWithOffset(entry.receipt.effective_at) }}</time>
            <span v-else>{{ t("Unknown") }}</span>
          </dd>
          <dt>{{ t("Receipt registered at") }}</dt>
          <dd>
            <time v-if="entry.receipt?.registered_at" :datetime="entry.receipt.registered_at">{{ formatDatetimeWithOffset(entry.receipt.registered_at) }}</time>
            <span v-else>{{ t("Unknown") }}</span>
          </dd>
          <dt>{{ t("Corrected by") }}</dt>
          <dd>{{ t("User #{id}", { id: entry.actor_id }) }}</dd>
          <dt>{{ t("Correction registered at") }}</dt>
          <dd><time :datetime="entry.registered_at">{{ formatDatetimeWithOffset(entry.registered_at) }}</time></dd>
          <dt>{{ t("Reason") }}</dt>
          <dd class="whitespace-pre-wrap">{{ entry.reason }}</dd>
        </dl>
      </li>
    </ol>
  </section>
</template>
