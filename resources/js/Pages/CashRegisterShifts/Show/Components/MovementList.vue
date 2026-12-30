<script setup lang="ts">
import { Button, Column, DataTable } from "primevue";
import { computed } from "vue";
import { useI18n } from "vue-i18n";
import ShiftAmount from "@pages/CashRegisterShifts/Components/ShiftAmount.vue";
import { useDatetimeFormatter } from "@composables/useDatetimeFormatter";
import type { CashRegisterMovementResponse, ShiftCancellationCashOutflow, ShiftCorrection } from "@app-types/cash-register-types";

const props = defineProps<{
  movements: CashRegisterMovementResponse[];
  cancellationCashOutflows: ShiftCancellationCashOutflow[];
  latest: Map<number | null, ShiftCorrection>;
  canCorrect: boolean;
}>();
const emit = defineEmits<{ correct: [id: number, event: MouseEvent] }>();
const { t } = useI18n();
const { formatDatetime } = useDatetimeFormatter();
const rows = computed(() => {
  const manual = props.movements.map(movement => ({
    key: `movement-${movement.id}`,
    movementId: movement.id,
    identifier: `#${movement.id}`,
    saleReference: null,
    amount: movement.amount,
    reason: movement.reason,
    actor: movement.user?.full_name ?? "---",
    time: formatDatetime(movement.created_at),
    recordedAt: movement.created_at ?? "",
    isCashIn: movement.type === "cash_in",
    latest: props.latest.get(movement.id),
  }));
  if (!props.cancellationCashOutflows.length) return manual;

  const returns = props.cancellationCashOutflows.map(outflow => ({
    key: `cancellation-${outflow.id}`,
    movementId: null,
    identifier: null,
    saleReference: t("Sale #{id}", { id: outflow.sale_id }),
    amount: outflow.amount,
    reason: t("Return after sale cancellation"),
    actor: outflow.registered_by ?? "---",
    time: formatDatetime(outflow.recorded_at),
    recordedAt: outflow.recorded_at,
    isCashIn: false,
    latest: undefined,
  }));

  return [...manual, ...returns].sort((a, b) => a.recordedAt.localeCompare(b.recordedAt));
});
const hasCorrections = computed(() => rows.value.some(movement => movement.latest));
const hasActions = computed(() => props.canCorrect && rows.value.some(movement => movement.movementId !== null));
</script>

