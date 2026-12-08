<script setup lang="ts">
import { Button, Card, ConfirmDialog, InputText, Message, MultiSelect, Select, SelectButton, Textarea, useConfirm, useToast } from "primevue";
import type { ToastMessageOptions } from "primevue/toast";

import { router } from "@inertiajs/vue3";
import { useI18n } from "vue-i18n";
import { useForm } from "vee-validate";
import { toTypedSchema } from "@vee-validate/yup";
import { object, string, number, array } from "yup";
import type { CreateVariant } from "@app-types/product-types";
import { route } from "ziggy-js";
import { computed, nextTick, onMounted, onUnmounted, ref, watch } from "vue";
import { configureYupLocale } from "@/validations/yupLocale";
import type { Brand } from "@app-types/brand-types";
import type { BrandResponse } from "@app-types/brand-types";
import type { Category } from "@app-types/category-types";
import type { CategoryResponse } from "@app-types/category-types";
import type { MeasurementUnit } from "@app-types/measurement-unit-types";
import type { MeasurementUnitResponse } from "@app-types/measurement-unit-types";
import AppLayout from "@layouts/admin.vue";
import CreateBrandDialog from "@pages/Products/Components/CreateBrandDialog.vue";
import CreateCategoryDialog from "@pages/Products/Components/CreateCategoryDialog.vue";
import CreateMeasurementUnitDialog from "@pages/Products/Components/CreateMeasurementUnitDialog.vue";
import ProductImages from "@pages/Products/Components/ProductImages.vue";
import OptionsEditor from "@pages/Products/Create/Components/OptionsEditor.vue";
import VariantsPanel from "@pages/Products/Create/Components/VariantsPanel.vue";

defineOptions({ layout: AppLayout });
const props = defineProps<{
  brands: Brand[];
  categories: Category[];
  measurementUnits: MeasurementUnit[];
}>();
const toast = useToast();
const confirm = useConfirm();
const { t } = useI18n();
configureYupLocale(t);

const brands = ref<Array<Pick<Brand, "id" | "name">>>([...props.brands]);
const categories = ref<Array<Pick<Category, "id" | "name">>>([...props.categories]);
const measurementUnits = ref<Array<Pick<MeasurementUnit, "id" | "name">>>([...props.measurementUnits]);
const showBrandEditor = ref(false);
const showCategoryEditor = ref(false);
const showMeasurementUnitEditor = ref(false);

// Product type selector
const productTypeOptions = [
  { label: t("Simple"), value: false },
  { label: t("With variants"), value: true },
];

const hasVariants = ref(false);
const resettingAfterSave = ref(false);
const freshEditorKey = ref(0);
const savedNotice = ref(false);
const savedNoticeElement = ref<HTMLElement | null>(null);
const pageHeading = ref<HTMLElement | null>(null);
let noticeTimer: ReturnType<typeof setTimeout> | undefined;
let noticeStarted = 0;
let noticeRemaining = 8000;
let noticeHovered = false;
let noticeFocused = false;

const pauseNotice = () => {
  if (noticeTimer === undefined) return;
  clearTimeout(noticeTimer);
  noticeTimer = undefined;
  noticeRemaining = Math.max(0, noticeRemaining - (performance.now() - noticeStarted));
};
const hideNotice = (restoreFocus = false) => {
  pauseNotice();
  if (restoreFocus && savedNoticeElement.value?.contains(document.activeElement)) pageHeading.value?.focus();
  savedNotice.value = false;
  noticeHovered = false;
  noticeFocused = false;
};
const resumeNotice = () => {
  if (!savedNotice.value || noticeHovered || noticeFocused || document.hidden || noticeTimer !== undefined) return;
  noticeStarted = performance.now();
  noticeTimer = setTimeout(() => {
    noticeTimer = undefined;
    if (savedNoticeElement.value?.contains(document.activeElement)) {
      noticeFocused = true;
      noticeRemaining = 0;
      return;
    }
    hideNotice();
  }, noticeRemaining);
};
const onNoticePointer = (hovered: boolean) => {
  noticeHovered = hovered;
  if (hovered) pauseNotice();
  else resumeNotice();
};
const onNoticeFocusIn = () => {
  noticeFocused = true;
  pauseNotice();
};
const onNoticeFocusOut = (event: FocusEvent) => {
  if (event.relatedTarget instanceof Node && savedNoticeElement.value?.contains(event.relatedTarget)) return;
  noticeFocused = false;
  resumeNotice();
};
const onVisibilityChange = () => {
  if (document.hidden) pauseNotice();
  else resumeNotice();
};
const onPageShow = (event: PageTransitionEvent) => {
  if (event.persisted) hideNotice();
};
onMounted(() => {
  window.addEventListener("pageshow", onPageShow);
  window.addEventListener("pagehide", pauseNotice);
  document.addEventListener("visibilitychange", onVisibilityChange);
});
onUnmounted(() => {
  hideNotice();
  window.removeEventListener("pageshow", onPageShow);
  window.removeEventListener("pagehide", pauseNotice);
  document.removeEventListener("visibilitychange", onVisibilityChange);
});

