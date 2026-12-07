<script setup lang="ts">
import { Button, Dialog, InputText, Select, useToast } from "primevue";

import { router } from "@inertiajs/vue3";
import { useI18n } from "vue-i18n";
import { computed, nextTick, reactive, ref, watch } from "vue";
import { useForm } from "vee-validate";
import { toTypedSchema } from "@vee-validate/yup";
import { object, string } from "yup";
import { route } from "ziggy-js";
import type { ProductOption, ProductVariantInline } from "@app-types/product-types";

const props = defineProps<{
  productId: number;
  options: ProductOption[];
  variants: ProductVariantInline[];
  initialSelection: Record<number, number>;
  visible: boolean;
}>();
const emit = defineEmits<{
  (e: "close"): void;
  (e: "hide"): void;
}>();
const toast = useToast();
const { t } = useI18n();
const { te } = useI18n();
const message = (value: string) => te(value) ? t(value) : value;

const selectedValues = reactive<Record<number, number | null>>({});
const attempted = ref<Array<{ optionId: number; valueId: number; optionLabel: string; valueLabel: string }>>([]);
const selectionKey = (ids: number[]) => [...ids].sort((a, b) => a - b).join(",");
const selectedIds = computed(() => props.options.map((option) => selectedValues[option.id]));
const staleAttempt = computed(() => attempted.value.some((item) => {
  const option = props.options.find((entry) => entry.id === item.optionId);
  return !option || !option.values.some((value) => value.id === item.valueId);
}));
const selectionValid = computed(() => !staleAttempt.value && props.options.length > 0 && selectedIds.value.every((id, index) =>
  id != null && props.options[index].values.some((value) => value.id === id)));
const selectionExists = computed(() => selectionValid.value && props.variants.some((variant) =>
  (variant.values?.length ?? 0) > 0 && selectionKey((variant.values ?? []).map((value) => value.id)) === selectionKey(selectedIds.value as number[])));
const submitting = ref(false);
const optionError = ref("");
const optionFieldErrors = ref<Record<number, string>>({});
const summary = ref<HTMLElement | null>(null);
const { defineField, errors, handleSubmit, resetForm, setErrors } = useForm({
  validationSchema: toTypedSchema(object({
    identifier: string().nullable().max(50),
    barcode: string().nullable().max(100),
  })),
  initialValues: { identifier: "" as string | null, barcode: "" as string | null },
});
const [identifier, identifierAttrs] = defineField("identifier");
const [barcode, barcodeAttrs] = defineField("barcode");
const focusInvalid = () => nextTick(() => {
  const target = document.querySelector<HTMLElement>("#manual-identifier.p-invalid, #manual-barcode.p-invalid");
  (target ?? summary.value)?.focus();
});
const clearOptionError = (id: number) => {
  delete optionFieldErrors.value[id];
  optionError.value = "";
  const option = props.options.find((item) => item.id === id);
  const value = option?.values.find((item) => item.id === selectedValues[id]);
  attempted.value = attempted.value.filter((item) => item.optionId !== id);
  if (option && value) attempted.value.push({ optionId: id, valueId: value.id, optionLabel: option.name, valueLabel: value.value });
};
const resetSelection = () => {
  attempted.value = [];
  Object.keys(selectedValues).forEach((key) => delete selectedValues[Number(key)]);
  props.options.forEach((option) => { selectedValues[option.id] = null; });
  optionFieldErrors.value = {};
  optionError.value = "";
  nextTick(() => props.options[0] && document.getElementById(`manual-variant-option-${props.options[0].id}`)?.focus());
};
const onDialogKeydown = (event: KeyboardEvent) => {
  const target = event.target;
  if (event.key !== "Escape" || !(target instanceof HTMLElement) || !target.id.startsWith("manual-variant-option-") ||
      target.getAttribute("role") !== "combobox" || target.getAttribute("aria-expanded") !== "false") return;
  event.preventDefault();
  event.stopPropagation();
  emit("close");
};

const initForm = () => {
  resetForm({ values: { identifier: "", barcode: "" } });
  optionError.value = "";
  optionFieldErrors.value = {};
  Object.keys(selectedValues).forEach((key) => delete selectedValues[Number(key)]);
  attempted.value = Object.entries(props.initialSelection).map(([optionId, valueId]) => {
    const option = props.options.find((item) => item.id === Number(optionId));
    const value = option?.values.find((item) => item.id === valueId);
    return { optionId: Number(optionId), valueId, optionLabel: option?.name ?? String(optionId), valueLabel: value?.value ?? String(valueId) };
  });
  props.options.forEach((o) => {
    selectedValues[o.id] = props.initialSelection[o.id] ?? null;
  });
};

watch(
  () => props.visible,
  (val) => {
    if (val) initForm();
  },
  { immediate: true },
);

