<script setup lang="ts">
import { Badge, Button, Card, Chip, Column, ConfirmDialog, DataTable, Select, useConfirm, useToast } from "primevue";

import { useI18n } from "vue-i18n";
import { computed, nextTick, ref, watch } from "vue";
import type { CreateVariant } from "@app-types/product-types";
import ManualVariantDialog from "./ManualVariantDialog.vue";
import VariantImageDialog from "./VariantImageDialog.vue";
import VariantCombinationMap from "./VariantCombinationMap.vue";

const props = withDefaults(
  defineProps<{
    options: Array<{ name: string; values: string[] }>;
    variants: CreateVariant[];
    pendingMedia?: MediaItem[];
    rowErrors?: Record<string, Record<string, string>>;
    direct?: boolean;
  }>(),
  {
    pendingMedia: () => [],
    rowErrors: () => ({}),
    direct: false,
  },
);
const emit = defineEmits<{
  (e: "update:variants", value: CreateVariant[]): void;
}>();
const toast = useToast();
const confirm = useConfirm();
const { t } = useI18n();
const variantTarget = (key: string) => `variant-${Array.from({ length: key.length }, (_, index) => key.charCodeAt(index).toString(16).padStart(4, "0")).join("")}`;

interface MediaItem {
  id: number;
  thumb_url: string;
  full_url: string;
}

const showDialog = ref(false);
const editingVariant = ref<CreateVariant | null>(null);
const imageDialogVisible = ref(false);
const editingImageVariant = ref<CreateVariant | null>(null);
const selectedImageIds = ref<number[]>([]);
const showMap = ref(false);
const mapOpened = ref(false);
const mapHeading = ref<HTMLElement | null>(null);
const mapButton = ref<HTMLElement | null>(null);

const getMediaThumb = (mediaId: number) => {
  return props.pendingMedia.find((m) => m.id === mediaId)?.thumb_url ?? "";
};

const openCreateDialog = () => {
  editingVariant.value = null;
  showDialog.value = true;
};

const openEditDialog = (variant: CreateVariant) => {
  editingVariant.value = variant;
  showDialog.value = true;
};

const openImageDialog = (variant: CreateVariant) => {
  editingImageVariant.value = variant;
  selectedImageIds.value = [...(variant.pending_media_ids ?? [])];
  imageDialogVisible.value = true;
};

const onImageSave = (ids: number[]) => {
  if (!editingImageVariant.value) return;

  const updated = props.variants.map((v) => {
    if (v.key === editingImageVariant.value?.key) {
      return { ...v, pending_media_ids: ids };
    }
    return { ...v, pending_media_ids: v.pending_media_ids ?? [] };
  });
  emit("update:variants", updated);
  imageDialogVisible.value = false;
};

const onManualUpdate = (variant: CreateVariant) => {
  const updated = props.variants.map((v) => {
    if (v.key === editingVariant.value?.key) {
      return variant;
    }
    return { ...v, pending_media_ids: v.pending_media_ids ?? [] };
  });
  emit("update:variants", updated);
  showDialog.value = false;
};

const buildKey = (values: Record<string, string>): string => {
  return Object.entries(values)
    .sort(([a], [b]) => a.localeCompare(b))
    .map(([k, v]) => `${k}:${v}`)
    .join("/");
};

const cartesianProduct = (arrays: string[][]): string[][] => {
  let result: string[][] = [[]];

  for (const values of arrays) {
    const append: string[][] = [];
    for (const product of result) {
      for (const value of values) {
        append.push([...product, value]);
      }
    }
    result = append;
  }

  return result;
};

const optionsComplete = computed(() => props.options.length > 0 &&
  props.options.every((option) => !!option.name.trim() && option.values.length > 0 && option.values.every((value) => !!value.trim()) &&
    new Set(option.values).size === option.values.length) &&
  new Set(props.options.map((option) => option.name)).size === props.options.length);