// Options state (local for create)
const localOptions = ref<Array<{ name: string; values: string[]; saved: boolean }>>([]);
const optionNames = ref<string[]>([]);
const selectionProblem = ref(false);

// Variants state
const variants = ref<CreateVariant[]>([]);
const saving = ref(false);
let submitErrorToast: ToastMessageOptions | undefined;
const variantErrors = ref<Record<string, Record<string, string>>>({});
const errorSummary = ref<HTMLElement | null>(null);
const serverSummary = ref<string[]>([]);
const { te } = useI18n();
const message = (value: string) => te(value) ? t(value) : value;
const variantTarget = (key: string) => `variant-${Array.from({ length: key.length }, (_, index) => key.charCodeAt(index).toString(16).padStart(4, "0")).join("")}`;
const summaryFields = [
  { field: "name", id: "name", label: "Name" },
  { field: "description", id: "description", label: "Description" },
  { field: "categories_ids", id: "categories", label: "Categories" },
  { field: "brand_id", id: "brand", label: "Brand" },
  { field: "measurement_unit_id", id: "measurement-unit", label: "Measurement Unit" },
] as const;
const back = () => router.visit(route("products"));

const confirmedOptions = computed(() => localOptions.value.map((o) => ({ name: o.name, values: o.values })));
const selectionKey = (values: Record<string, string>) => JSON.stringify(Object.entries(values).sort(([a], [b]) => a.localeCompare(b)));
const optionsReady = computed(() => localOptions.value.length > 0 &&
  localOptions.value.every((option) => !!option.name.trim() && option.values.length > 0 &&
    option.values.every((value) => !!value.trim()) && new Set(option.values).size === option.values.length) &&
  new Set(localOptions.value.map((option) => option.name)).size === localOptions.value.length);
const selectionReady = computed(() => optionsReady.value && variants.value.length > 0 &&
  new Set(variants.value.map((variant) => variant.key)).size === variants.value.length &&
  variants.value.every((variant) => Object.keys(variant.option_values).length === localOptions.value.length &&
    localOptions.value.every((option) => option.values.includes(variant.option_values[option.name])) &&
    variant.key === selectionKey(variant.option_values)));
watch(selectionReady, (ready) => {
  if (ready) selectionProblem.value = false;
});

watch(() => localOptions.value.map((option) => option.name), (names) => {
  if (!variants.value.length) {
    optionNames.value = [...names];
    return;
  }
  if (names.length !== optionNames.value.length || names.some((name) => !name.trim()) || new Set(names).size !== names.length) return;
  if (names.every((name, index) => name === optionNames.value[index])) return;
  const previous = optionNames.value;
  const updatedErrors: Record<string, Record<string, string>> = {};
  variants.value = variants.value.map((variant) => {
    const option_values = Object.fromEntries(names.map((name, index) => [name, variant.option_values[previous[index]]]));
    const key = selectionKey(option_values);
    if (variantErrors.value[variant.key]) updatedErrors[key] = variantErrors.value[variant.key];
    return { ...variant, key, option_values };
  });
  variantErrors.value = updatedErrors;
  optionNames.value = [...names];
}, { deep: true });

