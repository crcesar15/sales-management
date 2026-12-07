<script setup lang="ts">
import { Button, InputText } from "primevue";

import { useI18n } from "vue-i18n";
import { computed, nextTick, ref, watch } from "vue";

const props = withDefaults(
  defineProps<{
    modelValue?: LocalOption[];
    confirmed?: boolean;
    hideConfirmation?: boolean;
    delegateRemovals?: boolean;
    delegateAdd?: boolean;
  }>(),
  {
    modelValue: () => [],
    confirmed: false,
    hideConfirmation: false,
    delegateRemovals: false,
    delegateAdd: false,
  },
);

const emit = defineEmits<{
  (e: "update:modelValue", value: LocalOption[]): void;
  (e: "update:confirmed", value: boolean): void;
  (e: "options-unlocked"): void;
  (e: "remove-option-request", index: number): void;
  (e: "remove-value-request", index: number, value: string): void;
  (e: "add-option-request"): void;
}>();

const { t } = useI18n();

interface LocalOption {
  name: string;
  values: string[];
  saved: boolean;
}

const options = ref<LocalOption[]>([...props.modelValue]);
const valueDrafts = ref<string[]>(options.value.map(() => ""));
const valueErrors = ref<string[]>(options.value.map(() => ""));
const valueEditing = ref<boolean[]>(options.value.map(() => false));

watch(() => props.modelValue, (value) => {
  if (value === options.value) return;
  const previous = options.value;
  const drafts = valueDrafts.value;
  const errors = valueErrors.value;
  const editing = valueEditing.value;
  valueDrafts.value = value.map((option) => drafts[previous.indexOf(option)] ?? "");
  valueErrors.value = value.map((option) => errors[previous.indexOf(option)] ?? "");
  valueEditing.value = value.map((option) => editing[previous.indexOf(option)] ?? false);
  options.value = [...value];
});

watch(
  options,
  (val) => {
    emit("update:modelValue", val);
  },
  { deep: true },
);

const canConfirm = computed(() => {
  return (
    options.value.length > 0 &&
    options.value.every((o) => o.name.length > 0 && o.values.length > 0) &&
    !options.value.some((o, i) => hasDuplicateName(i))
  );
});

const addOption = () => {
  if (props.delegateAdd) {
    emit("add-option-request");
    return;
  }
  options.value.push({ name: "", values: [], saved: false });
  valueDrafts.value.push("");
  valueErrors.value.push("");
  valueEditing.value.push(false);
  nextTick(() => document.getElementById(`option-${options.value.length - 1}`)?.focus());
};

const deleteOption = (index: number) => {
  if (props.delegateRemovals) {
    emit("remove-option-request", index);
    return;
  }
  options.value.splice(index, 1);
  valueDrafts.value.splice(index, 1);
  valueErrors.value.splice(index, 1);
  valueEditing.value.splice(index, 1);
};

const openValueEditor = (index: number) => {
  valueEditing.value[index] = true;
  nextTick(() => document.getElementById(`values-${index}`)?.focus());
};
const closeValueEditor = (index: number) => {
  valueDrafts.value[index] = "";
  valueErrors.value[index] = "";
  valueEditing.value[index] = false;
  nextTick(() => document.getElementById(`add-value-${index}`)?.focus());
};
const addOptionValue = (index: number) => {
  const value = (valueDrafts.value[index] ?? "").trim();
  if (!value) return;
  if (options.value[index].values.includes(value)) {
    valueErrors.value[index] = t("This value is already in the option.");
  } else {
    options.value[index].values.push(value);
    valueDrafts.value[index] = "";
    valueErrors.value[index] = "";
    closeValueEditor(index);
    return;
  }
  nextTick(() => document.getElementById(`values-${index}`)?.focus());
};

const removeOptionValue = (index: number, value: string) => {
  if (props.delegateRemovals) {
    emit("remove-value-request", index, value);
    return;
  }
  options.value[index].values = options.value[index].values.filter((item) => item !== value);
  nextTick(() => document.getElementById(`values-${index}`)?.focus());
};

const hasDuplicateName = (index: number) => {
  const current = options.value[index]?.name;
  if (!current) return false;
  return options.value.some((o, i) => i !== index && o.name === current);
};

const confirmOptions = () => {
  if (canConfirm.value) {
    emit("update:confirmed", true);
  }
};

const unlockOptions = () => {
  emit("update:confirmed", false);
  emit("options-unlocked");
};
</script>

