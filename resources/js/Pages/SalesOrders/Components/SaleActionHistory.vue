<script setup lang="ts">
import { useDatetimeFormatter } from "@composables/useDatetimeFormatter";
import type { SaleActionHistoryEntry } from "@/Types/sales-order-types";
import { Card } from "primevue";
import { useId } from "vue";
import { useI18n } from "vue-i18n";

defineProps<{ entries?: SaleActionHistoryEntry[] }>();

const { t } = useI18n();
const { formatDatetimeWithOffset } = useDatetimeFormatter();
const headingId = useId();
const labels = {
  edited: "Sale edited",
  validated: "Sale validated",
  reopened: "Sale reopened",
} satisfies Record<SaleActionHistoryEntry["action"], string>;
</script>

<template>
  <section v-if="entries?.length" :aria-labelledby="headingId" class="min-w-0">
    <Card>
      <template #title>
        <h2 :id="headingId" class="m-0 text-xl font-semibold">{{ t("Sale action history") }}</h2>
      </template>
      <template #content>
        <ol class="m-0 list-none border-s border-surface-300 p-0 dark:border-surface-600" role="list">
          <li
            v-for="(entry, index) in entries"
            :key="`${entry.recorded_at}:${index}`"
            class="relative py-2 ps-4 before:absolute before:start-0 before:top-4 before:size-2 before:-translate-x-1/2 before:rounded-full before:bg-surface-500 first:pt-0 first:before:top-2 last:pb-0 dark:before:bg-surface-400"
          >
            <p class="m-0 font-semibold">{{ t(labels[entry.action]) }}</p>
            <p class="m-0 wrap-anywhere text-surface-700 dark:text-surface-200">
              {{ entry.actor_name ?? t("Actor unavailable") }}
            </p>
            <time :datetime="entry.recorded_at" class="block text-sm text-surface-700 tabular-nums dark:text-surface-200">
              {{ formatDatetimeWithOffset(entry.recorded_at) }}
            </time>
          </li>
        </ol>
      </template>
    </Card>
  </section>
</template>