const affectedChoices = ref<Array<{ key: string; label: string }>>([]);
const confirmSelectionLoss = (affected: CreateVariant[], action: () => void) => {
  if (affected.length === 0) { action(); return; }
  affectedChoices.value = affected.map((variant) => ({
    key: variant.key,
    label: Object.entries(variant.option_values).map(([name, value]) => `${name}: ${value}`).join(", "),
  }));
  confirm.require({
    group: "selection-loss",
    header: t("Change selected variants?"),
    message: affected.length === 1
      ? t("This change removes one selected combination. Continue?")
      : t("This change removes {count} selected combinations. Continue?", { count: affected.length }),
    icon: "fa fa-triangle-exclamation",
    rejectProps: { label: t("Cancel"), severity: "secondary", outlined: true },
    acceptProps: { label: affected.length === 1 ? t("Remove combination") : t("Remove {count} combinations", { count: affected.length }), severity: "danger" },
    accept: action,
  });
};
const onAddOption = () => confirmSelectionLoss(variants.value, () => {
  variants.value = [];
  variantErrors.value = {};
  localOptions.value = [...localOptions.value, { name: "", values: [], saved: false }];
});
const onRemoveOption = (index: number) => confirmSelectionLoss(variants.value, () => {
  variants.value = [];
  variantErrors.value = {};
  localOptions.value = localOptions.value.filter((_, current) => current !== index);
});
const onRemoveValue = (index: number, value: string) => {
  const option = localOptions.value[index];
  if (!option) return;
  const selectedName = optionNames.value[index] ?? option.name;
  const affected = variants.value.filter((variant) => variant.option_values[selectedName] === value);
  confirmSelectionLoss(affected, () => {
    onVariantsUpdate(variants.value.filter((variant) => variant.option_values[selectedName] !== value));
    localOptions.value = localOptions.value.map((item, current) => current === index ? { ...item, values: item.values.filter((entry) => entry !== value) } : item);
  });
};

const onVariantsUpdate = (updated: CreateVariant[]) => {
  for (const old of variants.value) {
    const current = updated.find((variant) => variant.key === old.key);
    if (!current) {
      delete variantErrors.value[old.key];
    } else if (variantErrors.value[old.key]) {
      if (current.identifier !== old.identifier) delete variantErrors.value[old.key].identifier;
      if (current.barcode !== old.barcode) delete variantErrors.value[old.key].barcode;
      if (Object.keys(variantErrors.value[old.key]).length === 0) delete variantErrors.value[old.key];
    }
  }
  variants.value = updated;
};

// Confirm dialog when toggling from variants to simple
watch(hasVariants, (newVal, oldVal) => {
  if (resettingAfterSave.value) return;
  if (oldVal === true && newVal === false && (localOptions.value.length > 0 || variants.value.length > 0)) {
    confirm.require({
      group: "headless",
      message: t("Switching to Simple Product will remove all configured variants."),
      header: t("Remove Variants?"),
      icon: "fa fa-triangle-exclamation",
      rejectProps: { label: t("Cancel"), severity: "secondary", outlined: true },
      acceptProps: { label: t("Switch to Simple"), severity: "danger" },
      accept: () => {
        variants.value = [];
        localOptions.value = [];
        variantErrors.value = {};
      },
      reject: () => {
        hasVariants.value = true;
      },
    });
  }
});

// Schema
const schema = toTypedSchema(
  object({
    name: string().required().test("nonblank", t("The name field is required."), (value) => !!value?.trim()).max(255),
    description: string().nullable().optional().max(350),
    status: string().required().oneOf(["active", "inactive", "archived"]),
    brand_id: number().required(),
    measurement_unit_id: number().required(),
    categories_ids: array().of(number().required()).required().min(1, t("At least one category is required")),
  }),
);

const { handleSubmit, errors, defineField, isSubmitting, setErrors, submitCount, resetForm } = useForm({
  validationSchema: schema,
  validateOnMount: false,
  initialValues: {
    name: "",
    description: "",
    status: "active",
    brand_id: undefined as number | undefined,
    measurement_unit_id: undefined as number | undefined,
    categories_ids: [] as number[],
  },
});

