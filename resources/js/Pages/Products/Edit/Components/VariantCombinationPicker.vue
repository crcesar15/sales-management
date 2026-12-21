<script setup lang="ts">
import { Button, Select } from "primevue";
import { computed, ref, watch } from "vue";
import { useI18n } from "vue-i18n";
import type { ProductOption, ProductVariantInline } from "@app-types/product-types";
import { variantKey } from "../variant-draft-types";
import type { PendingVariant } from "../variant-draft-types";

const props = defineProps<{ options: ProductOption[]; variants: ProductVariantInline[]; pending: PendingVariant[]; disabled: boolean }>();
const emit = defineEmits<{ toggle: [ids: number[]]; cancel: [] }>();
const { t } = useI18n();
const selected = ref<Record<number, number | null>>({});
const layer = ref<number | null>(props.options[2]?.values[0]?.id ?? null);
const key = variantKey;
const existing = computed(() => new Set(props.variants
  .filter((variant) => (variant.values?.length ?? 0) > 0)
  .map((variant) => key((variant.values ?? []).map((value) => value.id)))));
const bounded = computed(() => props.options.length > 0 && props.options.length <= 3 &&
  props.options.every((option) => option.values.length > 0) &&
  props.options.reduce((count, option) => count * option.values.length, 1) <= 100);
const layerValid = computed(() => props.options.length !== 3 || props.options[2].values.some((value) => value.id === layer.value));
const selectionIds = computed(() => props.options.map((option) => selected.value[option.id]));
const stale = computed(() => Object.entries(selected.value).some(([optionId, id]) => {
  if (id == null) return false;
  const option = props.options.find((item) => item.id === Number(optionId));
  return !option || !option.values.some((value) => value.id === id);
}));
const complete = computed(() => !stale.value && props.options.length > 0 && selectionIds.value.every((id, index) =>
  id != null && props.options[index].values.some((value) => value.id === id)));
const exists = computed(() => complete.value && existing.value.has(key(selectionIds.value as number[])));
const isSelected = (ids: number[]) => props.pending.some((item) => item.key === key(ids));
const isExisting = (ids: number[]) => existing.value.has(key(ids));
const setSelection = (ids: number[]) => {
  if (props.disabled || isExisting(ids)) return;
  emit("toggle", ids);
};
const candidate = (first: number, second?: number): number[] => [
  first,
  ...(second === undefined ? [] : [second]),
  ...(props.options.length === 3 && layer.value !== null ? [layer.value] : []),
];
const choose = () => {
  if (props.disabled || !complete.value || exists.value) return;
  emit("toggle", selectionIds.value as number[]);
};
const clearSelection = () => { selected.value = {}; };
watch(() => props.options[2]?.values, (values) => {
  if (layer.value === null && values?.length) layer.value = values[0].id;
}, { deep: true });
</script>