const directCandidates = computed<CreateVariant[] | null>(() => {
  if (!optionsComplete.value || props.options.length > 3 ||
      props.options.reduce((total, option) => total * option.values.length, 1) > 100) return null;
  return cartesianProduct(props.options.map((option) => option.values)).map((combination) => {
    const option_values = Object.fromEntries(props.options.map((option, index) => [option.name, combination[index]]));
    return { key: JSON.stringify(Object.entries(option_values).sort(([a], [b]) => a.localeCompare(b))), option_values } as CreateVariant;
  });
});
const manualValues = ref<Array<string | null>>([]);
watch(() => props.options, (options) => {
  manualValues.value = options.map((option, index) => {
    const current = manualValues.value[index];
    return current != null && option.values.includes(current) ? current : null;
  });
}, { deep: true, immediate: true });
const manualOptionValues = computed<Record<string, string> | null>(() => {
  if (!optionsComplete.value || manualValues.value.length !== props.options.length) return null;
  const entries: Array<[string, string]> = [];
  for (const [index, option] of props.options.entries()) {
    const value = manualValues.value[index];
    if (value == null || !option.values.includes(value)) return null;
    entries.push([option.name, value]);
  }
  return Object.fromEntries(entries);
});
const manualComplete = computed(() => manualOptionValues.value !== null);
const manualKey = computed(() => {
  const values = manualOptionValues.value;
  if (values === null) return null;
  return JSON.stringify(Object.entries(values).sort(([a], [b]) => a.localeCompare(b)));
});
const manualAlreadySelected = computed(() => manualKey.value !== null && props.variants.some((variant) => variant.key === manualKey.value));
const selectManual = () => {
  const option_values = manualOptionValues.value;
  if (option_values === null || manualAlreadySelected.value) return;
  const key = JSON.stringify(Object.entries(option_values).sort(([a], [b]) => a.localeCompare(b)));
  if (!props.variants.some((variant) => variant.key === key)) {
    emit("update:variants", [...props.variants, { key, option_values } as CreateVariant]);
  }
};
const selectionLabel = (variant: CreateVariant) => Object.entries(variant.option_values).map(([name, value]) => `${name}: ${value}`).join(", ");
const removeSelection = (key: string) => emit("update:variants", props.variants.filter((variant) => variant.key !== key));

const mapCandidates = computed<CreateVariant[] | null>(() => {
  if (props.options.length < 1 || props.options.length > 3 ||
      props.options.some((option) => !option.name || option.name === "__proto__" || option.values.length === 0) ||
      new Set(props.options.map((option) => option.name)).size !== props.options.length ||
      props.options.reduce((total, option) => total * option.values.length, 1) > 100) return null;
  const rows = cartesianProduct(props.options.map((option) => option.values)).map((combination) => {
    const values: Record<string, string> = {};
    props.options.forEach((option, index) => { values[option.name] = combination[index]; });
    return { key: buildKey(values), option_values: values, identifier: null, barcode: null, pending_media_ids: [] };
  });
  if (new Set(rows.map((row) => row.key)).size !== rows.length) return null;
  const byKey = new Map(rows.map((row) => [row.key, row]));
  if (props.variants.some((row) => {
    const candidate = byKey.get(row.key);
    return candidate && (Object.keys(row.option_values).length !== props.options.length ||
      props.options.some((option) => row.option_values[option.name] !== candidate.option_values[option.name]));
  })) return null;
  return rows;
});

const toggleMap = () => {
  showMap.value = !showMap.value;
  if (showMap.value) mapOpened.value = true;
  nextTick(() => (showMap.value ? mapHeading.value : mapButton.value)?.focus());
};

const addMappedVariants = (selected: CreateVariant[]) => {
  const existing = new Set(props.variants.map((variant) => variant.key));
  emit("update:variants", [...props.variants, ...selected.filter((variant) => !existing.has(variant.key))]);
};

const onGenerateAll = () => {
  const totalCombinations = props.options.reduce((acc, o) => acc * o.values.length, 1);

  if (totalCombinations > 100) {
    toast.add({
      severity: "warn",
      summary: t("Warning"),
      detail: t("Too many combinations (:count). Add variants manually.", { count: totalCombinations }),
      life: 5000,
    });
    return;
  }

  const optionNames = props.options.map((o) => o.name);
  const valueArrays = props.options.map((o) => o.values);
  const combinations = cartesianProduct(valueArrays);

  const newVariants: CreateVariant[] = combinations.map((combo) => {
    const optionValues: Record<string, string> = {};
    optionNames.forEach((name, i) => {
      optionValues[name] = combo[i];
    });

    return {
      key: buildKey(optionValues),
      option_values: optionValues,
      barcode: null,
      pending_media_ids: [],
    };
  });

  emit("update:variants", newVariants);
};

const onManualCreate = (variant: CreateVariant) => {
  emit("update:variants", [...props.variants, { ...variant, pending_media_ids: variant.pending_media_ids ?? [] }]);
  showDialog.value = false;
};

