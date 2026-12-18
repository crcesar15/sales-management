<script setup lang="ts">
import { Button, Dialog, InputText, useToast } from "primevue";
import { useForm } from "vee-validate";
import { toTypedSchema } from "@vee-validate/yup";
import { object, string } from "yup";
import { router } from "@inertiajs/vue3";
import { route } from "ziggy-js";
import { nextTick, shallowRef, useTemplateRef, watch } from "vue";
import { useI18n } from "vue-i18n";
import type { MeasurementUnitResponse } from "@/Types/measurement-unit-types";

const props = defineProps<{ measurementUnit: MeasurementUnitResponse | null }>();
const emit = defineEmits<{ closed: [] }>();
const showModal = defineModel("show-modal", { type: Boolean, required: true });
const toast = useToast();
const { t } = useI18n();
const editorForm = useTemplateRef<HTMLFormElement>("editorForm");
const saveFailed = shallowRef(false);

const schema = toTypedSchema(object({
  name: string().required(t("Name is required")).max(100, t("Name must be at most 100 characters")),
  abbreviation: string().required(t("Abbreviation is required")).max(10, t("Abbreviation must be at most 10 characters")),
}));
const { handleSubmit, errors, defineField, isSubmitting, setErrors, resetForm } = useForm({
  validationSchema: schema,
  initialValues: { name: "", abbreviation: "" },
});
const [name, nameAttrs] = defineField("name");
const [abbreviation, abbreviationAttrs] = defineField("abbreviation");

watch(showModal, visible => {
  if (!visible) return;
  saveFailed.value = false;
  resetForm({ values: {
    name: props.measurementUnit?.name ?? "",
    abbreviation: props.measurementUnit?.abbreviation ?? "",
  } });
});

function focusError() {
  nextTick(() => editorForm.value?.querySelector<HTMLInputElement>("input[aria-invalid='true']")?.focus());
}

const save = handleSubmit(values => new Promise<void>(resolve => {
  saveFailed.value = false;
  const unit = props.measurementUnit;
  const fail = () => { saveFailed.value = true; return false; };
  router.visit(unit ? route("measurement-units.update", unit.id) : route("measurement-units.store"), {
    method: unit ? "put" : "post",
    data: values,
    preserveState: true,
    onSuccess: () => {
      showModal.value = false;
      toast.add({
        severity: "success",
        summary: t("Success"),
        detail: t(unit ? "Measurement Unit updated successfully" : "Measurement Unit created successfully"),
        life: 3000,
      });
    },
    onError: ({ name, abbreviation }) => {
      setErrors({ name, abbreviation });
      if (name || abbreviation) focusError();
      else fail();
    },
    onHttpException: fail,
    onNetworkError: fail,
    onFinish: () => resolve(),
  });
}), focusError);

function submit() {
  if (!isSubmitting.value) void save();
}
</script>

<template>
  <Dialog
    v-model:visible="showModal"
    :header="t('Measurement Unit')"
    :closable="false"
    :close-on-escape="!isSubmitting"
    :draggable="false"
    :style="{ width: 'min(28rem, calc(100% - 2rem))' }"
    modal
    @hide="resetForm()"
    @after-hide="emit('closed')"
  >
    <form ref="editorForm" class="flex flex-col gap-4" novalidate @submit.prevent="submit" @keydown.ctrl.enter.prevent="submit">
      <p class="text-sm text-surface-600 dark:text-surface-300">{{ t("* Required fields") }}</p>
      <div class="flex flex-col gap-1">
        <label for="measurement-unit-name" class="font-medium">{{ t("Name") }} <span aria-hidden="true">*</span></label>
        <InputText
          id="measurement-unit-name" v-model="name" v-bind="nameAttrs" autocomplete="off" autofocus required
          :readonly="isSubmitting"
          :invalid="!!errors.name" :aria-invalid="errors.name ? 'true' : undefined"
          :aria-describedby="errors.name ? 'measurement-unit-name-error' : undefined"
        />
        <p v-if="errors.name" id="measurement-unit-name-error" class="text-sm text-red-700 dark:text-red-300">
          <i class="fa fa-circle-exclamation" aria-hidden="true" /> {{ errors.name }}
        </p>
      </div>
      <div class="flex flex-col gap-1">
        <label for="measurement-unit-abbreviation" class="font-medium">{{ t("Abbreviation") }} <span aria-hidden="true">*</span></label>
        <InputText
          id="measurement-unit-abbreviation" v-model="abbreviation" v-bind="abbreviationAttrs" autocomplete="off" required
          :readonly="isSubmitting"
          :invalid="!!errors.abbreviation" :aria-invalid="errors.abbreviation ? 'true' : undefined"
          :aria-describedby="errors.abbreviation ? 'measurement-unit-abbreviation-help measurement-unit-abbreviation-error' : 'measurement-unit-abbreviation-help'"
        />
        <p id="measurement-unit-abbreviation-help" class="text-sm text-surface-600 dark:text-surface-300">{{ t("Short form (e.g., kg, ltr, pcs)") }}</p>
        <p v-if="errors.abbreviation" id="measurement-unit-abbreviation-error" class="text-sm text-red-700 dark:text-red-300">
          <i class="fa fa-circle-exclamation" aria-hidden="true" /> {{ errors.abbreviation }}
        </p>
      </div>
      <p v-if="saveFailed" role="alert" class="text-sm text-red-700 dark:text-red-300">{{ t("Could not confirm that the measurement unit was saved.") }}</p>
      <div class="flex flex-wrap items-center justify-end gap-2 pt-2">
        <span role="status" class="mr-auto text-sm text-surface-600 dark:text-surface-300">{{ isSubmitting ? t("Saving…") : "" }}</span>
        <Button type="button" severity="secondary" outlined :label="t('Cancel')" :disabled="isSubmitting" @click="showModal = false" />
        <Button type="submit" :label="t('Save')" :loading="isSubmitting" :disabled="isSubmitting" />
      </div>
    </form>
  </Dialog>
</template>
