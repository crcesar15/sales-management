<script setup lang="ts">
import { useId } from "vue";
import { useI18n } from "vue-i18n";
import ShiftAmount from "@pages/CashRegisterShifts/Components/ShiftAmount.vue";
import type { QrClosureAttestation } from "@app-types/cash-register-types";

defineProps<{ review: QrClosureAttestation }>();
const { t } = useI18n();
const titleId = useId();
</script>

<template>
  <section :aria-labelledby="titleId" class="grid min-w-0 gap-2 border-t border-surface-200 pt-3 dark:border-surface-700">
    <h3 :id="titleId" class="m-0 font-semibold">{{ t("Recorded QR review") }}</h3>
    <dl v-if="review.aggregate" class="m-0 grid grid-cols-[minmax(0,1fr)_minmax(0,1fr)] gap-2 wrap-anywhere tabular-nums [&>dd]:m-0 [&>dd]:text-end [&>dd]:font-semibold">
      <dt>{{ t("Expected QR total") }}</dt>
      <dd><ShiftAmount :amount="review.aggregate.expected_total" /></dd>
      <dt>{{ t("Confirmed QR total") }}</dt>
      <dd><ShiftAmount :amount="review.aggregate.confirmed_total" /></dd>
      <dt>{{ t("QR difference") }}</dt>
      <dd><ShiftAmount :amount="review.aggregate.difference" /></dd>
    </dl>
    <p v-else-if="!review.pending.length" class="m-0">{{ t("QR review confirmed with no pending receipts.") }}</p>
    <template v-if="review.pending.length">
      <p class="m-0">{{ t("These QR receipts remain unresolved. Closing did not issue a refund.") }}</p>
      <ul class="m-0 list-disc space-y-1 ps-5">
        <li v-for="incident in review.pending" :key="incident.receipt_id" class="whitespace-pre-wrap wrap-anywhere">
          <strong>{{ t("QR receipt #{id}", { id: incident.receipt_id }) }}:</strong> {{ incident.reason }}
        </li>
      </ul>
    </template>
  </section>
</template>
