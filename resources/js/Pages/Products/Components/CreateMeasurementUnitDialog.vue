<script setup lang="ts">
import { Button, Dialog, InputText, useToast } from "primevue";
import { useForm } from "vee-validate";
import { toTypedSchema } from "@vee-validate/yup";
import { object, string } from "yup";
import { computed, nextTick, ref, watch } from "vue";
import { useI18n } from "vue-i18n";
import { useMeasurementUnitClient } from "@composables/useMeasurementUnitClient";
import type { MeasurementUnitResponse } from "@app-types/measurement-unit-types";
import ProductFieldError from "@pages/Products/Components/ProductFieldError.vue";
import { useProductFormFeedback } from "@pages/Products/useProductFormFeedback";

const emit = defineEmits<{
  created: [measurementUnit: MeasurementUnitResponse];
}>();
const showModal = defineModel("show-modal", { type: Boolean, required: true });
const toast = useToast();
const { t } = useI18n();
const { clearServerErrors, trackFieldChanges, visibleErrors, clearValidationToast, reportInvalidFields, reportDialogRejection } = useProductFormFeedback({
  name: "product-measurement-unit-name",
  abbreviation: "product-measurement-unit-abbreviation",
});
const formErrors = ref<string[]>([]);
const { storeMeasurementUnitApi } = useMeasurementUnitClient();

const schema = toTypedSchema(
  object({
    name: string().required(t("Name is required")).max(100, t("Name must be at most 100 characters")),
    abbreviation: string().required(t("Abbreviation is required")).max(10, t("Abbreviation must be at most 10 characters")),
  }),
);

const { handleSubmit, errors: clientErrors, defineField, isSubmitting, values, setErrors, resetForm, submitCount } = useForm({
  validationSchema: schema,
  validateOnMount: false,
  initialValues: { name: "", abbreviation: "" },
});

const [name, nameAttrs] = defineField("name");
const [abbreviation, abbreviationAttrs] = defineField("abbreviation");
trackFieldChanges(values, clientErrors, setErrors);
const errors = computed(() => visibleErrors(clientErrors.value));

watch(showModal, async (visible) => {
  if (visible) {
    resetForm();
    await nextTick();
    document.getElementById("product-measurement-unit-name")?.focus();
  }
});

const onHide = () => {
  resetForm();
  clearServerErrors();
  formErrors.value = [];
  clearValidationToast();
};

const submitValidated = handleSubmit(async (values) => {
  formErrors.value = [];
  clearValidationToast();
  try {
    const { data: measurementUnit } = await storeMeasurementUnitApi(values);
    clearServerErrors();
    emit("created", measurementUnit);
    showModal.value = false;
    toast.add({ severity: "success", summary: t("Success"), detail: t("Measurement Unit created successfully"), life: 3000 });
  } catch (error) {
    formErrors.value = reportDialogRejection(error);
  }
}, ({ errors: invalidErrors }) => {
  formErrors.value = [];
  reportInvalidFields(visibleErrors(invalidErrors));
});

function submit() {
  if (!isSubmitting.value) void submitValidated();
}
</script>

<template>
  <Dialog
    v-model:visible="showModal"
    :header="t('Add Measurement Unit')"
    :closable="false"
    :breakpoints="{ '1100px': '60vw', '750px': '75vw', '500px': '90vw' }"
    :style="{ width: '30vw' }"
    modal
    @hide="onHide"
    @keydown.ctrl.enter="submit"
  >
    <p class="mb-3 mt-0 text-sm text-surface-600 dark:text-surface-300">{{ t("Fields marked * are required.") }}</p>
    <div class="flex flex-col gap-2 mb-3">
      <label for="product-measurement-unit-name">
        {{ t("Name") }}
        <span aria-hidden="true" class="text-red-700 dark:text-red-300">*</span>
      </label>
      <InputText
        id="product-measurement-unit-name"
        v-model="name"
        v-bind="nameAttrs"
        autocomplete="off"
        required
        :invalid="submitCount > 0 && !!errors.name"
        :aria-invalid="submitCount > 0 && errors.name ? 'true' : undefined"
        :aria-describedby="submitCount > 0 && errors.name ? 'product-measurement-unit-name-error' : undefined"
      />
      <ProductFieldError v-if="submitCount > 0 && errors.name" id="product-measurement-unit-name-error" :message="errors.name" />
    </div>
    <div class="flex flex-col gap-2 mb-3">
      <label for="product-measurement-unit-abbreviation">
        {{ t("Abbreviation") }}
        <span aria-hidden="true" class="text-red-700 dark:text-red-300">*</span>
      </label>
      <InputText
        id="product-measurement-unit-abbreviation"
        v-model="abbreviation"
        v-bind="abbreviationAttrs"
        autocomplete="off"
        required
        :invalid="submitCount > 0 && !!errors.abbreviation"
        :aria-invalid="submitCount > 0 && errors.abbreviation ? 'true' : undefined"
        :aria-describedby="submitCount > 0 && errors.abbreviation ? 'product-measurement-unit-abbreviation-help product-measurement-unit-abbreviation-error' : 'product-measurement-unit-abbreviation-help'"
      />
      <small id="product-measurement-unit-abbreviation-help" class="text-surface-600 dark:text-surface-300">{{ t("Short form (e.g., kg, ltr, pcs)") }}</small>
      <ProductFieldError v-if="submitCount > 0 && errors.abbreviation" id="product-measurement-unit-abbreviation-error" :message="errors.abbreviation" />
    </div>
    <div v-if="formErrors.length" role="alert" class="text-sm text-red-700 dark:text-red-300">
      <p v-for="(error, index) in formErrors" :key="index">{{ error }}</p>
    </div>
    <template #footer>
      <Button severity="secondary" :label="t('Cancel')" :disabled="isSubmitting" @click="showModal = false" />
      <Button severity="primary" :label="t('Save')" :loading="isSubmitting" :disabled="isSubmitting" @click="submit" />
    </template>
  </Dialog>
</template>