const onDeleteVariant = (data: CreateVariant) => {
  confirm.require({
    group: "variantDelete",
    message: t("This variant will be permanently deleted."),
    header: t("Delete Variant"),
    icon: "fa fa-triangle-exclamation",
    rejectProps: { label: t("Cancel"), severity: "secondary" },
    acceptProps: { label: t("Delete"), severity: "primary" },
    accept: () => {
      emit(
        "update:variants",
        props.variants.filter((v) => v.key !== data.key).map((v) => ({ ...v, pending_media_ids: v.pending_media_ids ?? [] })),
      );
    },
  });
};
</script>

<template>
  <div v-if="direct" class="flex min-w-0 flex-col gap-4">
    <h2 class="m-0 text-lg font-semibold">{{ t("Select variants") }}</h2>
    <p v-if="!optionsComplete" class="m-0 text-sm text-surface-600 dark:text-surface-300">{{ t("Enter a distinct name and at least one value for each option to select variants.") }}</p>
    <VariantCombinationMap v-else-if="directCandidates" :options="props.options" :candidates="directCandidates" :variants="props.variants" direct @update:variants="emit('update:variants', $event)" />
    <div v-else class="flex flex-col gap-4">
      <p class="m-0 text-sm text-surface-600 dark:text-surface-300">{{ t("Select one value for each option, then add the combination.") }}</p>
      <div class="grid grid-cols-1 gap-4 md:grid-cols-2">
        <div v-for="(option, index) in props.options" :key="index" class="flex min-w-0 flex-col gap-2">
          <label :for="`manual-choice-${index}`">{{ option.name }}</label>
          <Select :input-id="`manual-choice-${index}`" v-model="manualValues[index]" :options="option.values" :placeholder="t('Select {name}', { name: option.name })" />
        </div>
      </div>
      <div class="flex flex-wrap items-center gap-2"><Button :label="t('Select combination')" :disabled="!manualComplete || manualAlreadySelected" outlined @click="selectManual" /><span v-if="manualAlreadySelected" class="text-sm text-surface-600 dark:text-surface-300">{{ t("Already added") }}</span></div>
    </div>
    <div v-if="!directCandidates && variants.length" class="flex flex-col gap-2">
      <p class="m-0 text-sm font-medium">{{ t("Marked combinations: {count}", { count: variants.length }) }}</p>
      <ul class="m-0 flex list-none flex-col gap-2 p-0">
        <li v-for="variant in variants" :id="variantTarget(variant.key)" :key="variant.key" tabindex="-1" class="flex flex-wrap items-center justify-between gap-2 border-b border-surface-200 py-2 dark:border-surface-700">
          <span class="min-w-0 break-words">{{ selectionLabel(variant) }}</span>
          <Button :label="t('Remove')" text severity="secondary" :aria-label="`${t('Remove')} ${selectionLabel(variant)}`" @click="removeSelection(variant.key)" />
          <small v-for="(error, field) in rowErrors[variant.key]" :key="field" class="basis-full text-red-500 dark:text-red-300">{{ error }}</small>
        </li>
      </ul>
    </div>
    <ul v-if="directCandidates && Object.keys(rowErrors).length" class="m-0 flex list-none flex-col gap-2 p-0">
      <li v-for="variant in variants.filter((row) => rowErrors[row.key])" :id="variantTarget(variant.key)" :key="variant.key" tabindex="-1" class="text-sm">
        <span>{{ selectionLabel(variant) }}</span>
        <small v-for="(error, field) in rowErrors[variant.key]" :key="field" class="block text-red-500 dark:text-red-300">{{ error }}</small>
      </li>
    </ul>
  </div>
  <Card v-else class="border border-surface-200 dark:border-surface-700">
    <template #title>
      <div class="flex flex-wrap items-center justify-between gap-2">
        <span>{{ t("Variants") }}</span>
        <div class="flex min-w-0 flex-wrap gap-2">
          <button ref="mapButton" type="button" class="rounded-md border border-surface-300 px-3 py-2 text-sm font-medium text-surface-700 disabled:opacity-50 dark:border-surface-600 dark:text-surface-200" :disabled="!mapCandidates" :aria-expanded="showMap && !!mapCandidates" aria-controls="variant-map" @click="toggleMap">{{ t("Variant map") }}</button>
          <Button :label="t('Generate All Variants')" outlined icon="fa fa-wand-magic-sparkles" size="small" @click="onGenerateAll" />
          <Button :label="t('Add Variant')" icon="fa fa-plus" size="small" @click="openCreateDialog" />
        </div>
      </div>
    </template>
    <template #content>
      <p v-if="!mapCandidates" class="text-sm text-surface-600 dark:text-surface-300">{{ t("The map supports up to three options and 100 distinct combinations. Add variants manually instead.") }}</p>
      <section v-if="mapOpened && mapCandidates" v-show="showMap" id="variant-map" class="mb-4 border-b border-surface-200 pb-4 dark:border-surface-700" aria-labelledby="variant-map-heading">
        <h2 id="variant-map-heading" ref="mapHeading" tabindex="-1" class="mb-3 text-lg font-semibold">{{ t("Variant map") }}</h2>
        <VariantCombinationMap :options="props.options" :candidates="mapCandidates" :variants="props.variants" @add="addMappedVariants" />
      </section>
      <DataTable :value="props.variants" data-key="key" class="border-t-2 border-surface-200 dark:border-surface-700">
        <!-- Options Column -->
        <Column :header="t('Options')">
          <template #body="{ data }">
            <div class="flex flex-wrap gap-1">
              <Chip v-for="(value, name) in data.option_values" :key="`${name}-${value}`" :label="`${name}: ${value}`" />
            </div>
            <small v-for="(error, field) in rowErrors[data.key]" :key="field" class="block text-red-500 dark:text-red-300">
              <template v-if="field !== 'identifier' && field !== 'barcode'">{{ error }}</template>
            </small>
          </template>
        </Column>

        <!-- Images Column -->
        <Column :header="t('Images')" class="w-32">
          <template #body="{ data }">
            <div class="flex items-center gap-1 cursor-pointer" @click="openImageDialog(data)">
              <img
                v-for="mediaId in (data.pending_media_ids ?? []).slice(0, 1)"
                :key="mediaId"
                :src="getMediaThumb(mediaId)"
                class="h-[75px] w-[75px] rounded-md border-2 border-surface-500 object-cover dark:border-surface-400"
              />
              <Badge v-if="(data.pending_media_ids ?? []).length > 1" class="text-xs text-surface-500 dark:text-surface-400">
                +{{ data.pending_media_ids.length - 1 }}
              </Badge>
              <div
                v-if="(data.pending_media_ids ?? []).length === 0"
                class="h-[75px] w-[75px] rounded-md border-dashed border-2 border-surface-400 dark:border-surface-500 flex items-center justify-center p-6"
              >
                <i class="fa fa-image text-surface-400 dark:text-surface-500" />
              </div>
            </div>
          </template>
        </Column>

        <!-- Identifier Column -->
        <Column field="identifier" :header="t('Identifier')">
          <template #body="{ data }">
            <span>{{ data.identifier ?? "—" }}</span>
            <small v-if="rowErrors[data.key]?.identifier" class="block text-red-500 dark:text-red-300">{{ rowErrors[data.key].identifier }}</small>
          </template>
        </Column>

        <!-- Barcode Column -->
        <Column field="barcode" :header="t('Barcode')">
          <template #body="{ data }">
            <span>{{ data.barcode ?? "—" }}</span>
            <small v-if="rowErrors[data.key]?.barcode" class="block text-red-500 dark:text-red-300">{{ rowErrors[data.key].barcode }}</small>
          </template>
        </Column>

        <!-- Actions Column -->
        <Column :header="t('Actions')" class="w-20">
          <template #body="{ data }">
            <div class="flex gap-1">
              <Button :id="variantTarget(data.key)" icon="fa fa-pen" rounded variant="text" :aria-label="`${t('Edit')} ${data.key}`" @click="openEditDialog(data)" v-tooltip.top="t('Edit')" />
              <Button icon="fa fa-trash" rounded variant="text" :aria-label="`${t('Delete')} ${data.key}`" @click="onDeleteVariant(data)" v-tooltip.top="t('Delete')" />
            </div>
          </template>
        </Column>

        <template #empty>
          <div class="text-center text-surface-500 dark:text-surface-400 py-4">
            {{ t("No variants yet. Generate all combinations or add them manually.") }}
          </div>
        </template>
      </DataTable>

      <!-- Manual Variant Dialog (create only) -->
      <ManualVariantDialog
        v-if="showDialog"
        :options="props.options"
        :existing-variants="props.variants"
        :visible="showDialog"
        :variant="editingVariant ?? undefined"
        :field-errors="editingVariant ? rowErrors[editingVariant.key] : undefined"
        @close="showDialog = false"
        @create="onManualCreate"
        @update="onManualUpdate"
      />

      <!-- Delete Confirmation -->
      <ConfirmDialog group="variantDelete" />

      <!-- Variant Image Dialog -->
      <VariantImageDialog
        :visible="imageDialogVisible"
        :pending-media="props.pendingMedia"
        :selected-ids="selectedImageIds"
        @close="imageDialogVisible = false"
        @save="onImageSave"
      />
    </template>
  </Card>
</template>
