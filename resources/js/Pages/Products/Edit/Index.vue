<script setup lang="ts">
import { Button, Card, InputText, MultiSelect, Select, SelectButton, Textarea, useToast } from "primevue";

import { router } from "@inertiajs/vue3";
import { useI18n } from "vue-i18n";
import { useForm } from "vee-validate";
import { toTypedSchema } from "@vee-validate/yup";
import { object, string, number, array } from "yup";
import { route } from "ziggy-js";
import { computed, nextTick, ref } from "vue";
import { configureYupLocale } from "@/validations/yupLocale";
import type { Brand } from "@app-types/brand-types";
import type { BrandResponse } from "@app-types/brand-types";
import type { Category } from "@app-types/category-types";
import type { CategoryResponse } from "@app-types/category-types";
import type { MeasurementUnit } from "@app-types/measurement-unit-types";
import type { MeasurementUnitResponse } from "@app-types/measurement-unit-types";
import type { ProductOption, ProductVariantInline } from "@app-types/product-types";
import AppLayout from "@layouts/admin.vue";
import AdminPageHeader from "@layouts/Components/AdminPageHeader.vue";
import CreateBrandDialog from "@pages/Products/Components/CreateBrandDialog.vue";
import CreateCategoryDialog from "@pages/Products/Components/CreateCategoryDialog.vue";
import CreateMeasurementUnitDialog from "@pages/Products/Components/CreateMeasurementUnitDialog.vue";
import ProductImages from "@pages/Products/Components/ProductImages.vue";
import ProductFieldError from "@pages/Products/Components/ProductFieldError.vue";
import ProductFormActions from "@pages/Products/Components/ProductFormActions.vue";
import { productFieldIds, useProductFormFeedback } from "@pages/Products/useProductFormFeedback";
import OptionsEditor from "@pages/Products/Edit/Components/OptionsEditor.vue";
import VariantsPanel from "@pages/Products/Edit/Components/VariantsPanel.vue";
import { variantKey } from "./variant-draft-types";
import type { PendingVariant } from "./variant-draft-types";

interface MediaItem {
  id: number;
  thumb_url: string;
  full_url: string;
}

interface ProductData {
  id: number;
  name: string;
  description: string | null;
  status: string;
  brand_id: number | null;
  measurement_unit_id: number | null;
  categories: { id: number; name: string }[];
  media: MediaItem[];
  variants: ProductVariantInline[];
  options: ProductOption[];
  has_variants: boolean;
}

defineOptions({ layout: AppLayout });
const props = defineProps<{
  product: ProductData;
  brands: Brand[];
  categories: Category[];
  measurementUnits: MeasurementUnit[];
  baseUnitChangeNeedsConversionReview: boolean;
  canAddProductOption: boolean;
}>();
const toast = useToast();
const { t } = useI18n();
const { serverErrors, clearServerErrors, trackFieldChanges, visibleErrors, applyServerErrors, clearValidationToast, reportInvalidFields } = useProductFormFeedback(productFieldIds);
const saving = ref(false);
const variantActionBusy = ref(false);
const pendingVariants = ref<PendingVariant[]>([]);
const pendingServerErrors = ref<Record<string, string[]>>({});
const variantError = ref("");
const mediaErrors = ref<string[]>([]);
const recoveryRequired = ref(false);
const refreshAvailable = ref(false);
const authorityLost = ref(false);
const recovering = ref(false);
const formErrors = ref<string[]>([]);
const recoveryNotice = ref("");
const recoveryNoticeElement = ref<HTMLElement | null>(null);
const uncertainValue = ref<{ optionId: number; entered: string; resolve: (found: boolean) => void } | null>(null);
const valueRefreshError = ref(false);
const editLocked = computed(() => !!uncertainValue.value || authorityLost.value);
configureYupLocale(t);

