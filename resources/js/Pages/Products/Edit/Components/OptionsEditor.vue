<script setup lang="ts">
import { Button, ConfirmDialog, InputText, useConfirm, useToast } from "primevue";
import { router } from "@inertiajs/vue3";
import { useI18n } from "vue-i18n";
import { computed, nextTick, ref, watch } from "vue";
import { useForm } from "vee-validate";
import { toTypedSchema } from "@vee-validate/yup";
import { object, string } from "yup";
import { route } from "ziggy-js";
import { useProductFormFeedback } from "@pages/Products/useProductFormFeedback";
import type { ProductOption, ProductVariantInline } from "@app-types/product-types";

interface LocalOption {
  name: string;
  values: string[];
  saved: boolean;
  id?: number;
}

const props = withDefaults(defineProps<{
  productId: number;
  modelValue?: LocalOption[];
  serverOptions?: ProductOption[];
  variants: ProductVariantInline[];
  locked?: boolean;
  canAddOption?: boolean;
}>(), {
  modelValue: () => [],
  serverOptions: () => [],
  locked: true,
  canAddOption: true,
});
const emit = defineEmits<{
  (e: "update:modelValue", value: LocalOption[]): void;
  (e: "option-deleted", option: LocalOption): void;
  (e: "update:locked", value: boolean): void;
  (e: "options-unlocked"): void;
  (e: "update:removing-value", value: boolean): void;
  (e: "value-uncertain", optionId: number, entered: string, resolve: (found: boolean) => void): void;
  (e: "authority-lost"): void;
  (e: "value-saving"): void;
}>();
const { t, te } = useI18n();
const message = (value: string) => te(value) ? t(value) : value;
const toast = useToast();
const confirm = useConfirm();
const options = ref<LocalOption[]>([...props.modelValue]);
const keys = new WeakMap<LocalOption, number>();
let nextKey = 0;
const draftKey = (option: LocalOption) => {
  if (!keys.has(option)) keys.set(option, ++nextKey);
  return `draft-${keys.get(option)}`;
};
type DisplayValue = { saved: true; id: number; value: string } | { saved: false; value: string };
const displayOptions = computed(() => [
  ...props.serverOptions.map((option) => ({
    key: `saved-${option.id}`, id: option.id, name: option.name,
    values: option.values.map((value): DisplayValue => ({ ...value, saved: true })), saved: true, local: undefined as LocalOption | undefined,
  })),
  ...options.value.filter((option) => !option.saved).map((option) => ({
    key: draftKey(option), id: undefined, name: option.name, values: option.values.map((value): DisplayValue => ({ saved: false, value })), saved: false, local: option,
  })),
]);
type DisplayOption = (typeof displayOptions.value)[number];
const busy = ref(false);
const removalErrors = ref<Record<string, string>>({});
const removalStatus = ref("");
const usedValueIds = computed(() => new Set(props.variants.flatMap((variant) => (variant.values ?? []).map((item) => item.id))));
const hasUsedValue = computed(() => props.serverOptions.some((option) => option.values.some((value) => usedValueIds.value.has(value.id))));
const removable = (option: DisplayOption, item: DisplayValue) =>
  item.saved && option.values.length > 1 && !usedValueIds.value.has(item.id);
