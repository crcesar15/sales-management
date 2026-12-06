<script setup lang="ts">
import { Button, Dialog, InputText, Select, useToast } from "primevue";

import { useI18n } from "vue-i18n";
import { reactive, watch, computed, nextTick } from "vue";
import { useForm } from "vee-validate";
import { toTypedSchema } from "@vee-validate/yup";
import { object, string } from "yup";
import type { CreateVariant } from "@app-types/product-types";

const props = defineProps<{
  options: Array<{ name: string; values: string[] }>;
  existingVariants: CreateVariant[];
  visible: boolean;
  variant?: CreateVariant;
  fieldErrors?: Record<string, string>;
}>();
const emit = defineEmits<{
  (e: "close"): void;
  (e: "create", variant: CreateVariant): void;
  (e: "update", variant: CreateVariant): void;
}>();
const toast = useToast();
const { t } = useI18n();

const isEditing = computed(() => !!props.variant);

const { defineField, errors, handleSubmit, resetForm } = useForm({
  validationSchema: toTypedSchema(object({
    identifier: string().nullable().max(50),
    barcode: string().nullable().max(100),
  })),
  initialValues: { identifier: "" as string | null, barcode: "" as string | null },
});
const [identifier, identifierAttrs] = defineField("identifier");
const [barcode, barcodeAttrs] = defineField("barcode");
const focusInvalidCode = () => {
  nextTick(() => document.querySelector<HTMLElement>("#variant-identifier.p-invalid, #variant-barcode.p-invalid")?.focus());
};

const selectedValues = reactive<Record<string, string | null>>({});

const initForm = () => {
  props.options.forEach((o) => {
    selectedValues[o.name] = props.variant?.option_values[o.name] ?? null;
  });
  resetForm({ values: { identifier: props.variant?.identifier ?? "", barcode: props.variant?.barcode ?? "" } });
};

watch(
  () => props.visible,
  (val) => {
    if (val) initForm();
  },
  { immediate: true },
);

const buildKey = (values: Record<string, string>): string => {
  return Object.entries(values)
    .sort(([a], [b]) => a.localeCompare(b))
    .map(([k, v]) => `${k}:${v}`)
    .join("/");
};

const onSubmit = handleSubmit((values) => {
  const optionValues: Record<string, string> = {};
  for (const option of props.options) {
    const val = selectedValues[option.name];
    if (!val) {
      toast.add({ severity: "warn", summary: t("Warning"), detail: t("Select a value for :name", { name: option.name }), life: 3000 });
      document.getElementById(`option-${option.name}`)?.focus();
      return;
    }
    optionValues[option.name] = val;
  }

  const key = buildKey(optionValues);

  if (isEditing.value) {
    emit("update", {
      key,
      option_values: optionValues,
      identifier: values.identifier || null,
      barcode: values.barcode || null,
      pending_media_ids: props.variant?.pending_media_ids ?? [],
    });
    return;
  }

  if (props.existingVariants.some((v) => v.key === key)) {
    toast.add({ severity: "warn", summary: t("Warning"), detail: t("This variant combination already exists"), life: 3000 });
    return;
  }

  emit("create", {
    key,
    option_values: optionValues,
    identifier: values.identifier || null,
    barcode: values.barcode || null,
    pending_media_ids: [],
  });
}, () => {
  focusInvalidCode();
});
</script>

<template>
  <Dialog
    :visible="visible"
    :header="isEditing ? t('Edit Variant') : t('Add Variant')"
    modal
    :style="{ width: '450px' }"
    @update:visible="$emit('close')"
    @show="focusInvalidCode"
  >
    <div class="flex flex-col gap-4">
      <!-- One dropdown per option -->
      <div v-for="option in options" :key="option.name" class="flex flex-col gap-2">
        <label :for="`option-${option.name}`">
          {{ option.name }}
          <span class="text-red-400">*</span>
        </label>
        <Select
          :input-id="`option-${option.name}`"
          v-model="selectedValues[option.name]"
          :options="option.values"
          :placeholder="t('Select {name}', { name: option.name })"
          :disabled="isEditing"
          fluid
        />
      </div>

      <!-- Identifier -->
      <div class="flex flex-col gap-2">
        <label for="variant-identifier">{{ t("Identifier") }}</label>
        <InputText id="variant-identifier" v-model="identifier" v-bind="identifierAttrs" autocomplete="off" fluid :invalid="!!(errors.identifier || fieldErrors?.identifier)" :aria-describedby="errors.identifier || fieldErrors?.identifier ? 'variant-identifier-error' : undefined" />
        <small id="variant-identifier-error" v-if="errors.identifier || fieldErrors?.identifier" class="text-red-500 dark:text-red-300">{{ errors.identifier || fieldErrors?.identifier }}</small>
      </div>

      <!-- Barcode -->
      <div class="flex flex-col gap-2">
        <label for="variant-barcode">{{ t("Barcode") }}</label>
        <InputText id="variant-barcode" v-model="barcode" v-bind="barcodeAttrs" autocomplete="off" fluid :invalid="!!(errors.barcode || fieldErrors?.barcode)" :aria-describedby="errors.barcode || fieldErrors?.barcode ? 'variant-barcode-error' : undefined" />
        <small id="variant-barcode-error" v-if="errors.barcode || fieldErrors?.barcode" class="text-red-500 dark:text-red-300">{{ errors.barcode || fieldErrors?.barcode }}</small>
      </div>
    </div>

    <template #footer>
      <Button :label="t('Cancel')" severity="secondary" outlined @click="$emit('close')" />
      <Button :label="isEditing ? t('Save') : t('Add Variant')" @click="onSubmit" />
    </template>
  </Dialog>
</template>
