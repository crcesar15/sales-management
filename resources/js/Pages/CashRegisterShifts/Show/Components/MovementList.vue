<script setup lang="ts">
import { Column, DataTable, Tag } from "primevue";
import { computed } from "vue";
import { useI18n } from "vue-i18n";
import ShiftAmount from "@pages/CashRegisterShifts/Components/ShiftAmount.vue";
import { useDatetimeFormatter } from "@composables/useDatetimeFormatter";
import type { CashRegisterMovementResponse } from "@app-types/cash-register-types";

const props = defineProps<{ movements: CashRegisterMovementResponse[] }>();
const { t } = useI18n();
const { formatDatetime } = useDatetimeFormatter();
const rows = computed(() => props.movements.map(movement => ({
  ...movement,
  actor: movement.user?.full_name ?? "---",
  time: formatDatetime(movement.created_at),
  isCashIn: movement.type === "cash_in",
})));
</script>

<template>
  <div v-if="!rows.length" class="grid justify-items-center gap-2 py-8 text-center text-surface-600 dark:text-surface-300">
    <i class="fa fa-receipt text-xl" aria-hidden="true" />
    <p class="m-0">{{ t("No movements recorded") }}</p>
  </div>
  <template v-else>
    <div class="hidden @min-[800px]:block">
      <DataTable
        :value="rows" data-key="id" resizable-columns
        :pt="{
          table: { class: 'w-full table-fixed', 'aria-label': t('Movements') },
          headerRow: { class: '[&>th]:whitespace-normal! [&>th]:wrap-anywhere' },
          bodyRow: { class: '[&>td]:whitespace-pre-line! [&>td]:wrap-anywhere' },
        }"
      >
        <Column :header="t('Movement Type')" class="w-36">
          <template #body="{ data }">
            <Tag :severity="data.isCashIn ? 'success' : 'danger'" :value="t(data.isCashIn ? 'Cash In' : 'Cash Out')" class="max-w-full text-center" />
          </template>
        </Column>
        <Column :header="t('Amount')" class="w-36" body-class="text-end! font-medium tabular-nums" :pt="{ columnHeaderContent: { class: 'justify-end' } }">
          <template #body="{ data }">
            {{ data.isCashIn ? '+' : '−' }}<ShiftAmount :amount="data.amount" />
          </template>
        </Column>
        <Column field="reason" :header="t('Reason')" />
        <Column field="actor" :header="t('Registered by')" />
        <Column field="time" :header="t('Created At')" class="w-40 tabular-nums" />
      </DataTable>
    </div>
    <ul role="list" class="m-0 list-none divide-y divide-surface-300 border-y border-surface-300 p-0 dark:divide-surface-700 dark:border-surface-700 @min-[800px]:hidden">
      <li v-for="movement in rows" :key="movement.id" class="grid gap-3 py-4">
        <div class="flex flex-wrap items-center justify-between gap-2">
          <Tag :severity="movement.isCashIn ? 'success' : 'danger'" :value="t(movement.isCashIn ? 'Cash In' : 'Cash Out')" />
          <span class="min-w-0 wrap-anywhere font-semibold tabular-nums">
            <span class="sr-only">{{ t("Amount") }}: </span>{{ movement.isCashIn ? '+' : '−' }}<ShiftAmount :amount="movement.amount" />
          </span>
        </div>
        <dl class="grid grid-cols-[minmax(0,2fr)_minmax(0,3fr)] items-baseline gap-x-3 gap-y-1 wrap-anywhere [&>dd]:text-end">
          <dt class="text-sm text-surface-600 dark:text-surface-300">{{ t("Reason") }}</dt><dd class="m-0 whitespace-pre-line">{{ movement.reason }}</dd>
          <dt class="text-sm text-surface-600 dark:text-surface-300">{{ t("Registered by") }}</dt><dd class="m-0">{{ movement.actor }}</dd>
          <dt class="text-sm text-surface-600 dark:text-surface-300">{{ t("Created At") }}</dt><dd class="m-0 tabular-nums">{{ movement.time }}</dd>
        </dl>
      </li>
    </ul>
  </template>
</template>