let focusOption = "";
let focusValueId: number | null = null;
let acceptedRemoval = false;
const restoreRemovalFocus = (preferOpener: boolean) => nextTick(() => {
  const ids = [
    ...(preferOpener && focusValueId !== null ? [`remove-value-${focusValueId}`] : []),
    `value-${focusOption}`,
    `add-value-${focusOption}`,
    `option-row-${focusOption}`,
    "add-another-option",
  ];
  for (const id of ids) {
    const element = document.getElementById(id);
    if (element instanceof HTMLElement && element.isConnected && !element.matches(":disabled") && element.getClientRects().length) {
      element.focus();
      break;
    }
  }
});
const confirmRemoveValue = (option: DisplayOption, item: DisplayValue) => {
  if (busy.value || props.locked || option.id === undefined || !item.saved || !removable(option, item)) return;
  const optionId = option.id;
  focusOption = option.key;
  focusValueId = item.id;
  acceptedRemoval = false;
  confirm.require({
    group: "optionValueRemoval",
    header: t("Remove {value}", { value: item.value }),
    message: t("Remove {value} from {option}?", { value: item.value, option: option.name }),
    defaultFocus: "reject",
    rejectProps: { label: t("Cancel"), severity: "secondary", outlined: true },
    acceptProps: {
      label: t("Remove {value}", { value: item.value }),
      severity: "danger",
      class: "min-w-0 whitespace-normal [overflow-wrap:anywhere] !border-red-700 !bg-red-700 hover:!border-red-800 hover:!bg-red-800 dark:!border-[var(--p-button-danger-border-color)] dark:!bg-[var(--p-button-danger-background)] dark:hover:!border-[var(--p-button-danger-hover-border-color)] dark:hover:!bg-[var(--p-button-danger-hover-background)]",
    },
    reject: () => restoreRemovalFocus(true),
    onHide: () => { if (!acceptedRemoval) restoreRemovalFocus(true); },
    accept: () => {
      if (busy.value) return;
      acceptedRemoval = true;
      emit("update:removing-value", true);
      busy.value = true;
      removalStatus.value = "";
      delete removalErrors.value[option.key];
      let completed = false;
      router.delete(route("value.destroy", { product: props.productId, option: optionId, value: item.id }), {
        data: { require_remaining_value: true },
        preserveState: true,
        preserveScroll: true,
        onSuccess: () => {
          completed = true;
          removalStatus.value = t("Value {value} removed from {option}.", { value: item.value, option: option.name });
        },
        onError: (errs) => {
          completed = true;
          removalErrors.value[option.key] = message(errs.optionValueRemoval ?? Object.values(errs)[0] ?? "An unexpected error occurred.");
        },
        onFinish: () => {
          if (!completed) removalErrors.value[option.key] = t("An unexpected error occurred.");
          busy.value = false;
          emit("update:removing-value", false);
          restoreRemovalFocus(!!removalErrors.value[option.key]);
        },
      });
    },
  });
};
const deletingIndex = ref<number | null>(null);
const optionErrors = ref<Record<string, string>>({});
const valueErrors = ref<Record<string, string>>({});
const drafts = ref<Record<string, string>>({});
const activeKey = ref<string | null>(null);
const savingValue = ref(false);
const valueFailure = ref("");
const { clearValidationToast, reportInvalidFields } = useProductFormFeedback({}, () => ({
  value: `value-${activeKey.value}`,
}));
const { defineField, errors, handleSubmit, isSubmitting, setErrors, setFieldValue } = useForm({
  validationSchema: toTypedSchema(object({
    value: string().required(t("The value field is required.")).test("nonblank", t("The value field is required."), (value) => !!value?.trim()).max(50, t("The value field must not be greater than 50 characters.")),
  })),
  initialValues: { value: "" },
});
watch(() => busy.value || isSubmitting.value, (pending) => emit("update:removing-value", pending), { flush: "sync" });
const [value, valueAttrs] = defineField("value");
watch(options, (current) => emit("update:modelValue", current), { deep: true });
const canLock = computed(() => displayOptions.value.length > 0 &&
  displayOptions.value.every((option) => !!option.name.trim() && option.values.length > 0) &&
  !displayOptions.value.some((option, index) => displayOptions.value.some((other, i) => i !== index && other.name === option.name)));