const onSubmit = handleSubmit((values) => {
  if (submitting.value) return;
  const optionValueIds = selectedIds.value.filter((v): v is number => v != null);

  if (!selectionValid.value) {
    const missing = props.options.filter((option) => !option.values.some((item) => item.id === selectedValues[option.id]));
    for (const option of missing) optionFieldErrors.value[option.id] = t("Select a value for each option");
    if (missing.length) nextTick(() => document.getElementById(`manual-variant-option-${missing[0].id}`)?.focus());
    else optionError.value = t("Selection is no longer available. Choose again.");
    return;
  }
  if (selectionExists.value) {
    optionError.value = t("Already exists");
    nextTick(() => summary.value?.focus());
    return;
  }

  optionError.value = "";
  optionFieldErrors.value = {};
  submitting.value = true;

  router.post(
    route("variant.store", props.productId),
    {
      option_value_ids: optionValueIds,
      identifier: values.identifier || null,
      barcode: values.barcode || null,
    },
    {
      onSuccess: () => {
        toast.add({ severity: "success", summary: t("Success"), detail: t("Variant created successfully"), life: 3000 });
        emit("close");
      },
      onError: (errs) => {
        setErrors(errs);
        optionError.value = errs.option_value_ids ? message(errs.option_value_ids) : "";
        const fieldErrors: Record<number, string> = {};
        for (const [field, error] of Object.entries(errs)) {
          const match = /^option_value_ids\.(\d+)$/.exec(field);
          const id = match ? optionValueIds[Number(match[1])] : undefined;
          const option = props.options.find((item) => selectedValues[item.id] === id);
          if (option) fieldErrors[option.id] = message(error);
        }
        optionFieldErrors.value = fieldErrors;
        if (!errs.identifier && !errs.barcode && !optionError.value && Object.keys(fieldErrors).length === 0) {
          optionError.value = message(Object.values(errs)[0] ?? "An error occurred");
        }
        focusInvalid();
        toast.add({
          severity: "error",
          summary: t("Error"),
          detail: message(Object.values(errs)[0] ?? "An error occurred"),
          life: 3000,
        });
      },
      onFinish: () => {
        submitting.value = false;
      },
    },
  );
}, focusInvalid);
</script>

<template>
  <Dialog
    :visible="visible"
    :header="t('Add Variant')"
    modal
    :style="{ width: '450px' }"
    @update:visible="$emit('close')"
    @hide="$emit('hide')"
  >
    <div class="flex flex-col gap-4" @keydown.capture="onDialogKeydown">
      <div v-if="staleAttempt" role="status" class="text-sm text-surface-700 dark:text-surface-200">
        <p class="m-0">{{ t("Selection is no longer available. Choose again.") }}</p>
        <ul class="mb-2 mt-1 pl-5">
          <li v-for="item in attempted" :key="item.optionId">{{ item.optionLabel }}: {{ item.valueLabel }}</li>
        </ul>
        <Button :label="t('Clear selection')" severity="secondary" outlined :disabled="submitting" @click="resetSelection" />
      </div>
      <p v-else-if="selectionExists" role="status" class="m-0 text-sm text-surface-700 dark:text-surface-200">{{ t("Already exists") }}</p>
      <div v-if="optionError || Object.keys(optionFieldErrors).length" ref="summary" tabindex="-1" role="alert" class="text-red-500 dark:text-red-300">
        <strong>{{ t("Options") }}:</strong> {{ optionError || t("Please review the errors in the form") }}
      </div>
      <!-- One dropdown per option -->
      <div v-for="option in options" :key="option.id" class="flex flex-col gap-2">
        <label :for="`manual-variant-option-${option.id}`">
          {{ option.name }}
          <span class="text-red-400">*</span>
        </label>
        <Select
          :input-id="`manual-variant-option-${option.id}`"
          v-model="selectedValues[option.id]"
          :options="option.values"
          option-label="value"
          option-value="id"
          :placeholder="t('Select {name}', { name: option.name })"
          :invalid="!!optionFieldErrors[option.id]"
          :pt="{ label: { 'aria-required': 'true', 'aria-describedby': optionFieldErrors[option.id] ? `option-error-${option.id}` : undefined } }"
          @update:model-value="clearOptionError(option.id)"
          fluid
        />
        <small v-if="optionFieldErrors[option.id]" :id="`option-error-${option.id}`" class="text-red-500 dark:text-red-300">{{ optionFieldErrors[option.id] }}</small>
      </div>
      <div class="flex flex-col gap-2">
        <label for="manual-identifier">{{ t("Identifier") }}</label>
        <InputText id="manual-identifier" v-model="identifier" v-bind="identifierAttrs" :invalid="!!errors.identifier" :aria-describedby="errors.identifier ? 'manual-identifier-error' : undefined" autocomplete="off" />
        <small v-if="errors.identifier" id="manual-identifier-error" class="text-red-500 dark:text-red-300">{{ message(errors.identifier) }}</small>
      </div>
      <div class="flex flex-col gap-2">
        <label for="manual-barcode">{{ t("Barcode") }}</label>
        <InputText id="manual-barcode" v-model="barcode" v-bind="barcodeAttrs" :invalid="!!errors.barcode" :aria-describedby="errors.barcode ? 'manual-barcode-error' : undefined" autocomplete="off" />
        <small v-if="errors.barcode" id="manual-barcode-error" class="text-red-500 dark:text-red-300">{{ message(errors.barcode) }}</small>
      </div>
    </div>

    <template #footer>
      <Button :label="t('Cancel')" severity="secondary" outlined @click="$emit('close')" />
      <Button :label="submitting ? t('Saving…') : t('Add Variant')" :loading="submitting" :disabled="submitting || !selectionValid || selectionExists" @click="onSubmit" />
    </template>
  </Dialog>
</template>