<template>
  <div v-if="!rows.length" class="grid justify-items-center gap-2 py-8 text-center text-surface-600 dark:text-surface-300">
    <i class="fa fa-receipt text-xl" aria-hidden="true" />
    <p class="m-0">{{ t("No movements recorded") }}</p>
  </div>
  <template v-else>
    <div class="hidden @min-[800px]:block">
      <DataTable
        :value="rows" data-key="key" resizable-columns
        :pt="{
          table: { class: 'w-full table-auto', 'aria-label': t('Movements') },
        }"
      >
        <Column :header="t('Type')" class="w-px">
          <template #body="{ data }">
            <span class="block font-medium whitespace-nowrap">{{ t(data.isCashIn ? 'Cash In' : 'Cash Out') }}</span>
            <span v-if="data.identifier" class="block text-sm tabular-nums whitespace-nowrap text-surface-600 dark:text-surface-300">{{ data.identifier }}</span>
          </template>
        </Column>
        <Column :header="t('Amount')" class="w-px" body-class="text-end! font-medium tabular-nums" :pt="{ columnHeaderContent: { class: 'justify-end' } }">
          <template #body="{ data }">
            <span class="whitespace-nowrap">{{ data.isCashIn ? '+' : '−' }}<ShiftAmount :amount="data.amount" /></span>
            <small v-if="data.latest" class="block text-surface-600 dark:text-surface-300">{{ t('Annulled original') }}</small>
          </template>
        </Column>
        <Column v-if="hasCorrections" :header="t('Latest correction')" body-class="wrap-anywhere">
          <template #body="{ data }">
            <a v-if="data.latest" :href="`#shift-correction-${data.latest.id}`" class="underline">
              <template v-if="data.latest.amount !== null">
                {{ t(data.latest.type === 'cash_in' ? 'Cash In' : 'Cash Out') }} · <ShiftAmount :amount="data.latest.amount" />
              </template>
              <template v-else>{{ t('Annulled') }}</template>
            </a>
            <small v-if="data.latest?.mode === 'historical'" class="block text-surface-600 dark:text-surface-300">{{ t('Historical clarification') }}</small>
          </template>
        </Column>
        <Column :header="t('Reason')" body-class="whitespace-pre-line wrap-anywhere">
          <template #body="{ data }">
            {{ data.reason }}<span v-if="data.saleReference" class="whitespace-nowrap text-surface-600 dark:text-surface-300"> · {{ data.saleReference }}</span>
          </template>
        </Column>
        <Column field="actor" :header="t('Registered by')" body-class="wrap-anywhere" />
        <Column :header="t('Registered on')" class="w-px">
          <template #body="{ data }">
            <time v-if="data.recordedAt" :datetime="data.recordedAt" class="tabular-nums whitespace-nowrap">{{ data.time }}</time>
            <template v-else>{{ data.time }}</template>
          </template>
        </Column>
        <Column v-if="hasActions" :header="t('Action')" class="w-px">
          <template #body="{ data }">
            <Button
              v-if="data.movementId !== null" v-tooltip.top="t('Correct movement')" icon="fa fa-pen" severity="secondary" text class="min-h-11 min-w-11"
              :data-correct-movement="data.movementId" :aria-label="t('Correct movement #{id}', { id: data.movementId })" @click="emit('correct', data.movementId, $event)"
            />
          </template>
        </Column>
      </DataTable>
    </div>
    <ul role="list" class="m-0 list-none divide-y divide-surface-300 border-y border-surface-300 p-0 dark:divide-surface-700 dark:border-surface-700 @min-[800px]:hidden">
      <li v-for="movement in rows" :key="movement.key" class="grid gap-3 py-4">
        <div class="flex flex-wrap items-center justify-between gap-2">
          <div class="flex flex-wrap items-center gap-2">
            <span class="font-medium">{{ t(movement.isCashIn ? 'Cash In' : 'Cash Out') }}</span>
            <span v-if="movement.identifier" class="text-sm tabular-nums text-surface-600 dark:text-surface-300">{{ movement.identifier }}</span>
          </div>
          <Button
            v-if="canCorrect && movement.movementId !== null" v-tooltip.top="t('Correct movement')" icon="fa fa-pen" severity="secondary" text class="min-h-11 min-w-11"
            :data-correct-movement="movement.movementId" :aria-label="t('Correct movement #{id}', { id: movement.movementId })" @click="emit('correct', movement.movementId, $event)"
          />
        </div>
        <dl class="grid grid-cols-[minmax(0,2fr)_minmax(0,3fr)] items-baseline gap-x-3 gap-y-1 wrap-anywhere [&>dd]:text-end">
          <dt class="text-sm text-surface-600 dark:text-surface-300">{{ t(movement.latest ? 'Annulled original' : 'Amount') }}</dt>
          <dd class="m-0 font-semibold tabular-nums">{{ movement.isCashIn ? '+' : '−' }}<ShiftAmount :amount="movement.amount" /></dd>
          <template v-if="movement.latest">
            <dt class="text-sm text-surface-600 dark:text-surface-300">{{ t('Latest correction') }}</dt>
            <dd class="m-0">
              <a :href="`#shift-correction-${movement.latest.id}`" class="underline">
                <template v-if="movement.latest.amount !== null">
                  {{ t(movement.latest.type === 'cash_in' ? 'Cash In' : 'Cash Out') }} · <ShiftAmount :amount="movement.latest.amount" />
                </template>
                <template v-else>{{ t('Annulled') }}</template>
              </a>
              <small v-if="movement.latest.mode === 'historical'" class="block text-surface-600 dark:text-surface-300">{{ t('Historical clarification') }}</small>
            </dd>
          </template>
          <dt class="text-sm text-surface-600 dark:text-surface-300">{{ t("Reason") }}</dt>
          <dd class="m-0 whitespace-pre-line">
            {{ movement.reason }}<span v-if="movement.saleReference" class="whitespace-nowrap text-surface-600 dark:text-surface-300"> · {{ movement.saleReference }}</span>
          </dd>
          <dt class="text-sm text-surface-600 dark:text-surface-300">{{ t("Registered by") }}</dt><dd class="m-0">{{ movement.actor }}</dd>
          <dt class="text-sm text-surface-600 dark:text-surface-300">{{ t("Registered on") }}</dt>
          <dd class="m-0 tabular-nums">
            <time v-if="movement.recordedAt" :datetime="movement.recordedAt">{{ movement.time }}</time>
            <template v-else>{{ movement.time }}</template>
          </dd>
        </dl>
      </li>
    </ul>
  </template>
</template>
