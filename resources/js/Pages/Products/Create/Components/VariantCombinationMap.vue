<script setup lang="ts">
import { computed, nextTick, ref, watch } from "vue";
import { useI18n } from "vue-i18n";
import type { CreateVariant } from "@app-types/product-types";

const props = defineProps<{
  options: Array<{ name: string; values: string[] }>;
  candidates: CreateVariant[];
  variants: CreateVariant[];
  direct?: boolean;
}>();
const emit = defineEmits<{ add: [variants: CreateVariant[]]; "update:variants": [variants: CreateVariant[]] }>();
const { t } = useI18n();
const selected = ref<string[]>([]);
const activeLayer = ref(props.options[2]?.values[0] ?? "");
const result = ref<HTMLElement | null>(null);
const addedCount = ref<number | null>(null);
const existing = computed(() => new Set(props.variants.map((variant) => variant.key)));
const marked = computed(() => props.direct ? existing.value : new Set(selected.value));
const layerRows = computed(() => props.candidates.filter((candidate) =>
  props.options.length < 3 || candidate.option_values[props.options[2].name] === activeLayer.value,
));
const markedRows = computed(() => props.candidates.filter((candidate) => marked.value.has(candidate.key) && (props.direct || !existing.value.has(candidate.key))));
const layerCount = (layer: string) => props.candidates.filter((row) =>
  row.option_values[props.options[2].name] === layer && marked.value.has(row.key) && (props.direct || !existing.value.has(row.key)),
).length;
const findRow = (first: string, second?: string) => layerRows.value.find((row) =>
  row.option_values[props.options[0].name] === first &&
  (second === undefined || row.option_values[props.options[1].name] === second),
);
const label = (row: CreateVariant) => props.options.map((option) => `${option.name}: ${row.option_values[option.name]}`).join(", ");
const state = (row: CreateVariant) => !props.direct && existing.value.has(row.key) ? t("Already added") : marked.value.has(row.key) ? t(props.direct ? "Included" : "Marked") : t(props.direct ? "Include" : "Not marked");
const toggle = (row: CreateVariant) => {
  if (props.direct) {
    emit("update:variants", existing.value.has(row.key) ? props.variants.filter((variant) => variant.key !== row.key) : [...props.variants, row]);
    return;
  }
  if (existing.value.has(row.key)) return;
  addedCount.value = null;
  selected.value = marked.value.has(row.key) ? selected.value.filter((key) => key !== row.key) : [...selected.value, row.key];
};
const markLayer = () => {
  if (props.direct) {
    emit("update:variants", [...props.variants, ...layerRows.value.filter((row) => !existing.value.has(row.key))]);
    return;
  }
  addedCount.value = null;
  selected.value = [...new Set([...selected.value, ...layerRows.value.filter((row) => !existing.value.has(row.key)).map((row) => row.key)])];
};
const clearLayer = () => {
  if (props.direct) {
    const keys = new Set(layerRows.value.map((row) => row.key));
    emit("update:variants", props.variants.filter((row) => !keys.has(row.key)));
    return;
  }
  addedCount.value = null;
  const keys = new Set(layerRows.value.map((row) => row.key));
  selected.value = selected.value.filter((key) => !keys.has(key));
};
const addMarked = () => {
  if (!markedRows.value.length) return;
  addedCount.value = markedRows.value.length;
  emit("add", markedRows.value);
  selected.value = [];
  nextTick(() => result.value?.focus());
};
watch(() => props.candidates, (rows) => {
  const keys = new Set(rows.map((row) => row.key));
  selected.value = selected.value.filter((key) => keys.has(key));
});
watch(existing, (keys) => {
  if (!props.direct) selected.value = selected.value.filter((key) => !keys.has(key));
});
watch(() => props.options[2]?.values, (values) => {
  if (!values?.includes(activeLayer.value)) activeLayer.value = values?.[0] ?? "";
}, { deep: true });
</script>