const [name, nameAttrs] = defineField("name");
const [description, descriptionAttrs] = defineField("description");
const [status, statusAttrs] = defineField("status");
const [brandId, brandIdAttrs] = defineField("brand_id");
const [measurementUnitId, measurementUnitIdAttrs] = defineField("measurement_unit_id");
const [categoriesIds, categoriesIdsAttrs] = defineField("categories_ids");

const addOption = <T extends { id: number; name: string }>(options: T[], option: T): T[] => {
  return [...options, option].sort((a, b) => a.name.localeCompare(b.name));
};

const onBrandCreated = (brand: BrandResponse) => {
  brands.value = addOption(brands.value, brand);
  brandId.value = brand.id;
};

const onCategoryCreated = (category: CategoryResponse) => {
  categories.value = addOption(categories.value, category);
  categoriesIds.value = [...new Set([...(categoriesIds.value ?? []), category.id])];
};

const onMeasurementUnitCreated = (measurementUnit: MeasurementUnitResponse) => {
  measurementUnits.value = addOption(measurementUnits.value, measurementUnit);
  measurementUnitId.value = measurementUnit.id;
};

// Description char counter
const descriptionCharCount = computed(() => (description.value ?? "").length);
const onDescriptionInput = () => {};

// Pending media tracking
const pendingMedia = ref<Array<{ id: number; thumb_url: string; full_url: string }>>([]);
const mediaProcessing = ref(false);

const onMediaProcessingUpdate = (processing: boolean) => {
  mediaProcessing.value = processing;
};

// Submit
const submitValidated = handleSubmit((values) => {
  if (saving.value) return;
  if (mediaProcessing.value) {
    toast.add({
      severity: "warn",
      summary: t("Warning"),
      detail: t("Please wait for media uploads to finish."),
      life: 3000,
    });

    return;
  }

  const submittedVariants = variants.value.map((variant) => variant.key);
  const payload = {
    ...values,
    pending_media_ids: pendingMedia.value.map((m) => m.id),
    has_variants: hasVariants.value,
    ...(hasVariants.value ? {
      options: localOptions.value.map((o) => ({ name: o.name, values: o.values })),
      variants: variants.value.map((v) => ({ option_values: v.option_values })),
    } : {}),
  };

  if (hasVariants.value) {
    if (!selectionReady.value) {
      selectionProblem.value = true;
      nextTick(() => document.getElementById("configurable-variants-heading")?.focus());
      return;
    }

  }

  variantErrors.value = {};
  serverSummary.value = [];
  if (submitErrorToast) {
    toast.remove(submitErrorToast);
    submitErrorToast = undefined;
  }
  saving.value = true;
  router.post(route("products.store"), payload, {
    onSuccess: (page) => {
      if (page.flash.catalogConfigurableProductSaved === true) {
        resettingAfterSave.value = true;
        resetForm();
        localOptions.value = [];
        variants.value = [];
        optionNames.value = [];
        selectionProblem.value = false;
        pendingMedia.value = [];
        variantErrors.value = {};
        serverSummary.value = [];
        hasVariants.value = false;
        freshEditorKey.value++;
        hideNotice();
        noticeRemaining = 8000;
        savedNotice.value = true;
        nextTick(() => {
          resettingAfterSave.value = false;
          if (!savedNotice.value) return;
          pageHeading.value?.focus();
          noticeHovered = savedNoticeElement.value?.matches(":hover") ?? false;
          resumeNotice();
        });
        return;
      }
      toast.add({
        severity: "success",
        summary: t("Success"),
        detail: t("Product created successfully"),
        life: 3000,
      });
    },
    onError: (errs) => {
      setErrors(errs);
      const rows: Record<string, Record<string, string>> = {};
      for (const [field, value] of Object.entries(errs)) {
        const match = /^variants\.(\d+)\.(.+)$/.exec(field);
        const key = match && submittedVariants[Number(match[1])];
        if (key && match) (rows[key] ??= {})[match[2]] = message(value);
      }
      variantErrors.value = rows;
      serverSummary.value = Object.entries(errs).filter(([field]) => !/^variants\.\d+\./.test(field)).map(([, value]) => message(value));
      nextTick(() => errorSummary.value?.focus());
      submitErrorToast = {
        severity: "error",
        summary: t("Error"),
        detail: message(Object.values(errs)[0] ?? "An error occurred"),
        life: 3000,
      };
      toast.add(submitErrorToast);
    },
    onFinish: () => { saving.value = false; },
  });
}, () => {
  nextTick(() => document.querySelector<HTMLElement>(".p-invalid input, input.p-invalid, .p-invalid[tabindex]")?.focus());
});
const onSubmit = () => {
  hideNotice();
  return submitValidated();
};
</script>

