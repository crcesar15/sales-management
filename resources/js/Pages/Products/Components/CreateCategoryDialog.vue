<script setup lang="ts">
import { Button, Dialog, InputText, useToast } from "primevue";
import { useForm } from "vee-validate";
import { toTypedSchema } from "@vee-validate/yup";
import { object, string } from "yup";
import { computed, nextTick, ref, watch } from "vue";
import { useI18n } from "vue-i18n";
import { useCategoryClient } from "@composables/useCategoryClient";
import type { CategoryResponse } from "@app-types/category-types";
import ProductFieldError from "@pages/Products/Components/ProductFieldError.vue";
import { useProductFormFeedback } from "@pages/Products/useProductFormFeedback";

const emit = defineEmits<{
  created: [category: CategoryResponse];
}>();
const showModal = defineModel("show-modal", { type: Boolean, required: true });
const toast = useToast();
const { t } = useI18n();
const { clearServerErrors, trackFieldChanges, visibleErrors, clearValidationToast, reportInvalidFields, reportDialogRejection } = useProductFormFeedback({
  name: "product-category-name",
});
const formErrors = ref<string[]>([]);
const { storeCategoryApi } = useCategoryClient();

const schema = toTypedSchema(
  object({
    name: string().required(t("Name is required")).max(50, t("Name must be at most 50 characters")),
  }),
);

const { handleSubmit, errors: clientErrors, defineField, isSubmitting, values, setErrors, resetForm, submitCount } = useForm({
  validationSchema: schema,
  validateOnMount: false,
  initialValues: { name: "" },
});

const [name, nameAttrs] = defineField("name");
trackFieldChanges(values, clientErrors, setErrors);
const errors = computed(() => visibleErrors(clientErrors.value));

watch(showModal, async (visible) => {
  if (visible) {
    resetForm();
    await nextTick();
    document.getElementById("product-category-name")?.focus();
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
    const { data: category } = await storeCategoryApi(values);
    clearServerErrors();
    emit("created", category);
    showModal.value = false;
    toast.add({ severity: "success", summary: t("Success"), detail: t("Category created successfully"), life: 3000 });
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
    :header="t('Add Category')"
    :closable="false"
    :breakpoints="{ '1100px': '60vw', '750px': '75vw', '500px': '90vw' }"
    :style="{ width: '30vw' }"
    modal
    @hide="onHide"
    @keydown.ctrl.enter="submit"
  >
    <p class="mb-3 mt-0 text-sm text-surface-600 dark:text-surface-300">{{ t("Fields marked * are required.") }}</p>
    <div class="flex flex-col gap-2 mb-3">
      <label for="product-category-name">
        {{ t("Name") }}
        <span aria-hidden="true" class="text-red-700 dark:text-red-300">*</span>
      </label>
      <InputText
        id="product-category-name"
        v-model="name"
        v-bind="nameAttrs"
        autocomplete="off"
        required
        :invalid="submitCount > 0 && !!errors.name"
        :aria-invalid="submitCount > 0 && errors.name ? 'true' : undefined"
        :aria-describedby="submitCount > 0 && errors.name ? 'product-category-name-error' : undefined"
      />
      <ProductFieldError v-if="submitCount > 0 && errors.name" id="product-category-name-error" :message="errors.name" />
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