const duplicateName = (option: DisplayOption) => !!option.name && displayOptions.value.some((other) => other.key !== option.key && other.name === option.name);
const addOption = () => {
  if (busy.value || !props.canAddOption) return;
  if (displayOptions.value.length === 0 && props.locked) {
    emit("update:locked", false);
    emit("options-unlocked");
  }
  options.value.push({ name: "", values: [], saved: false });
  const option = options.value[options.value.length - 1];
  nextTick(() => document.getElementById(`option-${draftKey(option)}`)?.focus());
};
const openValue = (option: DisplayOption) => {
  if (busy.value) return;
  valueFailure.value = "";
  activeKey.value = option.key;
  setFieldValue("value", drafts.value[option.key] ?? "");
  setErrors({ value: undefined });
  nextTick(() => document.getElementById(`value-${option.key}`)?.focus());
};
const cancelValue = (option: DisplayOption) => {
  if (busy.value) return;
  delete drafts.value[option.key];
  delete valueErrors.value[option.key];
  activeKey.value = null;
  setErrors({ value: undefined });
  nextTick(() => document.getElementById(`add-value-${option.key}`)?.focus());
};
const onValueInput = (option: DisplayOption, event: Event) => {
  valueFailure.value = "";
  drafts.value[option.key] = (event.target as HTMLInputElement).value;
  delete valueErrors.value[option.key];
};
const finishOptionSave = (focusId: string | undefined) => {
  busy.value = false;
  if (focusId) nextTick(() => document.getElementById(focusId)?.focus());
};
// Match Laravel Str::trim at the edges; spelling and internal characters stay significant.
const valueEdges = /[\s\u0085\u00ad\u034f\u061c\u115f\u1160\u17b4\u17b5\u180e\u200b-\u200f\u2060-\u2065\u206a-\u206f\u2800\u3164\uffa0\u{1d159}\u{1d173}-\u{1d17a}\u{e0020}]/u;
function storedValue(text: string) {
  const characters = Array.from(text);
  while (characters.length && valueEdges.test(characters[0])) characters.shift();
  while (characters.length && valueEdges.test(characters[characters.length - 1])) characters.pop();
  return characters.join("");
}

