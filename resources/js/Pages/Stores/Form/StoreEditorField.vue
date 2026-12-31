<script setup lang="ts">
import { computed } from "vue";
import { InputText, Select } from "primevue";
import { useField } from "vee-validate";
import { useI18n } from "vue-i18n";
import { storeFieldIds, type StoreFieldName } from "./storeEditorFields";

const props = defineProps<{
  name: StoreFieldName;
  label: string;
  hint?: string;
  required?: boolean;
  type?: "email" | "tel";
  disabled: boolean;
  showErrors: boolean;
}>();
const { t, te } = useI18n();
const { value, errorMessage, handleBlur } = useField<string | null | undefined>(() => props.name);
const id = computed(() => storeFieldIds[props.name]);
const error = computed(() => props.showErrors ? errorMessage.value : undefined);
const describedBy = computed(() => [props.hint ? `${id.value}-hint` : "", error.value ? `${id.value}-error` : ""].filter(Boolean).join(" ") || undefined);
const statuses = computed(() => [{ value: "active", label: t("Active") }, { value: "inactive", label: t("Inactive") }]);
</script>

<template>
  <div class="grid min-w-0 gap-1.5">
    <label :id="`${id}-label`" :for="id" class="font-medium">
      {{ t(label) }}<span v-if="required" aria-hidden="true" class="text-red-700 dark:text-red-300"> *</span>
    </label>
    <Select
      v-if="name === 'status'" v-model="value" :input-id="id" :aria-labelledby="`${id}-label`"
      :pt="{ label: { 'aria-required': required ? 'true' : undefined, 'aria-describedby': describedBy } }"
      :options="statuses" option-label="label" option-value="value" :invalid="!!error" :disabled="disabled" fluid @blur="handleBlur"
    />
    <InputText
      v-else :id="id" v-model="value" :type="type ?? 'text'" :required="required" :disabled="disabled" :invalid="!!error"
      :aria-invalid="error ? 'true' : undefined" :aria-describedby="describedBy" class="w-full min-w-0" autocomplete="off" @blur="handleBlur"
    />
    <small v-if="hint" :id="`${id}-hint`" class="text-surface-600 dark:text-surface-300">{{ t(hint) }}</small>
    <small v-if="error" :id="`${id}-error`" class="flex items-baseline gap-2 text-red-700 dark:text-red-300">
      <i class="fa fa-circle-exclamation" aria-hidden="true" />{{ te(error) ? t(error) : error }}
    </small>
  </div>
</template>
