<script setup lang="ts">
import { Card, Tag } from "primevue";
import { computed } from "vue";
import { useI18n } from "vue-i18n";
import { useDatetimeFormatter } from "@composables/useDatetimeFormatter";
import ShiftAmount from "@pages/CashRegisterShifts/Components/ShiftAmount.vue";
import type { ShiftCorrection } from "@app-types/cash-register-types";

const props = defineProps<{ corrections: ShiftCorrection[] }>();
const { t } = useI18n();
// Vue removes line breaks between elements; keep adjacent text from running together.
const textSeparator = " ";
const { formatDatetime } = useDatetimeFormatter();
const byId = computed(() => new Map(props.corrections.map(item => [item.id, item])));
const supersededMovementIds = computed(() => new Set(props.corrections.flatMap(item =>
  item.movement_id !== null && item.previous_id !== null ? [item.previous_id] : [],
)));

function actionLabel(item: ShiftCorrection) {
  if (item.movement_id === null) return "Opening corrected";
  if (item.action === "annul") return "Annulled without replacement";
  return item.previous_id !== null && byId.value.get(item.previous_id)?.action === "annul" ? "Linked rectification" : "Annulled and replaced";
}
</script>

<template>
  <Card v-if="corrections.length" class="min-w-0">
    <template #content>
      <section aria-labelledby="shift-corrections-title">
        <h2 id="shift-corrections-title" class="mb-3 mt-0 text-xl font-semibold">{{ t('Correction history') }}</h2>
        <ol role="list" class="m-0 list-none divide-y divide-surface-200 p-0 dark:divide-surface-700">
          <li v-for="item in corrections" :id="`shift-correction-${item.id}`" :key="item.id" tabindex="-1" class="grid min-w-0 scroll-mt-20 gap-3 py-4 wrap-anywhere">
            <div class="flex flex-wrap items-center gap-2">
              <h3 class="m-0 font-semibold">#{{ item.id }} · {{ t(actionLabel(item)) }}</h3>
              <Tag severity="secondary" :value="t(item.mode === 'historical' ? 'Historical clarification' : 'Corrected while open')" />
            </div>
            <dl class="m-0 grid grid-cols-[minmax(0,2fr)_minmax(0,3fr)] items-baseline gap-x-3 gap-y-1 text-sm [&>dd]:m-0 [&>dt]:text-surface-600 dark:[&>dt]:text-surface-300">
              <dt>{{ t('Original evidence') }}</dt>
              <dd>
                <a v-if="item.movement_id === null" href="#shift-original-opening" class="underline">{{ t('Original opening balance') }}</a>
                <a v-else href="#shift-movements-title" class="underline">{{ t('Movement') }} #{{ item.movement_id }}</a>
              </dd>
              <template v-if="item.previous_id !== null">
                <dt>{{ t('Previous correction') }}</dt><dd><a :href="`#shift-correction-${item.previous_id}`" class="underline">#{{ item.previous_id }}</a></dd>
              </template>
              <template v-if="item.amount !== null">
                <dt>{{ t('Corrected amount') }}</dt>{{ textSeparator }}
                <dd class="font-medium tabular-nums">
                  <span v-if="item.type">{{ t(item.type === 'cash_in' ? 'Cash In' : 'Cash Out') }} · </span><ShiftAmount :amount="item.amount" />
                  <template v-if="item.movement_id !== null && supersededMovementIds.has(item.id)">
                    {{ textSeparator }}<Tag severity="secondary" :value="t('Annulled')" />
                  </template>
                </dd>{{ textSeparator }}
              </template>
              <dt>{{ t('Reason') }}</dt><dd class="whitespace-pre-line">{{ item.reason }}</dd>
              <dt>{{ t('Corrected by') }}</dt><dd>{{ item.actor?.full_name ?? t('Not documented') }}</dd>
              <dt>{{ t('Created At') }}</dt><dd><time v-if="item.created_at" :datetime="item.created_at">{{ formatDatetime(item.created_at) }}</time><span v-else>{{ t('Not documented') }}</span></dd>
              <dt>{{ t('Original precision') }}</dt><dd>{{ item.original_precision ?? t('Not documented') }}</dd>
              <template v-if="item.precision_evidence">
                <dt>{{ t('Documentary evidence') }}</dt><dd class="whitespace-pre-line">{{ item.precision_evidence }}</dd>
              </template>
            </dl>
          </li>
        </ol>
      </section>
    </template>
  </Card>
</template>