const brands = ref<Array<Pick<Brand, "id" | "name">>>([...props.brands]);
const categories = ref<Array<Pick<Category, "id" | "name">>>([...props.categories]);
const measurementUnits = ref<Array<Pick<MeasurementUnit, "id" | "name">>>([...props.measurementUnits]);
const showBrandEditor = ref(false);
const showCategoryEditor = ref(false);
const showMeasurementUnitEditor = ref(false);

// Product type selector
const productTypeOptions = computed(() => [
  { label: t("Simple"), value: false },
  { label: t("With variants"), value: true, disabled: !props.canAddProductOption && props.product.options.length === 0 },
]);
const conversionUnavailable = computed(() => !props.canAddProductOption && props.product.options.length === 0);

const hasVariants = ref(props.product.has_variants ?? false);

const variantSelectorDisabled = computed(() => {
  return (props.product.options?.length ?? 0) > 0 || !optionsLocked.value;
});

// Options state (server-driven for edit)
const localOptions = ref<Array<{ name: string; values: string[]; saved: boolean }>>([]);
const serverOptions = computed<ProductOption[]>(() => props.product.options ?? []);
const optionsLocked = ref(true);
const removingOptionValue = ref(false);

const onOptionsUpdate = (options: Array<{ name: string; values: string[]; saved: boolean }>) => {
  localOptions.value = options;
};

const onOptionsUnlocked = () => {
  // Variants panel will be disabled via optionsLocked state
};

// Product variants
const productVariants = computed<ProductVariantInline[]>(() => props.product.variants ?? []);
const pendingErrors = computed(() => {
  const result: Record<string, string[]> = {};
  const saved = new Set(productVariants.value.filter((variant) => variant.values?.length)
    .map((variant) => variantKey((variant.values ?? []).map((value) => value.id))));
  for (const entry of pendingVariants.value) {
    const errors = [...(pendingServerErrors.value[entry.key] ?? [])];
    const stale = entry.values.length !== serverOptions.value.length || entry.values.some((item) => {
      const option = serverOptions.value.find((candidate) => candidate.id === item.optionId);
      return !option || !option.values.some((value) => value.id === item.valueId);
    });
    if (stale) errors.push(t("Selection is no longer available. Choose again."));
    if (saved.has(entry.key)) errors.push(t("Already exists"));
    if (errors.length) result[entry.key] = [...new Set(errors)];
  }
  return result;
});
const removePending = (key: string) => {
  if (saving.value || recovering.value) return;
  pendingVariants.value = pendingVariants.value.filter((entry) => entry.key !== key);
  delete pendingServerErrors.value[key];
};
const togglePending = (ids: number[]) => {
  if (saving.value || recovering.value) return;
  const key = variantKey(ids);
  if (pendingVariants.value.some((entry) => entry.key === key)) {
    removePending(key);
    return;
  }
  if (ids.length !== serverOptions.value.length || productVariants.value.some((variant) =>
    variant.values?.length && variantKey(variant.values.map((value) => value.id)) === key)) return;
  const values = serverOptions.value.map((option, index) => {
    const value = option.values.find((item) => item.id === ids[index]);
    return value ? { optionId: option.id, valueId: value.id, optionLabel: option.name, valueLabel: value.value } : null;
  });
  if (values.some((value) => value === null)) return;
  pendingVariants.value.push({ key, values: values.filter((value) => value !== null) });
};

const showAuthorityError = () => {
  authorityLost.value = true;
  recoveryRequired.value = false;
  refreshAvailable.value = false;
  recoveryNotice.value = t("You cannot save this product under your current permissions or scope.");
  nextTick(() => recoveryNoticeElement.value?.focus());
};
const showUncertainError = () => {
  recoveryRequired.value = true;
  refreshAvailable.value = true;
  recoveryNotice.value = t("The save result is uncertain. Refresh the product data before deciding what to do. Your draft is preserved.");
  nextTick(() => recoveryNoticeElement.value?.focus());
};
const showUncertainValue = (optionId: number, entered: string, resolve: (found: boolean) => void) => {
  uncertainValue.value = { optionId, entered, resolve };
  valueRefreshError.value = false;
  recoveryNotice.value = t("We couldn't confirm whether “{value}” was saved. Refresh the values to check.", { value: entered });
  nextTick(() => recoveryNoticeElement.value?.focus());
};

