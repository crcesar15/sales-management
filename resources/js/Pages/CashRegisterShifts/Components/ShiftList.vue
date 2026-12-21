<script setup lang="ts">
import { Button, Column, DataTable, Tag } from "primevue";
import { computed } from "vue";
import { router } from "@inertiajs/vue3";
import { useI18n } from "vue-i18n";
import { route } from "ziggy-js";
import Decimal from "decimal.js";
import ShiftAmount from "@pages/CashRegisterShifts/Components/ShiftAmount.vue";
import { useDatetimeFormatter } from "@composables/useDatetimeFormatter";
import type { CashRegisterShiftResponse } from "@app-types/cash-register-types";

const props = defineProps<{ shifts: CashRegisterShiftResponse[]; listUrl: string; stacked: boolean }>();
const { t } = useI18n();
const { formatDatetime } = useDatetimeFormatter();

const statuses = {
  open: { label: "Open", severity: "success" },
  closed: { label: "Closed", severity: "info" },
  forced_close: { label: "Forced", severity: "danger" },
} as const;
const dates = [
  { key: "opened_at", label: "Opening Time" },
  { key: "closed_at", label: "Closing Time" },
] as const;
const amounts = [
  { key: "opening_balance", label: "Opening Balance" },
  { key: "closing_balance", label: "Closing Balance" },
  { key: "difference", label: "Difference" },
] as const;
const rows = computed(() => props.shifts.map(shift => ({
  ...shift,
  register: shift.cash_register?.name ?? "---",
  cashier: shift.user?.full_name ?? "---",
  state: statuses[shift.status],
  opened_at: formatDatetime(shift.opened_at),
  closed_at: formatDatetime(shift.closed_at),
  isShort: shift.exact.difference !== null && new Decimal(shift.exact.difference).isNegative(),
})));
function view(id: number) {
  router.visit(route("shifts.show", { shift: id, _query: { return: props.listUrl } }));
}
</script>

<template>
  <DataTable
    v-if="!stacked"
    :value="rows" data-key="id" lazy resizable-columns
    :pt="{
      table: { class: 'w-full table-fixed', 'aria-label': t('Shifts') },
      headerRow: { class: '[&>th]:px-3! [&>th]:whitespace-normal! [&>th]:wrap-anywhere' },
      bodyRow: { class: '[&>td]:px-3! [&>td]:whitespace-normal! [&>td]:wrap-anywhere' },
    }"
  >
    <Column field="register" :header="t('Cash Register')" class="font-semibold" />
    <Column field="cashier" :header="t('Cashier')" />
    <Column :header="t('Status')" class="w-28">
      <template #body="{ data }">
        <Tag :value="t(data.state.label)" :severity="data.state.severity" class="max-w-full text-center" />
      </template>
    </Column>
    <Column v-for="date in dates" :key="date.key" :field="date.key" :header="t(date.label)" class="tabular-nums" />
    <Column
      v-for="amount in amounts" :key="amount.key" :header="t(amount.label)" class="w-[13%]" body-class="text-end! tabular-nums"
      :pt="{ columnHeaderContent: { class: 'justify-end' } }"
    >
      <template #body="{ data }">
        <Tag v-if="amount.key === 'difference' && data.exact.difference !== null" :severity="data.isShort ? 'danger' : 'success'" class="max-w-full">
          <ShiftAmount :amount="data.exact.difference" />
        </Tag>
        <ShiftAmount v-else :amount="data.exact[amount.key]" />
      </template>
    </Column>
    <Column :header="t('Actions')" class="w-24">
      <template #body="{ data }">
        <Button
          v-tooltip.top="t('View')" :aria-label="`${t('View shift for {register}', { register: data.register })} #${data.id}`"
          icon="fa fa-eye" severity="secondary" text rounded size="large" @click="view(data.id)"
        />
      </template>
    </Column>
  </DataTable>
  <ul v-else role="list" class="m-0 list-none divide-y divide-surface-300 border-y border-surface-300 p-0 dark:divide-surface-700 dark:border-surface-700">
    <li v-for="shift in rows" :key="shift.id" class="grid gap-3 py-4">
      <div class="flex items-center justify-between gap-2">
        <div class="min-w-0 wrap-anywhere">
          <h2 class="m-0 text-base font-semibold">{{ shift.register }}</h2>
          <p class="m-0 text-surface-600 dark:text-surface-300">{{ t("Cashier") }}: {{ shift.cashier }}</p>
        </div>
        <Button
          v-tooltip.top="t('View')" :aria-label="`${t('View shift for {register}', { register: shift.register })} #${shift.id}`"
          icon="fa fa-eye" severity="secondary" text rounded size="large" class="min-h-11 min-w-11 shrink-0" @click="view(shift.id)"
        />
      </div>
      <Tag :value="t(shift.state.label)" :severity="shift.state.severity" class="justify-self-start" />
      <dl class="grid grid-cols-[auto_minmax(0,1fr)] items-baseline gap-x-3 gap-y-1 wrap-anywhere tabular-nums">
        <template v-for="date in dates" :key="date.key">
          <dt class="text-sm text-surface-600 dark:text-surface-300">{{ t(date.label) }}</dt><dd class="m-0 text-end">{{ shift[date.key] }}</dd>
        </template>
        <template v-for="amount in amounts" :key="amount.key">
          <dt class="text-sm text-surface-600 dark:text-surface-300">{{ t(amount.label) }}</dt>
          <dd class="m-0 text-end">
            <Tag v-if="amount.key === 'difference' && shift.exact.difference !== null" :severity="shift.isShort ? 'danger' : 'success'">
              <ShiftAmount :amount="shift.exact.difference" />
            </Tag>
            <ShiftAmount v-else :amount="shift.exact[amount.key]" />
          </dd>
        </template>
      </dl>
    </li>
  </ul>
</template>