<template>
  <section class="@container mb-4 flex min-w-0 flex-col gap-4 rounded-lg border border-surface-300 bg-surface-50 p-4 dark:border-surface-700 dark:bg-surface-900" aria-labelledby="edit-picker-heading">
    <h2 id="edit-picker-heading" tabindex="-1" class="m-0 text-base font-semibold">{{ t("Select combinations") }}</h2>
    <template v-if="bounded">
      <p class="m-0 flex items-center gap-2 text-sm text-surface-700 dark:text-surface-200">
        <span class="inline-flex h-7 w-7 items-center justify-center rounded-md border border-dashed border-surface-500 bg-surface-100 dark:border-surface-400 dark:bg-surface-800" aria-hidden="true"><i class="fa fa-check" /></span>
        {{ t("Already exists") }}
      </p>
      <div v-if="options.length === 3" class="flex flex-wrap items-center gap-2">
        <span class="text-sm font-medium">{{ options[2].name }}</span>
        <Button v-for="value in options[2].values" :key="value.id" :label="value.value" :outlined="layer !== value.id" :aria-pressed="layer === value.id" :disabled="disabled" class="min-h-11" :class="layer === value.id ? '!border-surface-600 !bg-surface-200 !text-surface-900 dark:!border-surface-300 dark:!bg-surface-700 dark:!text-surface-100' : 'dark:!border-surface-400 dark:!text-surface-200'" @click="layer = value.id" />
      </div>
      <div v-if="options.length === 1" class="grid grid-cols-1 gap-2 md:grid-cols-3">
        <h3 class="m-0 text-sm font-medium md:col-span-3">{{ options[0].name }}</h3>
        <template v-for="first in options[0].values" :key="first.id">
          <span v-if="isExisting(candidate(first.id))" role="img" :aria-label="`${options[0].name}: ${first.value} — ${t('Already exists')}`" class="inline-flex min-h-11 max-w-full items-center justify-center gap-2 break-words rounded-md border border-dashed border-surface-500 bg-surface-100 px-3 py-2 text-sm text-surface-700 dark:border-surface-400 dark:bg-surface-800 dark:text-surface-200">{{ first.value }} <i class="fa fa-check" aria-hidden="true" /></span>
          <Button v-else :label="first.value" :icon="isSelected(candidate(first.id)) ? 'fa fa-check' : 'fa fa-plus'" :outlined="!isSelected(candidate(first.id))" :aria-pressed="isSelected(candidate(first.id))" :disabled="disabled" class="min-h-11" :class="isSelected(candidate(first.id)) ? '!border-primary-700 !bg-surface-100 !text-primary-700 dark:!border-primary-300 dark:!bg-surface-700 dark:!text-surface-100' : 'dark:!border-surface-400 dark:!text-surface-200'" @click="setSelection(candidate(first.id))" />
        </template>
      </div>
      <template v-else-if="options.length >= 2 && layerValid">
        <div class="hidden max-w-full overflow-x-auto @3xl:block">
          <table class="w-full table-fixed border-collapse text-sm" :style="{ minWidth: `${(options[1].values.length + 1) * 120}px` }">
            <thead><tr><th scope="col" class="break-words p-2">{{ options[0].name }} / {{ options[1].name }}</th><th v-for="second in options[1].values" :key="second.id" scope="col" class="break-words p-2">{{ second.value }}</th></tr></thead>
            <tbody><tr v-for="first in options[0].values" :key="first.id">
              <th scope="row" class="break-words p-2">{{ first.value }}</th>
              <td v-for="second in options[1].values" :key="second.id" class="p-2 text-center">
                <span v-if="isExisting(candidate(first.id, second.id))" role="img" :aria-label="`${options[0].name}: ${first.value}, ${options[1].name}: ${second.value}${options.length === 3 ? `, ${options[2].name}: ${options[2].values.find((value) => value.id === layer)?.value}` : ''} — ${t('Already exists')}`" class="inline-flex min-h-11 w-full items-center justify-center rounded-md border border-dashed border-surface-500 bg-surface-100 px-3 py-2 text-surface-700 dark:border-surface-400 dark:bg-surface-800 dark:text-surface-200"><i class="fa fa-check" aria-hidden="true" /></span>
                <Button v-else :icon="isSelected(candidate(first.id, second.id)) ? 'fa fa-check' : 'fa fa-plus'" :aria-label="`${options[0].name}: ${first.value}, ${options[1].name}: ${second.value}${options.length === 3 ? `, ${options[2].name}: ${options[2].values.find((value) => value.id === layer)?.value}` : ''}`" :outlined="!isSelected(candidate(first.id, second.id))" :aria-pressed="isSelected(candidate(first.id, second.id))" :disabled="disabled" class="min-h-11 !w-full" :class="isSelected(candidate(first.id, second.id)) ? '!border-primary-700 !bg-surface-100 !text-primary-700 dark:!border-primary-300 dark:!bg-surface-700 dark:!text-surface-100' : 'dark:!border-surface-400 dark:!text-surface-200'" @click="setSelection(candidate(first.id, second.id))" />
              </td>
            </tr></tbody>
          </table>
        </div>
        <div class="flex flex-col gap-4 @3xl:hidden">
          <div v-for="first in options[0].values" :key="first.id" class="flex flex-col gap-2">
            <h3 class="m-0 text-sm font-semibold">{{ options[0].name }}: {{ first.value }}</h3>
            <template v-for="second in options[1].values" :key="second.id">
              <span v-if="isExisting(candidate(first.id, second.id))" role="img" :aria-label="`${options[0].name}: ${first.value}, ${options[1].name}: ${second.value}${options.length === 3 ? `, ${options[2].name}: ${options[2].values.find((value) => value.id === layer)?.value}` : ''} — ${t('Already exists')}`" class="inline-flex min-h-11 max-w-full items-center justify-center gap-2 break-words rounded-md border border-dashed border-surface-500 bg-surface-100 px-3 py-2 text-sm text-surface-700 dark:border-surface-400 dark:bg-surface-800 dark:text-surface-200">{{ second.value }} <i class="fa fa-check" aria-hidden="true" /></span>
              <Button v-else :label="second.value" :icon="isSelected(candidate(first.id, second.id)) ? 'fa fa-check' : 'fa fa-plus'" :aria-label="`${options[0].name}: ${first.value}, ${options[1].name}: ${second.value}${options.length === 3 ? `, ${options[2].name}: ${options[2].values.find((value) => value.id === layer)?.value}` : ''}`" :outlined="!isSelected(candidate(first.id, second.id))" :aria-pressed="isSelected(candidate(first.id, second.id))" :disabled="disabled" class="min-h-11" :class="isSelected(candidate(first.id, second.id)) ? '!border-primary-700 !bg-surface-100 !text-primary-700 dark:!border-primary-300 dark:!bg-surface-700 dark:!text-surface-100' : 'dark:!border-surface-400 dark:!text-surface-200'" @click="setSelection(candidate(first.id, second.id))" />
            </template>
          </div>
        </div>
      </template>
    </template>
    <p v-if="bounded && !layerValid" role="status" class="m-0 text-sm text-surface-700 dark:text-surface-200">{{ t("Selection is no longer available. Choose again.") }}</p>
    <div v-if="!bounded" class="grid grid-cols-1 gap-4 md:grid-cols-2">
      <div v-for="option in options" :key="option.id" class="flex min-w-0 flex-col gap-2">
        <label :for="`picker-option-${option.id}`">{{ option.name }}</label>
        <Select :input-id="`picker-option-${option.id}`" v-model="selected[option.id]" :options="option.values" option-label="value" option-value="id" :disabled="disabled" :placeholder="t('Select {name}', { name: option.name })" />
      </div>
    </div>
    <p v-if="exists" role="status" class="m-0 text-sm text-surface-700 dark:text-surface-200">{{ t("Already exists") }}</p>
    <p v-else-if="stale" role="status" class="m-0 text-sm text-surface-700 dark:text-surface-200">{{ t("Selection is no longer available. Choose again.") }}</p>
    <p v-if="complete" class="m-0 break-words text-sm text-surface-700 dark:text-surface-200">
      {{ t("Selected combination") }}: {{ options.map((option) => `${option.name}: ${option.values.find((value) => value.id === selected[option.id])?.value}`).join(", ") }}
    </p>
    <div class="flex flex-wrap gap-2">
      <Button :label="t('Close')" severity="secondary" outlined @click="emit('cancel')" />
      <Button v-if="stale" :label="t('Clear selection')" severity="secondary" text @click="clearSelection" />
      <Button v-if="!bounded" :label="complete && isSelected(selectionIds as number[]) ? t('Remove from pending') : t('Add to pending')" :aria-pressed="complete && isSelected(selectionIds as number[])" :disabled="disabled || !complete || exists" @click="choose" />
    </div>
  </section>
</template>
