<script setup lang="ts">
import { computed } from "vue";
import { Button, Tag } from "primevue";
import { useI18n } from "vue-i18n";

const { paymentId, paymentIdentity, expanded } = defineProps<{
  paymentId: number;
  paymentIdentity?: boolean;
  method: string;
  appliedAmount: string;
  facts: { label: string; value: string; datetime?: string }[];
  incomplete: boolean;
  annulledLabel?: string;
  expanded: boolean;
  detailsId: string;
}>();

const emit = defineEmits<{ toggle: [] }>();
const { t } = useI18n();
const identity = computed(() => t(paymentIdentity ? "Payment #{id}" : "Receipt #{id}", { id: paymentId }));
const disclosureLabel = computed(() => t(paymentIdentity
  ? expanded ? "Hide payment #{id} details" : "View payment #{id} details"
  : expanded ? "Hide receipt #{id} details" : "View receipt #{id} details", { id: paymentId }));
</script>

<template>
  <li class="min-w-0 px-3 py-2 wrap-anywhere">
    <div class="grid grid-cols-[minmax(0,1fr)_auto] items-start gap-2">
      <div class="flex min-w-0 flex-wrap items-start justify-between gap-x-3 gap-y-1 py-1">
        <div class="min-w-0">
          <div class="font-semibold">{{ method }}</div>
          <div class="text-sm text-surface-600 dark:text-surface-300">{{ identity }}</div>
        </div>
        <div class="min-w-0 text-right">
          <div class="text-sm text-surface-600 dark:text-surface-300">{{ t("Amount applied") }}</div>
          <div class="font-semibold tabular-nums">{{ appliedAmount }}</div>
        </div>
      </div>
      <Button
        v-if="!paymentIdentity || facts.length" type="button" severity="secondary" text rounded
        :icon="expanded ? 'fa fa-chevron-up' : 'fa fa-chevron-down'"
        class="min-h-11 min-w-11 shrink-0"
        :aria-label="disclosureLabel" :title="disclosureLabel"
        :aria-expanded="expanded" :aria-controls="detailsId"
        data-receipt-disclosure @click="emit('toggle')" />
    </div>
    <div v-if="annulledLabel || incomplete" class="mt-2 flex flex-wrap gap-2">
      <Tag v-if="annulledLabel" severity="warn" :value="annulledLabel" />
      <Tag v-if="incomplete" severity="secondary" :value="t('Incomplete receipt evidence')" />
    </div>
    <div v-if="!paymentIdentity || facts.length" v-show="expanded" :id="detailsId" class="mt-2 border-t border-surface-200 pt-2 dark:border-surface-700">
      <dl v-if="facts.length" class="m-0 grid gap-2">
        <div v-for="fact in facts" :key="fact.label" class="flex flex-wrap items-baseline justify-between gap-x-3">
          <dt class="text-sm text-surface-600 dark:text-surface-300">{{ t(fact.label) }}</dt>
          <dd class="m-0 min-w-0 text-right tabular-nums">
            <time v-if="fact.datetime" :datetime="fact.datetime">{{ fact.value }}</time>
            <template v-else>{{ fact.value }}</template>
          </dd>
        </div>
      </dl>
      <p v-else class="m-0 text-sm text-surface-600 dark:text-surface-300">{{ t("No additional receipt details") }}</p>
    </div>
  </li>
</template>