const refreshValues = () => {
  const pending = uncertainValue.value;
  if (!pending || recovering.value || authorityLost.value) return;
  recovering.value = true;
  valueRefreshError.value = false;
  let found: boolean | undefined;
  // A full visit avoids treating retained partial props as a fresh list of values.
  router.visit(route("products.edit", props.product.id), {
    preserveState: true,
    preserveScroll: true,
    onBeforeUpdate: (page) => {
      if (page.component !== "Products/Edit/Index") return;
      const product = page.props.product as ProductData | undefined;
      const option = product?.id === props.product.id && Array.isArray(product.options)
        ? product.options.find(item => item.id === pending.optionId) : undefined;
      if (product && product.id !== props.product.id) return;
      if (!Array.isArray(option?.values) || !option.values.every(item => typeof item?.value === "string")) {
        // Keep the draft's option mounted when the response cannot establish absence.
        page.props.product = props.product;
        return;
      }
      found = option.values.some(item => item.value === pending.entered);
    },
    onSuccess: () => {
      if (found === undefined || uncertainValue.value !== pending || authorityLost.value) return;
      uncertainValue.value = null;
      recoveryNotice.value = found
        ? t("The value is already present in this option.")
        : t("The value was not found. You can save it again.");
    },
    onHttpException: (response) => {
      if (response.status === 403 || response.status === 404) showAuthorityError();
      return false;
    },
    onNetworkError: () => false,
    onFinish: () => {
      recovering.value = false;
      if (authorityLost.value) return;
      if (found !== undefined && !uncertainValue.value) pending.resolve(found);
      else if (uncertainValue.value === pending) {
        valueRefreshError.value = true;
        nextTick(() => recoveryNoticeElement.value?.focus());
      }
    },
  });
};

const refreshProduct = () => {
  if (saving.value || recovering.value || editLocked.value || removingOptionValue.value) return;
  recovering.value = true;
  let completed = false;
  router.visit(route("products.edit", props.product.id), {
    only: ["product", "canAddProductOption", "baseUnitChangeNeedsConversionReview"],
    preserveState: true,
    preserveScroll: true,
    onSuccess: () => {
      completed = true;
      recoveryRequired.value = false;
      refreshAvailable.value = false;
      recoveryNotice.value = t("Product data refreshed. Review your draft before saving.");
      nextTick(() => recoveryNoticeElement.value?.focus());
    },
    onHttpException: (response) => {
      completed = true;
      if (response.status === 403 || response.status === 404) showAuthorityError();
      else showUncertainError();
      return false;
    },
    onNetworkError: () => { completed = true; showUncertainError(); return false; },
    onFinish: () => { recovering.value = false; if (!completed) showUncertainError(); },
  });
};

// Extract existing media (excluding removed ones)
const existingMedia = computed(() => {
  return props.product.media.filter((m) => !removeMediaIds.value.includes(m.id));
});

// Media state
const pendingMedia = ref<MediaItem[]>([]);
const removeMediaIds = ref<number[]>([]);
const mediaProcessing = ref(false);

const onRemoveMediaIdsUpdate = (ids: number[]) => {
  removeMediaIds.value = ids;
};

const onMediaProcessingUpdate = (processing: boolean) => {
  mediaProcessing.value = processing;
};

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

const { handleSubmit, errors: clientErrors, defineField, isSubmitting, values, setErrors, submitCount } = useForm({
  validationSchema: schema,
  validateOnMount: false,
  initialValues: {
    name: props.product.name,
    description: props.product.description ?? "",
    status: props.product.status,
    brand_id: props.product.brand_id ?? undefined,
    measurement_unit_id: props.product.measurement_unit_id ?? undefined,
    categories_ids: props.product.categories?.map((c) => c.id) ?? [],
  },
});