<template>
  <div>
    <!-- Empty state -->
    <div v-if="options.length === 0">
      <div class="flex">
        <Button icon="fa fa-plus" text :label="t('Add options like size or color')" @click="addOption" />
      </div>
    </div>

    <!-- Options list -->
    <div v-else>
      <div v-for="(option, index) in options" :key="`local-${index}`" class="grid min-w-0 grid-cols-[minmax(0,1fr)_auto] items-start gap-2 border-b border-surface-200 py-3 first:pt-0 dark:border-surface-700 md:grid-cols-[minmax(0,1fr)_minmax(0,2fr)_auto]">
        <div class="flex w-full max-w-full min-w-0 flex-col gap-1">
          <label :for="`option-${index}`" class="sr-only">{{ t("Option Name") }}</label>
          <InputText
            :id="`option-${index}`"
            v-model="option.name"
            class="w-full"
            :placeholder="t('Option Name')"
            :invalid="hasDuplicateName(index)"
            :aria-describedby="hasDuplicateName(index) ? `option-name-error-${index}` : undefined"
            autocomplete="off"
            :disabled="confirmed"
          />
          <small v-if="hasDuplicateName(index)" :id="`option-name-error-${index}`" class="text-red-500 dark:text-red-300">{{ t("This option name is already in use.") }}</small>
        </div>

        <Button v-if="!confirmed" v-tooltip.left="t('Delete')" :aria-label="t('Remove option {name}', { name: option.name || index + 1 })" icon="fa fa-trash" variant="text" rounded class="col-start-2 row-start-1 md:col-start-3" @click="deleteOption(index)" />
        <div class="col-span-2 row-start-2 flex min-w-0 flex-wrap items-start gap-2 md:col-span-1 md:col-start-2 md:row-start-1">
          <span v-for="value in option.values" :key="value" class="inline-flex max-w-full items-center gap-2 rounded-md border border-surface-300 px-2 py-1 text-sm dark:border-surface-600">
            <span class="break-words">{{ value }}</span>
            <Button v-if="!confirmed" icon="fa fa-xmark" text rounded size="small" :aria-label="t('Remove value {value}', { value })" @click="removeOptionValue(index, value)" />
          </span>
          <Button v-if="!valueEditing[index] && !confirmed" :id="`add-value-${index}`" :label="t('Value')" icon="fa fa-plus" outlined class="border-dashed" :disabled="!option.name.length" :aria-label="t('Add value to {name}', { name: option.name || index + 1 })" @click="openValueEditor(index)" />
          <div v-if="valueEditing[index] && !confirmed" class="flex max-w-full min-w-0 flex-wrap items-center gap-2">
            <label :for="`values-${index}`" class="sr-only">{{ t("Option Values") }}</label>
            <InputText
              :id="`values-${index}`"
              v-model="valueDrafts[index]"
              :disabled="option.name.length === 0 || confirmed"
              :invalid="!!valueErrors[index]"
              :aria-describedby="valueErrors[index] ? `option-value-error-${index}` : undefined"
              class="w-32 max-w-full min-w-0"
              @input="valueErrors[index] = ''"
              @keydown.enter.prevent="addOptionValue(index)"
              @keydown.esc.stop.prevent="closeValueEditor(index)"
            />
            <Button icon="fa fa-check" outlined :aria-label="t('Add value')" :disabled="option.name.length === 0" @click="addOptionValue(index)" />
            <Button icon="fa fa-xmark" outlined severity="secondary" :aria-label="t('Cancel')" @click="closeValueEditor(index)" />
            <small v-if="valueErrors[index]" :id="`option-value-error-${index}`" class="basis-full text-red-500 dark:text-red-300" role="alert">{{ valueErrors[index] }}</small>
          </div>
        </div>
      </div>

      <div v-if="!confirmed" class="flex">
        <Button icon="fa fa-plus" text :label="t('Add another option')" @click="addOption" />
      </div>
    </div>

    <!-- Confirm / Edit buttons -->
    <div v-if="options.length > 0 && !hideConfirmation" class="flex justify-end mt-3">
      <Button v-if="!confirmed" :label="t('Confirm Options')" icon="fa fa-lock" :disabled="!canConfirm" @click="confirmOptions" />
      <Button v-if="confirmed" :label="t('Edit Options')" icon="fa fa-pen" severity="secondary" outlined @click="unlockOptions" />
    </div>
  </div>
</template>
