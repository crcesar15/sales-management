<script setup lang="ts">
import { Badge, Column, DataTable } from "primevue";
import { useI18n } from "vue-i18n";
import { useDatetimeFormatter } from "@composables/useDatetimeFormatter";
import type { SalesOrderHandoverAllocation } from "@/Types/sales-order-types";

defineProps<{
  allocations: SalesOrderHandoverAllocation[];
  compact?: boolean;
  administration?: boolean;
}>();

const { t } = useI18n();
const { formatDateOnly } = useDatetimeFormatter();
</script>

<template>
  <ul
    v-if="administration"
    role="list"
    class="@container m-0 list-none divide-y divide-surface-300 rounded-lg border border-surface-300 p-0 dark:divide-surface-700 dark:border-surface-700"
  >
    <li
      v-for="allocation in allocations"
      :key="`${allocation.sales_order_item_id}-${allocation.batch_id}`"
      class="grid gap-3 px-3 py-4 @sm:px-4"
    >
      <div class="min-w-0 wrap-anywhere">
        <h3 class="m-0 text-base font-semibold text-surface-900 dark:text-surface-50">{{ allocation.product }}</h3>
        <div class="flex flex-wrap gap-x-3 text-sm text-surface-600 dark:text-surface-400">
          <span v-if="allocation.variant">{{ allocation.variant }}</span>
          <span v-if="allocation.brand">{{ allocation.brand }}</span>
        </div>
      </div>
      <dl class="m-0 grid grid-cols-2 gap-x-3 gap-y-2 wrap-anywhere @xl:grid-cols-4">
        <div>
          <dt class="text-sm font-medium text-surface-600 dark:text-surface-400">{{ t("Batch Identifier") }}</dt>
          <dd class="m-0 font-semibold">{{ allocation.batch_identifier }}</dd>
        </div>
        <div>
          <dt class="text-sm font-medium text-surface-600 dark:text-surface-400">{{ t("Location") }}</dt>
          <dd class="m-0">{{ allocation.location_code ?? t("Not assigned") }}</dd>
        </div>
        <div>
          <dt class="text-sm font-medium text-surface-600 dark:text-surface-400">{{ t("Quantity") }}</dt>
          <dd class="m-0 font-semibold tabular-nums">{{ allocation.quantity }} {{ allocation.base_unit }}</dd>
        </div>
        <div>
          <dt class="text-sm font-medium text-surface-600 dark:text-surface-400">{{ t("Expiry") }}</dt>
          <dd class="m-0 tabular-nums">
            <time v-if="allocation.expiry_date" :datetime="allocation.expiry_date">{{ formatDateOnly(allocation.expiry_date) }}</time>
            <span v-else>---</span>
          </dd>
        </div>
      </dl>
    </li>
  </ul>

  <div v-else>
    <div :class="{ 'xl:hidden': !compact }">
      <ul class="divide-y divide-surface-200 border-y border-surface-200 dark:divide-surface-700 dark:border-surface-700">
        <li
          v-for="allocation in allocations"
          :key="`${allocation.sales_order_item_id}-${allocation.batch_id}`"
          class="flex flex-col gap-4 px-1 py-4"
        >
          <div class="flex min-w-0 items-start justify-between gap-3">
            <div class="flex min-w-0 items-center gap-2">
              <span class="truncate text-xl font-bold text-surface-900 dark:text-surface-50">{{ allocation.product }}</span>
              <Badge v-if="allocation.variant" :value="allocation.variant" severity="primary" />
            </div>
            <span v-if="allocation.brand" class="shrink-0 text-right text-[14px] font-semibold">
              <i class="fa fa-tag" aria-hidden="true" />
              {{ allocation.brand }}
            </span>
          </div>

          <div class="grid grid-cols-2 gap-x-4 gap-y-3">
            <div class="col-span-2 min-w-0">
              <span class="block text-surface-500 dark:text-surface-400">{{ t("Location") }}</span>
              <span class="break-all text-lg font-bold text-surface-900 dark:text-surface-50">{{ allocation.location_code ?? t("Not assigned") }}</span>
            </div>
            <div class="min-w-0">
              <span class="block text-surface-500 dark:text-surface-400">{{ t("Quantity") }}</span>
              <span class="font-medium text-surface-900 dark:text-surface-50">{{ allocation.quantity }} {{ allocation.base_unit }}</span>
            </div>
            <div class="min-w-0 text-right">
              <span class="block text-surface-500 dark:text-surface-400">{{ t("Batch Identifier") }}</span>
              <span class="font-medium text-surface-900 dark:text-surface-50">{{ allocation.batch_identifier }}</span>
            </div>
            <div class="col-span-2 flex items-center justify-between border-t border-surface-200 pt-3 dark:border-surface-700">
              <span class="font-medium text-surface-600 dark:text-surface-300">{{ t("Expiry") }}</span>
              <span class="font-medium text-surface-900 dark:text-surface-50">
                {{ allocation.expiry_date ? formatDateOnly(allocation.expiry_date) : "---" }}
              </span>
            </div>
          </div>
        </li>
      </ul>
    </div>

    <div v-if="!compact" class="hidden xl:block">
      <DataTable :value="allocations" striped-rows>
        <Column field="product" :header="t('Product')" :pt="{ headerCell: { class: '!bg-surface-200 dark:!bg-surface-800' } }">
          <template #body="{ data }">
            <div class="flex min-w-0 flex-col items-start gap-2">
              <span class="truncate text-[16px] font-bold text-surface-900 dark:text-surface-50">{{ data.product }}</span>
              <Badge v-if="data.variant" :value="data.variant" severity="primary" class="text-[14px] font-semibold" />
            </div>
          </template>
        </Column>
        <Column field="brand" :header="t('Brand')" :pt="{ headerCell: { class: '!bg-surface-200 dark:!bg-surface-800' } }" />
        <Column :header="t('Location')" :pt="{ headerCell: { class: '!bg-surface-200 dark:!bg-surface-800' } }">
          <template #body="{ data }"><span class="break-all font-semibold">{{ data.location_code ?? t("Not assigned") }}</span></template>
        </Column>
        <Column :header="t('Quantity')" :pt="{ headerCell: { class: '!bg-surface-200 dark:!bg-surface-800' } }">
          <template #body="{ data }">
            {{ data.quantity }}
            <span class="text-sm font-medium text-surface-400 dark:text-surface-500">({{ data.base_unit }})</span>
          </template>
        </Column>
        <Column
          field="batch_identifier"
          :header="t('Batch Identifier')"
          :pt="{ headerCell: { class: '!bg-surface-200 dark:!bg-surface-800' } }"
        />
        <Column :header="t('Expiry')" :pt="{ headerCell: { class: '!bg-surface-200 dark:!bg-surface-800' } }">
          <template #body="{ data }">{{ data.expiry_date ? formatDateOnly(data.expiry_date) : "---" }}</template>
        </Column>
      </DataTable>
    </div>
  </div>
</template>