const [name, nameAttrs] = defineField("name");
const [description, descriptionAttrs] = defineField("description");
const [status, statusAttrs] = defineField("status");
const [brandId, brandIdAttrs] = defineField("brand_id");
const [measurementUnitId, measurementUnitIdAttrs] = defineField("measurement_unit_id");
const [categoriesIds, categoriesIdsAttrs] = defineField("categories_ids");
trackFieldChanges(values, clientErrors, setErrors);
const errors = computed(() => visibleErrors(clientErrors.value));
const showConversionWarning = computed(() =>
  props.baseUnitChangeNeedsConversionReview &&
  typeof measurementUnitId.value === "number" &&
  measurementUnits.value.some((unit) => unit.id === measurementUnitId.value) &&
  measurementUnitId.value !== props.product.measurement_unit_id,
);
const unitDescribedBy = computed(() => [
  submitCount.value > 0 && errors.value.measurement_unit_id ? "unit-error" : "",
  showConversionWarning.value ? "unit-conversion-warning" : "",
].filter(Boolean).join(" ") || undefined);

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

// Submit
const onSubmit = handleSubmit((values) => {
  if (saving.value || removingOptionValue.value || variantActionBusy.value || recoveryRequired.value || editLocked.value || recovering.value) return;
  if (mediaProcessing.value) {
    toast.add({
      severity: "warn",
      summary: t("Warning"),
      detail: t("Please wait for media uploads to finish."),
      life: 3000,
    });

    return;
  }

  const payload = {
    ...values,
    pending_media_ids: pendingMedia.value.map((m) => m.id),
    remove_media_ids: removeMediaIds.value,
    has_variants: hasVariants.value,
    pending_variants: pendingVariants.value.map((entry) => ({ option_value_ids: entry.values.map((value) => value.valueId) })),
  };

  const submitted = pendingVariants.value.map((entry) => entry.key);
  let completed = false;
  let rejected = false;
  saving.value = true;
  clearValidationToast();
  formErrors.value = [];
  recoveryNotice.value = "";
  pendingServerErrors.value = {};
  refreshAvailable.value = false;
  variantError.value = "";
  mediaErrors.value = [];
  router.put(route("products.update", props.product.id), payload, {
    preserveState: true,
    preserveScroll: true,
    onSuccess: () => {
      completed = true;
      pendingVariants.value = pendingVariants.value.filter((entry) => !submitted.includes(entry.key));
      pendingMedia.value = [];
      removeMediaIds.value = [];
      toast.add({
        severity: "success",
        summary: t("Success"),
        detail: t("Product updated successfully"),
        life: 3000,
      });
    },
    onError: (errs) => {
      completed = true;
      refreshAvailable.value = true;
      rejected = true;
      const otherErrors = applyServerErrors(errs);
      for (const [field, error] of otherErrors) {
        const match = /^pending_variants\.(\d+)(?:\.option_value_ids(?:\.(\d+))?)?$/.exec(field);
        if (match && submitted[Number(match[1])]) {
          const key = submitted[Number(match[1])];
          const valueIndex = match[2] === undefined ? undefined : Number(match[2]);
          const label = valueIndex === undefined ? undefined : pendingVariants.value.find((item) => item.key === key)?.values[valueIndex]?.optionLabel;
          (pendingServerErrors.value[key] ??= []).push(label ? `${label}: ${error}` : error);
        } else if (field === "pending_variants") variantError.value = error;
        else if (/^(pending_media_ids|remove_media_ids)(\.|$)/.test(field)) mediaErrors.value.push(error);
        else formErrors.value.push(error);
      }
      if (!Object.keys(errs).length) formErrors.value = [t("An unexpected error occurred.")];
    },
    onHttpException: (response) => {
      completed = true;
      if (response.status === 403 || response.status === 404) showAuthorityError();
      else showUncertainError();
      return false;
    },
    onNetworkError: () => { completed = true; showUncertainError(); return false; },
    onFinish: () => {
      saving.value = false;
      if (!completed) showUncertainError();
      if (rejected) reportInvalidFields(serverErrors);
      else clearServerErrors();
    },
  });
}, ({ errors: invalidErrors }) => {
  formErrors.value = [];
  if (!recoveryRequired.value && !authorityLost.value) recoveryNotice.value = "";
  reportInvalidFields(visibleErrors(invalidErrors));
});
</script>

