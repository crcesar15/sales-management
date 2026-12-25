<script setup lang="ts">
import { Step, StepList, Stepper } from "primevue";
import { computed } from "vue";
import { useI18n } from "vue-i18n";
import type { SalesOrderStatus } from "@/Types/sales-order-types";

const props = defineProps<{ status?: SalesOrderStatus; readOnlyProgress?: boolean }>();
const { t } = useI18n();

const steps = [
  { status: "draft", label: "Draft" },
  { status: "validated", label: "Validated" },
  { status: "fulfilled", label: "Fulfilled" },
  { status: "completed", label: "Completed" },
] as const;

const activeStep = computed(() => String(Math.max(1, steps.findIndex((step) => step.status === props.status) + 1)));
const stepperPt = { root: { class: "pointer-events-none" }, step: { class: "pointer-events-none" } };
</script>

<template>
  <div v-if="status" class="mb-0">
    <ol
      v-if="readOnlyProgress && status !== 'cancelled'"
      role="list"
      :aria-label="t('Sale status')"
      class="m-0 hidden list-none items-center gap-2 px-2 py-2 font-semibold xl:flex"
    >
      <li
        v-for="(step, index) in steps"
        :key="step.status"
        :aria-current="step.status === status ? 'step' : undefined"
        class="flex min-w-0 items-center gap-2 [&:not(:last-child)]:flex-1 [&:not(:last-child)]:after:h-px [&:not(:last-child)]:after:flex-1 [&:not(:last-child)]:after:bg-surface-300 dark:[&:not(:last-child)]:after:bg-surface-700"
        :class="step.status === status ? 'text-primary' : 'text-surface-600 dark:text-surface-400'"
      >
        <span
          aria-hidden="true"
          class="grid size-8 shrink-0 place-items-center rounded-full border"
          :class="step.status === status ? 'border-primary bg-primary text-primary-contrast' : 'border-surface-300 dark:border-surface-700'"
        >{{ index + 1 }}</span>
        <span class="wrap-anywhere">{{ t(step.label) }}</span>
      </li>
    </ol>
    <Stepper v-else-if="status !== 'cancelled'" :value="activeStep" :pt="stepperPt" class="hidden xl:block">
      <StepList>
        <Step v-for="(step, index) in steps" :key="step.status" :value="String(index + 1)">
          {{ t(step.label) }}
        </Step>
      </StepList>
    </Stepper>
  </div>
</template>
