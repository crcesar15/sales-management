<script setup lang="ts">
import { Button, Dialog, InputText, Select, useToast } from "primevue";

import { router } from "@inertiajs/vue3";
import { useI18n } from "vue-i18n";
import { nextTick, reactive, ref, watch } from "vue";
import { useForm } from "vee-validate";
import { toTypedSchema } from "@vee-validate/yup";
import { object, string } from "yup";
import { route } from "ziggy-js";
import type { ProductOption } from "@app-types/product-types";

const props = defineProps<{
  productId: number;
  options: ProductOption[];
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
  props.options.forEach((o) => {
    selectedValues[o.id] = null;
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
  const optionValueIds = Object.values(selectedValues).filter((v): v is number => v !== null);

  if (optionValueIds.length !== props.options.length) {
    const missing = props.options.filter((option) => selectedValues[option.id] == null);
    for (const option of missing) optionFieldErrors.value[option.id] = t("Select a value for each option");
    nextTick(() => document.getElementById(`manual-variant-option-${missing[0].id}`)?.focus());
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
          @update:model-value="delete optionFieldErrors[option.id]"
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
      <Button :label="submitting ? t('Saving…') : t('Add Variant')" :loading="submitting" :disabled="submitting" @click="onSubmit" />
    </template>
  </Dialog>
</template>
