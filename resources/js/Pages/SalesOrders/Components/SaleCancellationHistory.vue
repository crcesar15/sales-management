<script setup lang="ts">
import { Card } from "primevue";
import { useI18n } from "vue-i18n";
import { useDatetimeFormatter } from "@composables/useDatetimeFormatter";
import type { SalesOrderResponse } from "@/Types/sales-order-types";

defineProps<{ order: SalesOrderResponse }>();
const { t } = useI18n();
const { formatDatetimeWithOffset } = useDatetimeFormatter();
</script>

<template>
  <Card>
    <template #title>{{ t("Cancellation history") }}</template>
    <template #content>
      <dl class="flex flex-col gap-3">
        <div v-if="order.cancelled_by">
          <dt class="text-sm text-surface-600 dark:text-surface-300">{{ t("Cancelled by") }}</dt>
          <dd class="m-0">{{ order.cancelled_by.full_name }}</dd>
        </div>
        <div v-if="order.cancellation_cashier_status">
          <dt class="text-sm text-surface-600 dark:text-surface-300">{{ t("Declared cashier status") }}</dt>
          <dd class="m-0">{{ t(order.cancellation_cashier_status === "ausente" ? "Absent" : "Blocked") }}</dd>
        </div>
        <div v-if="order.cancelled_at">
          <dt class="text-sm text-surface-600 dark:text-surface-300">{{ t("Cancelled at") }}</dt>
          <dd class="m-0"><time :datetime="order.cancelled_at">{{ formatDatetimeWithOffset(order.cancelled_at) }}</time></dd>
        </div>
        <div v-if="order.cancellation_reason">
          <dt class="text-sm text-surface-600 dark:text-surface-300">{{ t("Cancellation Reason") }}</dt>
          <dd class="m-0 whitespace-pre-wrap wrap-break-word">{{ order.cancellation_reason }}</dd>
        </div>
      </dl>
    </template>
  </Card>
</template>
