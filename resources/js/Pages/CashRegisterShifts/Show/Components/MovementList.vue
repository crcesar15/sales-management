<script setup lang="ts">
import { Button, Column, DataTable, Tag } from "primevue";
import { computed } from "vue";
import { useI18n } from "vue-i18n";
import ShiftAmount from "@pages/CashRegisterShifts/Components/ShiftAmount.vue";
import { useDatetimeFormatter } from "@composables/useDatetimeFormatter";
import type { CashRegisterMovementResponse, ShiftCorrection } from "@app-types/cash-register-types";

const props = defineProps<{
  movements: CashRegisterMovementResponse[];
  latest: Map<number | null, ShiftCorrection>;
  canCorrect: boolean;
}>();
const emit = defineEmits<{ correct: [id: number, event: MouseEvent] }>();
const { t } = useI18n();
const { formatDatetime } = useDatetimeFormatter();
const rows = computed(() => props.movements.map(movement => ({
  ...movement,
  actor: movement.user?.full_name ?? "---",
  time: formatDatetime(movement.created_at),
  isCashIn: movement.type === "cash_in",
  latest: props.latest.get(movement.id),
})));
const hasCorrections = computed(() => rows.value.some(movement => movement.latest));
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
            <span class="block text-sm tabular-nums">#{{ data.id }}</span>
            <Tag :severity="data.isCashIn ? 'success' : 'danger'" :value="t(data.isCashIn ? 'Cash In' : 'Cash Out')" class="max-w-full text-center" />
          </template>
        </Column>
        <Column :header="t('Amount')" class="w-36" body-class="text-end! font-medium tabular-nums" :pt="{ columnHeaderContent: { class: 'justify-end' } }">
          <template #body="{ data }">
            {{ data.isCashIn ? '+' : '−' }}<ShiftAmount :amount="data.amount" />
            <small v-if="data.latest" class="block text-surface-600 dark:text-surface-300">{{ t('Annulled original') }}</small>
          </template>
        </Column>
        <Column v-if="hasCorrections" :header="t('Latest correction')">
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
        <Column field="reason" :header="t('Reason')" />
        <Column field="actor" :header="t('Registered by')" />
        <Column field="time" :header="t('Created At')" class="w-40 tabular-nums" />
        <Column v-if="canCorrect" :header="t('Action')" class="w-24">
          <template #body="{ data }">
            <Button
              v-tooltip.top="t('Correct movement')" icon="fa fa-pen" severity="secondary" text class="min-h-11 min-w-11"
              :data-correct-movement="data.id" :aria-label="t('Correct movement #{id}', { id: data.id })" @click="emit('correct', data.id, $event)"
            />
          </template>
        </Column>
      </DataTable>
    </div>
    <ul role="list" class="m-0 list-none divide-y divide-surface-300 border-y border-surface-300 p-0 dark:divide-surface-700 dark:border-surface-700 @min-[800px]:hidden">
      <li v-for="movement in rows" :key="movement.id" class="grid gap-3 py-4">
        <div class="flex flex-wrap items-center justify-between gap-2">
          <div class="flex flex-wrap items-center gap-2">
            <span class="text-sm tabular-nums">#{{ movement.id }}</span>
            <Tag :severity="movement.isCashIn ? 'success' : 'danger'" :value="t(movement.isCashIn ? 'Cash In' : 'Cash Out')" />
          </div>
          <Button
            v-if="canCorrect" v-tooltip.top="t('Correct movement')" icon="fa fa-pen" severity="secondary" text class="min-h-11 min-w-11"
            :data-correct-movement="movement.id" :aria-label="t('Correct movement #{id}', { id: movement.id })" @click="emit('correct', movement.id, $event)"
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
          <dt class="text-sm text-surface-600 dark:text-surface-300">{{ t("Reason") }}</dt><dd class="m-0 whitespace-pre-line">{{ movement.reason }}</dd>
          <dt class="text-sm text-surface-600 dark:text-surface-300">{{ t("Registered by") }}</dt><dd class="m-0">{{ movement.actor }}</dd>
          <dt class="text-sm text-surface-600 dark:text-surface-300">{{ t("Created At") }}</dt><dd class="m-0 tabular-nums">{{ movement.time }}</dd>
        </dl>
      </li>
    </ul>
  </template>
</template>