<template>
  <div class="admin-form-page mx-auto flex w-full max-w-6xl flex-1 flex-col">
    <AdminPageHeader :title="t('Edit Product')" class="mb-3 [html:not(.app-dark)_&_.compact-list]:[--p-button-outlined-secondary-color:var(--p-surface-600)]" />

    <div v-if="formErrors.length" role="alert" class="mb-4 text-sm text-red-700 dark:text-red-300">
      <p v-for="(error, index) in formErrors" :key="index">{{ error }}</p>
    </div>
    <div v-if="recoveryNotice || (refreshAvailable && !authorityLost)" class="mb-4">
      <p v-if="recoveryNotice" ref="recoveryNoticeElement" role="alert" tabindex="-1" class="mb-2 wrap-anywhere">{{ recoveryNotice }}</p>
      <template v-if="uncertainValue && !authorityLost">
        <p v-if="valueRefreshError" role="alert" class="mb-2">{{ t("Could not refresh values. Try again.") }}</p>
        <Button :label="t('Refresh values')" severity="secondary" outlined class="!text-surface-700 dark:!text-surface-200" :loading="recovering" :disabled="recovering" @click="refreshValues" />
        <span v-if="recovering" role="status" class="ml-2">{{ t("Refreshing values…") }}</span>
      </template>
      <Button v-else-if="refreshAvailable && !authorityLost" :label="t('Refresh product data')" severity="secondary" outlined :loading="recovering" :disabled="removingOptionValue" @click="refreshProduct" />
    </div>
    <div class="flex flex-col gap-4" :inert="editLocked">
        <Card class="border border-surface-200 dark:border-surface-700" :inert="saving || removingOptionValue">
          <template #title>{{ t("Identification") }}</template>
          <template #content>
            <div class="flex flex-col gap-4">
              <p class="m-0 text-sm text-surface-600 dark:text-surface-300">{{ t("Fields marked * are required.") }}</p>
            <div class="flex flex-col gap-2">
              <label for="name">
                {{ t("Name") }}
                <span aria-hidden="true" class="text-red-700 dark:text-red-300">*</span>
              </label>
              <InputText
                id="name"
                v-model="name"
                v-bind="nameAttrs"
                autocomplete="off"
                required
                :aria-describedby="submitCount > 0 && errors.name ? 'name-error' : undefined"
                :invalid="submitCount > 0 && !!errors.name"
                :aria-invalid="submitCount > 0 && errors.name ? 'true' : undefined"
              />
              <ProductFieldError v-if="submitCount > 0 && errors.name" id="name-error" :message="errors.name" />
            </div>
            <div class="flex flex-col gap-2">
              <label for="description">{{ t("Description") }}</label>
              <Textarea
                id="description"
                v-model="description"
                v-bind="descriptionAttrs"
                rows="2"
                :auto-resize="true"
                :aria-describedby="submitCount > 0 && errors.description ? 'description-error' : undefined"
                :invalid="submitCount > 0 && !!errors.description"
                :aria-invalid="submitCount > 0 && errors.description ? 'true' : undefined"
                @input="onDescriptionInput"
              />
              <div class="flex justify-end">
                <small class="text-surface-500 dark:text-surface-400">{{ descriptionCharCount }} / 350</small>
              </div>
              <ProductFieldError v-if="submitCount > 0 && errors.description" id="description-error" :message="errors.description" />
            </div>
            <div class="grid grid-cols-1 gap-4 md:grid-cols-2 2xl:grid-cols-3">
            <div class="flex min-w-0 flex-col gap-2">
              <div class="flex items-center justify-between">
                <label for="categories">
                  {{ t("Categories") }}
                  <span aria-hidden="true" class="text-red-700 dark:text-red-300">*</span>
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
                :pt="{ pcChip: { root: { class: '!bg-surface-200 !text-surface-900 dark:!bg-surface-700 dark:!text-surface-50' } }, hiddenInput: { 'aria-required': 'true', 'aria-describedby': submitCount > 0 && errors.categories_ids ? 'categories-error' : undefined } }"
                :invalid="submitCount > 0 && !!errors.categories_ids"
              />
              <ProductFieldError v-if="submitCount > 0 && errors.categories_ids" id="categories-error" :message="errors.categories_ids" />
            </div>
            <div class="flex min-w-0 flex-col gap-2">
              <div class="flex items-center justify-between">
                <label id="brand-label">{{ t("Brand") }} <span aria-hidden="true" class="text-red-700 dark:text-red-300">*</span></label>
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
                aria-labelledby="brand-label"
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
              <ProductFieldError v-if="submitCount > 0 && errors.brand_id" id="brand-error" :message="errors.brand_id" />
            </div>
            <div class="flex min-w-0 flex-col gap-2">
              <div class="flex items-center justify-between">
                <label id="measurement-unit-label">{{ t("Measurement Unit") }} <span aria-hidden="true" class="text-red-700 dark:text-red-300">*</span></label>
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
                aria-labelledby="measurement-unit-label"
                v-model="measurementUnitId"
                v-bind="measurementUnitIdAttrs"
                show-clear
                :options="measurementUnits"
                option-label="name"
                option-value="id"
                :pt="{ label: { 'aria-describedby': unitDescribedBy, 'aria-required': 'true' } }"
                :invalid="submitCount > 0 && !!errors.measurement_unit_id"
              />
              <ProductFieldError v-if="submitCount > 0 && errors.measurement_unit_id" id="unit-error" :message="errors.measurement_unit_id" />
              <div id="unit-conversion-warning" role="status" aria-live="polite" class="text-sm text-surface-700 dark:text-surface-200">
                <span v-if="showConversionWarning">{{ t("Review existing conversions after changing the base unit. Conversion factors will not change automatically.") }}</span>
              </div>
            </div>
            </div>
            </div>
            <section class="mt-6 border-t border-surface-200 pt-4 dark:border-surface-700" aria-labelledby="configuration-heading">
              <h2 id="configuration-heading" class="mb-4 mt-0 text-base font-semibold">{{ t("Configuration") }}</h2>
              <div class="grid grid-cols-1 gap-4 md:grid-cols-2 2xl:grid-cols-3">
                <div class="flex min-w-0 flex-col gap-2">
                  <label id="product-type-label">{{ t("Product Type") }}</label>
                  <SelectButton
                    v-model="hasVariants"
                    :options="productTypeOptions"
                    :allow-empty="false"
                    :disabled="variantSelectorDisabled || saving"
                    option-label="label"
                    option-value="value"
                    option-disabled="disabled"
                    aria-labelledby="product-type-label"
                    :aria-describedby="conversionUnavailable ? 'product-type-eligibility' : undefined"
                    fluid
                    :pt="{ pcToggleButton: { root: { class: 'min-w-0 flex-1 [html:not(.app-dark)_&]:[--p-togglebutton-color:var(--p-surface-600)]' }, label: { class: 'whitespace-normal break-words text-center' } } }"
                  />
                  <small v-if="variantSelectorDisabled" class="text-surface-500 dark:text-surface-400">
                    {{ t("Delete all options to switch back to simple product") }}
                  </small>
                  <small v-if="conversionUnavailable" id="product-type-eligibility" class="text-surface-700 dark:text-surface-200">
                    {{ t("Variants cannot be added when the product has existing operations, additional units, or supplier offers.") }}
                  </small>
                </div>
                <div class="flex min-w-0 flex-col gap-2">
                  <label id="status-label">{{ t("Status") }} <span aria-hidden="true" class="text-red-700 dark:text-red-300">*</span></label>
                  <Select
                    input-id="status"
                    aria-labelledby="status-label"
                    v-model="status"
                    v-bind="statusAttrs"
                    :options="[
                      { name: t('Active'), value: 'active' },
                      { name: t('Inactive'), value: 'inactive' },
                      { name: t('Archived'), value: 'archived' },
                    ]"
                    option-label="name"
                    option-value="value"
                    :invalid="!!errors.status"
                    :pt="{ label: { 'aria-required': 'true', 'aria-describedby': errors.status ? 'status-error' : undefined } }"
                  />
                  <ProductFieldError v-if="errors.status" id="status-error" :message="errors.status" />
                </div>
              </div>
            </section>
          </template>
        </Card>
        <Card v-if="hasVariants" class="border border-surface-200 dark:border-surface-700" :inert="isSubmitting || saving || recovering || authorityLost || recoveryRequired">
          <template #title>{{ t("Options") }}</template>
          <template #content>
            <OptionsEditor
              v-model="localOptions"
              v-model:locked="optionsLocked"
              :product-id="props.product.id"
              :server-options="serverOptions"
              :variants="productVariants"
              v-model:removing-value="removingOptionValue"
              :can-add-option="canAddProductOption"
              @update:model-value="onOptionsUpdate"
              @options-unlocked="onOptionsUnlocked"
              @value-saving="recoveryNotice = ''"
              @value-uncertain="showUncertainValue"
              @authority-lost="showAuthorityError"
            />
          </template>
        </Card>
        <VariantsPanel
          id="variants-section"
          :product-id="props.product.id"
          :variants="productVariants"
          :options="serverOptions"
          :pending="pendingVariants"
          :pending-errors="pendingErrors"
          :disabled="!optionsLocked"
          :mutation-disabled="saving || recovering || editLocked || recoveryRequired || removingOptionValue"
           :configure-disabled="saving || recovering || authorityLost || recoveryRequired || variantActionBusy || removingOptionValue"
          class="border border-surface-200 dark:border-surface-700"
          @toggle="togglePending"
          @remove="removePending"
          @busy="variantActionBusy = $event"
        />
        <p v-if="variantError" role="alert" class="text-red-700 dark:text-red-300">{{ variantError }}</p>
        <Card class="border border-surface-200 dark:border-surface-700" :inert="saving || recovering || authorityLost || recoveryRequired || removingOptionValue">
          <template #title><h2 id="images-heading" class="m-0 text-base font-semibold">{{ t("Images") }}</h2></template>
          <template #content>
            <section aria-labelledby="images-heading">
              <p v-for="(error, index) in mediaErrors" :key="index" role="alert" class="text-red-700 dark:text-red-300">{{ error }}</p>
              <ProductImages
                v-model:pending-media="pendingMedia"
                :existing-media="existingMedia"
                :remove-media-ids="removeMediaIds"
                compact-empty
                @update:remove-media-ids="onRemoveMediaIdsUpdate"
                @update:processing="onMediaProcessingUpdate"
              />
            </section>
          </template>
        </Card>
    </div>
    <div class="mt-auto">
      <ProductFormActions
        :saving="saving"
        :loading="saving || isSubmitting"
        :disabled="mediaProcessing || isSubmitting || saving || removingOptionValue || variantActionBusy || recoveryRequired || editLocked || recovering"
        @save="onSubmit"
      />
    </div>
    <CreateBrandDialog v-model:show-modal="showBrandEditor" @created="onBrandCreated" />
    <CreateCategoryDialog v-model:show-modal="showCategoryEditor" @created="onCategoryCreated" />
    <CreateMeasurementUnitDialog v-model:show-modal="showMeasurementUnitEditor" @created="onMeasurementUnitCreated" />
  </div>
</template>