const submitValue = (option: DisplayOption) => handleSubmit((values) => {
  if (busy.value || activeKey.value !== option.key) return;
  clearValidationToast();
  const entered = option.saved ? storedValue(values.value) : values.value.trim();
  if (!entered) {
    const required = t("The value field is required.");
    setErrors({ value: required });
    reportInvalidFields({ value: required });
    return;
  }
  if (option.values.some(item => item.value === entered)) {
    const duplicate = t("This value is already in the option.");
    valueErrors.value[option.key] = duplicate;
    reportInvalidFields({ value: duplicate });
    return;
  }
  if (!option.saved && option.local) {
    option.local.values.push(entered);
    cancelValue(option);
    return;
  }
  const optionId = option.id;
  if (optionId === undefined) return;
  let completed = false;
  let focusId: string | undefined;
  busy.value = true;
  savingValue.value = true;
  emit("value-saving");
  valueFailure.value = "";
  delete valueErrors.value[option.key];
  router.post(route("value.store", { product: props.productId, option: optionId }), { value: entered }, {
    preserveState: true,
    onSuccess: (page) => {
      completed = true;
      if (page.component !== "Products/Edit/Index") return;
      delete drafts.value[option.key];
      activeKey.value = null;
      focusId = `add-value-${option.key}`;
      toast.add({ severity: "success", summary: t("Success"), detail: t("Value saved"), life: 3000, closable: false });
    },
    onError: (errs) => {
      completed = true;
      if (errs.value) valueErrors.value[option.key] = message(errs.value);
      else valueFailure.value = message(Object.values(errs)[0] ?? "An unexpected error occurred.");
    },
    onHttpException: (response) => {
      if (response.status === 403 || response.status === 404) {
        completed = true;
        emit("authority-lost");
      }
      return false;
    },
    onNetworkError: () => false,
    onFinish: () => {
      savingValue.value = false;
      finishOptionSave(focusId);
      if (!completed) {
        // A cancellation or a lost response cannot tell us whether the insert committed.
        emit("value-uncertain", optionId, entered, (found) => {
          if (found) cancelValue(option);
          else nextTick(() => document.getElementById(`value-${option.key}`)?.focus());
        });
      } else if (valueErrors.value[option.key]) {
        reportInvalidFields({ value: valueErrors.value[option.key] });
      }
    },
  });
}, ({ errors: invalid }) => {
  if (invalid.value) reportInvalidFields({ value: invalid.value });
})();
const saveOption = (option: DisplayOption) => {
  const local = option.local;
  if (busy.value || !props.canAddOption || activeKey.value === option.key || !local || !local.name.trim() || !local.values.length || duplicateName(option)) return;
  let focusId: string | undefined;
  busy.value = true;
  delete optionErrors.value[option.key];
  router.post(route("option.store", props.productId), { name: local.name, values: [...local.values] }, {
    preserveState: true,
    onSuccess: () => {
      const index = options.value.indexOf(local);
      if (index !== -1) options.value.splice(index, 1);
      delete drafts.value[option.key];
      if (activeKey.value === option.key) activeKey.value = null;
      focusId = "add-another-option";
      toast.add({ severity: "success", summary: t("Success"), detail: t("Option saved"), life: 3000, closable: false });
    },
    onError: (errs) => {
      optionErrors.value[option.key] = message(Object.values(errs)[0] ?? "An unexpected error occurred.");
      focusId = `option-${option.key}`;
    },
    onFinish: () => finishOptionSave(focusId),
  });
};
const deleteOption = (option: DisplayOption, index: number) => {
  if (busy.value) return;
  if (option.id) {
    deletingIndex.value = index;
    busy.value = true;
    delete removalErrors.value[option.key];
    router.delete(route("option.destroy", { product: props.productId, option: option.id }), {
      onError: (errs) => {
        removalErrors.value[option.key] = message(errs.optionRemoval ?? Object.values(errs)[0] ?? "An unexpected error occurred.");
        nextTick(() => document.getElementById(`option-row-${option.key}`)?.focus());
      },
      onFinish: () => { deletingIndex.value = null; busy.value = false; },
    });
  } else if (option.local) {
    emit("option-deleted", option.local);
    const localIndex = options.value.indexOf(option.local);
    if (localIndex !== -1) options.value.splice(localIndex, 1);
    if (props.serverOptions.length === 0 && options.value.length === 0) {
      activeKey.value = null;
      emit("update:locked", true);
      nextTick(() => document.getElementById("add-first-option")?.focus());
    }
  }
};
</script>