<template>
  <div class="mx-auto w-full max-w-6xl">
    <div class="flex justify-between mb-3">
      <div class="flex">
        <Button v-can="'product.view'" icon="fa fa-arrow-left" text severity="secondary" class="mr-2" :aria-label="t('Back')" @click="back" />
        <h4 ref="pageHeading" tabindex="-1" class="text-2xl font-bold flex items-center m-0">
          {{ t("Add Product") }}
        </h4>
      </div>
    </div>

    <div role="status" aria-live="polite" aria-atomic="true" class="sr-only">{{ savedNotice ? t("Product saved. You do not have access to configure its variants.") : "" }}</div>
    <div v-if="savedNotice" ref="savedNoticeElement" class="mb-4" @pointerenter="onNoticePointer(true)" @pointerleave="onNoticePointer(false)" @focusin="onNoticeFocusIn" @focusout="onNoticeFocusOut">
      <Message severity="success" icon="fa fa-circle-check" closable :close-button-props="{ 'aria-label': t('Close') }" :pt="{ root: { role: 'group', 'aria-live': 'off' }, icon: { 'aria-hidden': 'true' }, text: { class: 'text-surface-700 dark:text-surface-200' } }" @close="hideNotice(true)">
        {{ t("Product saved. You do not have access to configure its variants.") }}
      </Message>
    </div>
    <div v-if="serverSummary.length || Object.keys(variantErrors).length" ref="errorSummary" tabindex="-1" role="alert" class="mb-4">
      <p>{{ t("Please review the errors in the form") }}</p>
      <ul><li v-for="(error, index) in serverSummary" :key="index">{{ error }}</li></ul>
      <ul>
        <template v-for="item in summaryFields" :key="item.field">
          <li v-if="errors[item.field]"><a :href="`#${item.id}`">{{ t(item.label) }}: {{ message(errors[item.field]!) }}</a></li>
        </template>
      </ul>
      <ul>
        <li v-for="(fields, key) in variantErrors" :key="key">
          <a :href="`#${variantTarget(key)}`">{{ key }}: {{ Object.values(fields).join(", ") }}</a>
        </li>
      </ul>
    </div>
    <div class="flex flex-col gap-4">
        <Card class="border border-surface-200 dark:border-surface-700">
          <template #title>{{ t("Identification") }}</template>
          <template #content>
            <div class="flex flex-col gap-4">
              <div class="flex flex-col gap-2">
                <label for="name">{{ t("Name") }} <span class="text-red-400">*</span></label>
                <InputText id="name" v-model="name" v-bind="nameAttrs" autocomplete="off" required :aria-describedby="errors.name ? 'name-error' : undefined" :class="{ 'p-invalid': submitCount > 0 && !!errors.name }" />
                <small id="name-error" v-if="submitCount > 0 && errors.name" class="text-red-400 dark:text-red-300">{{ message(errors.name) }}</small>
              </div>
              <div class="flex flex-col gap-2">
                <label for="description">{{ t("Description") }}</label>
                <Textarea id="description" v-model="description" v-bind="descriptionAttrs" rows="2" :auto-resize="true" :aria-describedby="errors.description ? 'description-error' : undefined" :class="{ 'p-invalid': submitCount > 0 && !!errors.description }" @input="onDescriptionInput" />
                <div class="flex justify-end"><small class="text-surface-500 dark:text-surface-400">{{ descriptionCharCount }} / 350</small></div>
                <small id="description-error" v-if="submitCount > 0 && errors.description" class="text-red-400 dark:text-red-300">{{ message(errors.description) }}</small>
              </div>
              <div class="grid grid-cols-1 gap-4 md:grid-cols-2 2xl:grid-cols-3">
            <div class="flex min-w-0 flex-col gap-2">
              <div class="flex items-center justify-between">
                <label for="categories">
                  {{ t("Categories") }}
                  <span class="text-red-400">*</span>
                </label>
                <Button
                  v-can="'category.create'"
                  v-tooltip.top="t('Add Category')"
                  :aria-label="t('Add Category')"
                  icon="fa fa-plus"
                  severity="secondary"
                  text
                  rounded
                  size="small"
                  @click="showCategoryEditor = true"
                />
              </div>
              <MultiSelect
                input-id="categories"
                v-model="categoriesIds"
                v-bind="categoriesIdsAttrs"
                display="chip"
                filter
                :options="categories"
                option-label="name"
                option-value="id"
                :pt="{ hiddenInput: { 'aria-required': 'true', 'aria-describedby': submitCount > 0 && errors.categories_ids ? 'categories-error' : undefined } }"
                :invalid="submitCount > 0 && !!errors.categories_ids"
              />
              <small id="categories-error" v-if="submitCount > 0 && errors.categories_ids" class="text-red-400 dark:text-red-300">
                {{ message(errors.categories_ids) }}
              </small>
            </div>
            <div class="flex min-w-0 flex-col gap-2">
              <div class="flex items-center justify-between">
                <label for="brand">{{ t("Brand") }} <span aria-hidden="true">*</span></label>
                <Button
                  v-can="'brand.create'"
                  v-tooltip.top="t('Add Brand')"
                  :aria-label="t('Add Brand')"
                  icon="fa fa-plus"
                  severity="secondary"
                  text
                  rounded
                  size="small"
                  @click="showBrandEditor = true"
                />
              </div>
              <Select
                input-id="brand"
                v-model="brandId"
                v-bind="brandIdAttrs"
                filter
                show-clear
                :options="brands"
                option-label="name"
                option-value="id"
                :pt="{ label: { 'aria-required': 'true', 'aria-describedby': submitCount > 0 && errors.brand_id ? 'brand-error' : undefined } }"
                :invalid="submitCount > 0 && !!errors.brand_id"
              />
              <small id="brand-error" v-if="submitCount > 0 && errors.brand_id" class="text-red-400 dark:text-red-300">
                {{ message(errors.brand_id) }}
              </small>
            </div>
            <div class="flex min-w-0 flex-col gap-2">
              <div class="flex items-center justify-between">
                <label for="measurement-unit">{{ t("Measurement Unit") }} <span aria-hidden="true">*</span></label>
                <Button
                  v-can="'measurement_unit.create'"
                  v-tooltip.top="t('Add Measurement Unit')"
                  :aria-label="t('Add Measurement Unit')"
                  icon="fa fa-plus"
                  severity="secondary"
                  text
                  rounded
                  size="small"
                  @click="showMeasurementUnitEditor = true"
                />
              </div>
              <Select
                input-id="measurement-unit"
                v-model="measurementUnitId"
                v-bind="measurementUnitIdAttrs"
                show-clear
                :options="measurementUnits"
                option-label="name"
                option-value="id"
                :pt="{ label: { 'aria-required': 'true', 'aria-describedby': submitCount > 0 && errors.measurement_unit_id ? 'unit-error' : undefined } }"
                :invalid="submitCount > 0 && !!errors.measurement_unit_id"
              />
              <small id="unit-error" v-if="submitCount > 0 && errors.measurement_unit_id" class="text-red-400 dark:text-red-300">{{ message(errors.measurement_unit_id) }}</small>
            </div>
              </div>
            </div>
            <section class="mt-6 border-t border-surface-200 pt-4 dark:border-surface-700" aria-labelledby="configuration-heading">
              <h2 id="configuration-heading" class="mb-4 mt-0 text-base font-semibold">{{ t("Configuration") }}</h2>
            <div class="flex flex-col gap-4">
              <div class="grid grid-cols-1 gap-4 md:grid-cols-2 2xl:grid-cols-3">
                <div class="flex min-w-0 flex-col gap-2">
                  <label id="product-type-label">{{ t("Product Type") }}</label>
                  <SelectButton v-model="hasVariants" :options="productTypeOptions" :allow-empty="false" :disabled="saving" option-label="label" option-value="value" aria-labelledby="product-type-label" fluid :pt="{ pcToggleButton: { root: { class: 'min-w-0 flex-1' }, label: { class: 'whitespace-normal break-words text-center' } } }" />
                </div>
                <div class="flex min-w-0 flex-col gap-2">
                  <label for="status">{{ t("Status") }}</label>
                  <Select id="status" v-model="status" v-bind="statusAttrs" :options="[{ name: t('Active'), value: 'active' }, { name: t('Inactive'), value: 'inactive' }, { name: t('Archived'), value: 'archived' }]" option-label="name" option-value="value" />
                </div>
              </div>
            </div>
            </section>
          </template>
        </Card>
        <Card v-if="hasVariants" class="border border-surface-200 dark:border-surface-700" :inert="saving">
          <template #title><h2 id="configurable-variants-heading" tabindex="-1" class="m-0 text-lg font-semibold">{{ t("Options") }}</h2></template>
          <template #content>
            <div class="flex flex-col gap-4">
              <p v-if="selectionProblem" role="alert" class="m-0 text-sm text-red-500 dark:text-red-300">{{ t("Complete the options and select at least one valid combination.") }}</p>
              <OptionsEditor :key="freshEditorKey" v-model="localOptions" hide-confirmation delegate-removals delegate-add @add-option-request="onAddOption" @remove-option-request="onRemoveOption" @remove-value-request="onRemoveValue" />
              <VariantsPanel direct :options="confirmedOptions" :variants="variants" :row-errors="variantErrors" @update:variants="onVariantsUpdate" />
            </div>
          </template>
        </Card>
        <Card class="border border-surface-200 dark:border-surface-700" :inert="saving">
          <template #title><h2 id="images-heading" class="m-0 text-base font-semibold">{{ t("Images") }}</h2></template>
          <template #content>
            <section aria-labelledby="images-heading">
            <ProductImages :key="freshEditorKey" v-model:pending-media="pendingMedia" :remove-media-ids="[]" compact-empty non-overlay-upload-feedback @update:remove-media-ids="() => {}" @update:processing="onMediaProcessingUpdate" />
            </section>
          </template>
        </Card>
    </div>
    <div class="create-save-row mt-4 flex border-t border-surface-200 pt-4 dark:border-surface-700">
      <Button icon="fa fa-save" :label="saving ? t('Saving…') : t('Save')" class="create-save-button uppercase" raised :loading="saving || isSubmitting" :disabled="mediaProcessing || saving" @click="onSubmit()" />
    </div>

    <!-- Toggle variant confirmation -->
    <ConfirmDialog group="headless" />
    <ConfirmDialog group="selection-loss">
      <template #message="{ message: confirmation }">
        <div class="min-w-0 max-w-full">
          <p class="mt-0">{{ confirmation.message }}</p>
          <p class="mb-2 font-medium">{{ t("Affected combinations") }}</p>
          <ul class="m-0 max-h-60 overflow-y-auto break-words pl-5" :aria-label="t('Affected combinations')" tabindex="0">
            <li v-for="choice in affectedChoices" :key="choice.key">{{ choice.label }}</li>
          </ul>
        </div>
      </template>
    </ConfirmDialog>
    <CreateBrandDialog v-model:show-modal="showBrandEditor" @created="onBrandCreated" />
    <CreateCategoryDialog v-model:show-modal="showCategoryEditor" @created="onCategoryCreated" />
    <CreateMeasurementUnitDialog v-model:show-modal="showMeasurementUnitEditor" @created="onMeasurementUnitCreated" />
  </div>
</template>

<style scoped>
.create-save-button {
  width: 100%;
}

@media (min-width: 768px) and (orientation: portrait) {
  .create-save-button {
    width: 50%;
  }
}

@media (min-width: 900px) and (min-height: 500px) and (orientation: landscape), (min-width: 1280px) {
  .create-save-button {
    width: 33%;
  }
}
</style>