<template>
  <div class="flex min-w-0 flex-col gap-4">
    <div class="flex min-w-0 flex-col items-start gap-3 lg:flex-row lg:flex-wrap lg:items-center">
    <p ref="result" tabindex="-1" class="m-0 rounded-sm text-sm text-surface-700 focus-visible:outline focus-visible:outline-2 focus-visible:outline-primary-500 dark:text-surface-200">
      <span v-if="!direct && addedCount !== null" role="status">{{ t("Variants added: {count}", { count: addedCount }) }}. </span>{{ t("Marked combinations: {count}", { count: markedRows.length }) }}
    </p>
    <div v-if="options.length === 3" class="flex min-w-0 flex-wrap items-center gap-2">
      <span class="max-w-full break-words text-sm font-medium">{{ options[2].name }}</span>
      <div class="flex min-w-0 max-w-full flex-wrap gap-2">
        <button v-for="layer in options[2].values" :key="layer" type="button" class="min-h-11 max-w-full break-words rounded-md border px-3 py-2 text-sm focus-visible:outline focus-visible:outline-2 focus-visible:outline-primary-500" :class="activeLayer === layer ? 'border-primary-500 bg-surface-100 font-semibold text-primary-700 dark:bg-surface-700 dark:text-primary-300' : 'border-surface-300 dark:border-surface-600'" :aria-pressed="activeLayer === layer" @click="activeLayer = layer">
          <i v-if="activeLayer === layer" class="fa fa-check" aria-hidden="true" /> {{ layer }} ({{ layerCount(layer) }})
        </button>
      </div>
    </div>
    <div class="flex min-w-0 max-w-full flex-wrap gap-2">
      <button type="button" class="min-h-11 max-w-full break-words rounded-md border border-surface-300 px-3 py-2 text-sm focus-visible:outline focus-visible:outline-2 focus-visible:outline-primary-500 dark:border-surface-600" @click="markLayer">{{ direct ? (options.length === 3 ? t("Mark all in {layer}", { layer: activeLayer }) : t("Mark all")) : t("Mark this group") }}</button>
      <button type="button" class="min-h-11 max-w-full break-words rounded-md border border-surface-300 px-3 py-2 text-sm focus-visible:outline focus-visible:outline-2 focus-visible:outline-primary-500 dark:border-surface-600" @click="clearLayer">{{ direct ? (options.length === 3 ? t("Clear {layer}", { layer: activeLayer }) : t("Clear selection")) : t("Clear this group") }}</button>
    </div>
    </div>
    <div v-if="options.length === 1" class="grid grid-cols-1 gap-2 md:grid-cols-3">
      <template v-for="row in layerRows" :key="row.key">
        <span v-if="!direct && existing.has(row.key)" class="max-w-full break-words rounded-md border border-surface-300 px-3 py-2 text-sm dark:border-surface-600">{{ label(row) }} — {{ state(row) }}</span>
        <button v-else type="button" class="min-h-11 w-full min-w-0 break-words rounded-md border px-3 py-2 text-sm focus-visible:outline focus-visible:outline-2 focus-visible:outline-primary-500" :class="marked.has(row.key) ? 'border-primary-500 bg-surface-100 font-semibold text-primary-700 dark:bg-surface-700 dark:text-primary-300' : 'border-surface-300 dark:border-surface-600'" :aria-pressed="marked.has(row.key)" :aria-label="`${label(row)} — ${state(row)}`" @click="toggle(row)">{{ row.option_values[options[0].name] }} <span v-if="!direct">—</span> <i :class="marked.has(row.key) ? 'fa fa-check' : 'fa fa-plus'" aria-hidden="true" /> <span v-if="!direct">{{ state(row) }}</span></button>
      </template>
    </div>
    <template v-else>
      <div class="hidden max-w-full overflow-x-auto md:block">
        <table class="w-full table-fixed border-collapse text-sm" :style="{ minWidth: `${(options[1].values.length + 1) * 120}px` }">
          <thead><tr><th scope="col" class="break-words p-2 text-center">{{ options[0].name }} / {{ options[1].name }}</th><th v-for="column in options[1].values" :key="column" scope="col" class="break-words p-2 text-center">{{ column }}</th></tr></thead>
          <tbody>
            <tr v-for="first in options[0].values" :key="first">
              <th scope="row" class="break-words p-2 text-center">{{ first }}</th>
              <td v-for="second in options[1].values" :key="second" class="p-2">
                <template v-if="findRow(first, second)">
                  <span v-if="!direct && existing.has(findRow(first, second)!.key)" class="text-surface-600 dark:text-surface-300">{{ t("Already added") }}</span>
                  <button v-else type="button" class="min-h-11 w-full break-words rounded-md border px-3 py-2 text-center focus-visible:outline focus-visible:outline-2 focus-visible:outline-primary-500" :class="marked.has(findRow(first, second)!.key) ? 'border-primary-500 bg-surface-100 font-semibold text-primary-700 dark:bg-surface-700 dark:text-primary-300' : 'border-surface-300 dark:border-surface-600'" :aria-pressed="marked.has(findRow(first, second)!.key)" :aria-label="`${label(findRow(first, second)!)} — ${state(findRow(first, second)!)}`" @click="toggle(findRow(first, second)!)"><i :class="marked.has(findRow(first, second)!.key) ? 'fa fa-check' : 'fa fa-plus'" aria-hidden="true" /> <span v-if="!direct">{{ state(findRow(first, second)!) }}</span></button>
                </template>
              </td>
            </tr>
          </tbody>
        </table>
      </div>
      <div class="flex flex-col gap-4 md:hidden">
        <div v-for="first in options[0].values" :key="first" class="flex flex-col gap-2">
          <h3 class="m-0 break-words text-sm font-semibold">{{ options[0].name }}: {{ first }}</h3>
          <div class="grid grid-cols-1 gap-2">
            <template v-for="row in layerRows.filter((candidate) => candidate.option_values[options[0].name] === first)" :key="row.key">
              <span v-if="!direct && existing.has(row.key)" class="max-w-full break-words rounded-md border border-surface-300 px-3 py-2 text-sm dark:border-surface-600">{{ row.option_values[options[1].name] }} — {{ state(row) }}</span>
              <button v-else type="button" class="min-h-11 w-full min-w-0 break-words rounded-md border px-3 py-2 text-sm focus-visible:outline focus-visible:outline-2 focus-visible:outline-primary-500" :class="marked.has(row.key) ? 'border-primary-500 bg-surface-100 font-semibold text-primary-700 dark:bg-surface-700 dark:text-primary-300' : 'border-surface-300 dark:border-surface-600'" :aria-pressed="marked.has(row.key)" :aria-label="`${label(row)} — ${state(row)}`" @click="toggle(row)">{{ row.option_values[options[1].name] }} <span v-if="!direct">—</span> <i :class="marked.has(row.key) ? 'fa fa-check' : 'fa fa-plus'" aria-hidden="true" /> <span v-if="!direct">{{ state(row) }}</span></button>
            </template>
          </div>
        </div>
      </div>
    </template>
    <details v-if="!direct" class="rounded-md border border-surface-300 p-3 text-sm dark:border-surface-600">
      <summary class="cursor-pointer rounded-sm py-3 font-medium focus-visible:outline focus-visible:outline-2 focus-visible:outline-primary-500">{{ t("Review variants") }} ({{ markedRows.length }})</summary>
      <ul v-if="markedRows.length" class="mb-0 mt-2 list-disc space-y-1 pl-5">
        <li v-for="row in markedRows" :key="row.key" class="break-words">{{ label(row) }}</li>
      </ul>
      <p v-else class="mb-0 mt-2 text-surface-600 dark:text-surface-300">{{ t("No combinations marked") }}</p>
    </details>
    <div v-if="!direct"><button type="button" class="rounded-md bg-primary-600 px-4 py-2 text-sm font-medium text-white disabled:opacity-50" :disabled="markedRows.length === 0" @click="addMarked">{{ t("Add marked variants") }} ({{ markedRows.length }})</button></div>
  </div>
</template>