<template>
  <div>
    <div v-if="displayOptions.length === 0">
      <Button v-can="'product.manage'" id="add-first-option" icon="fa fa-plus" text class="!text-surface-700 dark:!text-surface-200" :label="t('Add options like size or color')" :disabled="busy || !canAddOption" @click="addOption" />
    </div>
    <div v-else>
      <div v-for="(option, index) in displayOptions" :id="`option-row-${option.key}`" :key="option.key" tabindex="-1" class="grid min-w-0 grid-cols-[minmax(0,1fr)_auto] items-start gap-2 border-b border-surface-200 py-3 first:pt-0 dark:border-surface-700 md:grid-cols-[minmax(0,1fr)_minmax(0,2fr)_auto]">
        <div class="flex min-w-0 flex-col gap-1">
          <label :for="`option-${option.key}`" class="sr-only">{{ t("Option Name") }}</label>
          <InputText v-if="option.local" :id="`option-${option.key}`" v-model="option.local.name" class="w-full" :placeholder="t('Option Name')" :disabled="locked || busy" :invalid="duplicateName(option) || (!!optionErrors[option.key] && activeKey !== option.key)" :aria-describedby="duplicateName(option) || (optionErrors[option.key] && activeKey !== option.key) ? `option-error-${option.key}` : undefined" autocomplete="off" />
          <InputText v-else :id="`option-${option.key}`" :model-value="option.name" class="w-full" disabled />
          <small v-if="duplicateName(option) || (optionErrors[option.key] && activeKey !== option.key)" :id="`option-error-${option.key}`" class="text-red-700 dark:text-red-300" role="alert">{{ (activeKey !== option.key && optionErrors[option.key]) || t("This option name is already in use.") }}</small>
        </div>
        <Button v-tooltip.left="t('Delete')" :aria-label="t('Remove option {name}', { name: option.name || index + 1 })" icon="fa fa-trash" text rounded severity="danger" class="!min-h-11 !min-w-11 [&:not(:hover,:focus-visible,:active)]:!text-[var(--p-button-text-secondary-color)] focus-visible:!outline-red-700 dark:focus-visible:!outline-red-300 col-start-2 row-start-1 md:col-start-3" :disabled="locked || busy" :loading="deletingIndex === index" @click="deleteOption(option, index)" />
        <div class="col-span-2 row-start-2 flex min-w-0 flex-wrap items-start gap-2 md:col-span-1 md:col-start-2 md:row-start-1">
          <span v-for="(item, valueIndex) in option.values" :key="item.saved ? `saved-${item.id}` : `draft-${valueIndex}-${item.value}`" class="inline-flex min-h-11 min-w-0 max-w-full items-center gap-1 rounded-md bg-surface-100 pl-2 pr-1 text-sm ring-1 ring-inset ring-surface-300 dark:bg-surface-800 dark:ring-surface-600">
            <span class="min-w-0 [overflow-wrap:anywhere]">{{ item.value }}</span>
            <span v-if="item.saved && !locked && !removable(option, item)" v-can="'product.manage'" class="min-w-0 text-surface-700 dark:text-surface-200 [overflow-wrap:anywhere]"><i v-if="usedValueIds.has(item.id)" class="fa fa-lock" role="img" :aria-label="t('In use')" /><template v-else>{{ t("Last value") }}</template></span>
            <Button v-if="!item.saved && option.local && !locked" icon="fa fa-xmark" text rounded size="small" severity="danger" class="!min-h-11 !min-w-11 shrink-0 [&:not(:hover,:focus-visible,:active)]:!text-[var(--p-button-text-secondary-color)] focus-visible:!outline-red-700 dark:focus-visible:!outline-red-300" :aria-label="t('Remove value {value}', { value: item.value })" :disabled="busy" @click="option.local.values.splice(valueIndex, 1)" />
            <Button v-if="item.saved && !locked && removable(option, item)" v-can="'product.manage'" :id="`remove-value-${item.id}`" icon="fa fa-xmark" text rounded size="small" severity="danger" class="!min-h-11 !min-w-11 shrink-0 [&:not(:hover,:focus-visible,:active)]:!text-[var(--p-button-text-secondary-color)] focus-visible:!outline-red-700 dark:focus-visible:!outline-red-300" :aria-label="t('Remove {value} from {option}', { value: item.value, option: option.name })" :disabled="busy" @click="confirmRemoveValue(option, item)" />
          </span>
          <Button v-if="activeKey !== option.key && !locked" v-can="'product.manage'" :id="`add-value-${option.key}`" :label="t('Value')" icon="fa fa-plus" outlined class="border-dashed !border-surface-500 !text-surface-700 dark:!border-surface-400 dark:!text-surface-200" :disabled="!option.name.trim() || busy" :aria-label="t('Add value to {name}', { name: option.name || index + 1 })" @click="openValue(option)" />
          <div v-if="activeKey === option.key && !locked" class="flex max-w-full min-w-0 flex-wrap items-center gap-2">
            <label :for="`value-${option.key}`" class="sr-only">{{ t("Option Values") }}</label>
            <InputText :id="`value-${option.key}`" v-model="value" v-bind="valueAttrs" class="w-32 max-w-full min-w-0" :disabled="busy" :invalid="!!errors.value || !!valueErrors[option.key]" :aria-invalid="!!errors.value || !!valueErrors[option.key]" :aria-describedby="errors.value || valueErrors[option.key] ? `value-error-${option.key}` : undefined" @input="onValueInput(option, $event)" @keydown.enter.prevent="!$event.repeat && !isSubmitting && submitValue(option)" @keydown.esc.stop.prevent="cancelValue(option)" />
            <Button icon="fa fa-check" outlined class="!border-primary-700 !text-primary-700 dark:!border-primary-300 dark:!text-primary-300" :aria-label="option.saved ? t('Save value') : t('Add value')" :disabled="busy || isSubmitting" @click="submitValue(option)" />
            <Button icon="fa fa-xmark" outlined severity="secondary" class="!border-surface-500 !text-surface-700 dark:!border-surface-400 dark:!text-surface-200" :aria-label="t('Cancel')" :disabled="busy" @click="cancelValue(option)" />
            <span class="basis-full text-sm text-surface-600 dark:text-surface-300" role="status">{{ savingValue ? t("Saving value…") : option.saved ? t("Save value") : t("Add value to draft") }}</span>
            <small v-if="valueFailure" role="alert" class="basis-full text-red-700 dark:text-red-300">{{ valueFailure }}</small>
            <small v-if="errors.value || valueErrors[option.key]" :id="`value-error-${option.key}`" class="basis-full text-red-700 dark:text-red-300" role="alert"><i class="fa fa-circle-exclamation mr-1" aria-hidden="true" />{{ errors.value || valueErrors[option.key] }}</small>
          </div>
          <Button v-if="option.local && !locked" v-can="'product.manage'" :label="t('Save option')" outlined class="!border-surface-500 !text-surface-700 dark:!border-surface-400 dark:!text-surface-200" :disabled="busy || !canAddOption || activeKey === option.key || !option.name.trim() || !option.values.length || duplicateName(option)" @click="saveOption(option)" />
          <small v-if="removalErrors[option.key]" class="basis-full text-red-700 dark:text-red-300" role="alert">{{ removalErrors[option.key] }}</small>
        </div>
      </div>
      <div v-if="!locked" class="flex">
        <Button v-can="'product.manage'" id="add-another-option" icon="fa fa-plus" text class="!text-surface-700 dark:!text-surface-200" :label="t('Add another option')" :disabled="busy || !canAddOption" @click="addOption" />
      </div>
    </div>
    <p v-if="!locked && hasUsedValue" v-can="'product.manage'" class="mt-2 text-sm text-surface-700 dark:text-surface-200"><i class="fa fa-lock" aria-hidden="true" /> {{ t("In use by a saved variant, including archived variants.") }}</p>
    <p v-if="!canAddOption" class="mt-2 text-sm text-surface-700 dark:text-surface-200">{{ t("New options cannot be added after variants are configured.") }}</p>
    <div v-if="displayOptions.length > 0" class="mt-3 flex justify-end">
      <Button v-if="!locked" :label="t('Confirm Options')" icon="fa fa-lock" :disabled="!canLock || busy" @click="emit('update:locked', true)" />
      <Button v-if="locked" :label="t('Edit Options')" icon="fa fa-pen" severity="secondary" outlined :disabled="busy" @click="emit('update:locked', false); emit('options-unlocked')" />
    </div>
    <p role="status" aria-live="polite" class="text-sm text-surface-700 dark:text-surface-200">{{ removalStatus }}</p>
    <ConfirmDialog group="optionValueRemoval" :pt="{ header: { class: 'min-w-0' }, title: { class: 'min-w-0 [overflow-wrap:anywhere]' }, content: { class: 'min-w-0' }, message: { class: 'min-w-0 [overflow-wrap:anywhere]' }, footer: { class: 'flex-wrap' } }" />
  </div>
</template>
