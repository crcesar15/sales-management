<script setup lang="ts">
import { goBack } from "@composables/goBack";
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
import CreateBrandDialog from "@pages/Products/Components/CreateBrandDialog.vue";
import CreateCategoryDialog from "@pages/Products/Components/CreateCategoryDialog.vue";
import CreateMeasurementUnitDialog from "@pages/Products/Components/CreateMeasurementUnitDialog.vue";
import ProductImages from "@pages/Products/Components/ProductImages.vue";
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
const { te } = useI18n();
const message = (value: string) => te(value) ? t(value) : value;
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
const serverSummary = ref<string[]>([]);
const clientSummary = ref(false);
const errorSummary = ref<HTMLElement | null>(null);
const editorRoot = ref<HTMLElement | null>(null);
const summaryFields = [
  { field: "name", id: "name", label: "Name" },
  { field: "description", id: "description", label: "Description" },
  { field: "categories_ids", id: "categories", label: "Categories" },
  { field: "brand_id", id: "brand", label: "Brand" },
  { field: "measurement_unit_id", id: "measurement-unit", label: "Measurement Unit" },
  { field: "status", id: "status", label: "Status" },
] as const;
const back = () => {
  if (document.referrer && new URL(document.referrer).origin === window.location.origin && window.history.length > 1) goBack();
  else router.visit(route("products"));
};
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
  serverSummary.value = [t("You cannot save this product under your current permissions or scope.")];
  nextTick(() => errorSummary.value?.focus());
};
const showUncertainError = () => {
  recoveryRequired.value = true;
  refreshAvailable.value = true;
  serverSummary.value = [t("The save result is uncertain. Refresh the product data before deciding what to do. Your draft is preserved.")];
  nextTick(() => errorSummary.value?.focus());
};
const refreshProduct = () => {
  if (saving.value || recovering.value || authorityLost.value) return;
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
      serverSummary.value = [t("Product data refreshed. Review your draft before saving.")];
      nextTick(() => errorSummary.value?.focus());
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

const { handleSubmit, errors, defineField, isSubmitting, setErrors, submitCount } = useForm({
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
const focusField = (id: string) => {
  const element = document.getElementById(id);
  if (!element || !editorRoot.value?.contains(element)) return;
  const control = element.matches("input:not([type=hidden]), textarea, [role=combobox], button")
    ? element
    : element.querySelector<HTMLElement>("[role=combobox], input:not([type=hidden]), textarea, button");
  (control ?? element).focus();
};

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
  if (saving.value || removingOptionValue.value || variantActionBusy.value || recoveryRequired.value || authorityLost.value || recovering.value) return;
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
  saving.value = true;
  clientSummary.value = false;
  serverSummary.value = [];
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
      setErrors(errs);
      for (const [field, error] of Object.entries(errs)) {
        const match = /^pending_variants\.(\d+)(?:\.option_value_ids(?:\.(\d+))?)?$/.exec(field);
        if (match && submitted[Number(match[1])]) {
          const key = submitted[Number(match[1])];
          const valueIndex = match[2] === undefined ? undefined : Number(match[2]);
          const label = valueIndex === undefined ? undefined : pendingVariants.value.find((item) => item.key === key)?.values[valueIndex]?.optionLabel;
          (pendingServerErrors.value[key] ??= []).push(label ? `${label}: ${message(error)}` : message(error));
        } else if (field === "pending_variants") variantError.value = message(error);
        if (/^(pending_media_ids|remove_media_ids)(\.|$)/.test(field)) mediaErrors.value.push(message(error));
      }
      serverSummary.value = Object.values(errs).map(message);
      nextTick(() => errorSummary.value?.focus());
      toast.add({
        severity: "error",
        summary: t("Error"),
        detail: message(Object.values(errs)[0] ?? "An error occurred"),
        life: 3000,
      });
    },
    onHttpException: (response) => {
      completed = true;
      if (response.status === 403 || response.status === 404) showAuthorityError();
      else showUncertainError();
      return false;
    },
    onNetworkError: () => { completed = true; showUncertainError(); return false; },
    onFinish: () => { saving.value = false; if (!completed) showUncertainError(); },
  });
}, ({ errors: invalidErrors }) => {
  serverSummary.value = [];
  const fields = summaryFields.filter((item) => !!invalidErrors[item.field]);
  clientSummary.value = fields.length > 1;
  nextTick(() => {
    if (clientSummary.value || !fields.length) errorSummary.value?.focus();
    else focusField(fields[0].id);
  });
});
</script>

<template>
  <div ref="editorRoot" class="mx-auto w-full max-w-6xl">
    <div class="flex justify-between mb-3">
      <div class="flex">
        <Button icon="fa fa-arrow-left" text severity="secondary" class="mr-2" :aria-label="t('Back')" @click="back" />
        <h4 class="text-2xl font-bold flex items-center m-0">
          {{ t("Edit Product") }}
        </h4>
      </div>
    </div>

    <div v-if="serverSummary.length || clientSummary" ref="errorSummary" tabindex="-1" role="alert" class="mb-4">
      <p>{{ t("Please review the errors in the form") }}</p>
      <ul><li v-for="(error, index) in serverSummary" :key="index">{{ error }}</li></ul>
      <ul>
        <template v-for="item in summaryFields" :key="item.field">
          <li v-if="errors[item.field]"><a :href="`#${item.id}`" @click.prevent="focusField(item.id)">{{ t(item.label) }}: {{ message(errors[item.field]!) }}</a></li>
        </template>
        <li v-if="variantError || Object.keys(pendingServerErrors).length"><a href="#variants-section">{{ t("Variants") }}</a></li>
        <li v-if="mediaErrors.length"><a href="#images-heading">{{ t("Images") }}</a></li>
      </ul>
      <Button v-if="refreshAvailable && !authorityLost" :label="t('Refresh product data')" severity="secondary" outlined :loading="recovering" @click="refreshProduct" />
    </div>
    <div class="flex flex-col gap-4">
        <Card class="border border-surface-200 dark:border-surface-700" :inert="saving">
          <template #title>{{ t("Identification") }}</template>
          <template #content>
            <div class="flex flex-col gap-4">
            <div class="flex flex-col gap-2">
              <label for="name">
                {{ t("Name") }}
                <span class="text-red-400">*</span>
              </label>
              <InputText
                id="name"
                v-model="name"
                v-bind="nameAttrs"
                autocomplete="off"
                required
                :aria-describedby="errors.name ? 'name-error' : undefined"
                :class="{ 'p-invalid': submitCount > 0 && !!errors.name }"
              />
              <small id="name-error" v-if="submitCount > 0 && errors.name" class="text-red-400 dark:text-red-300">
                {{ message(errors.name) }}
              </small>
            </div>
            <div class="flex flex-col gap-2">
              <label for="description">{{ t("Description") }}</label>
              <Textarea
                id="description"
                v-model="description"
                v-bind="descriptionAttrs"
                rows="2"
                :auto-resize="true"
                :aria-describedby="errors.description ? 'description-error' : undefined"
                :class="{ 'p-invalid': submitCount > 0 && !!errors.description }"
                @input="onDescriptionInput"
              />
              <div class="flex justify-end">
                <small class="text-surface-500 dark:text-surface-400">{{ descriptionCharCount }} / 350</small>
              </div>
              <small id="description-error" v-if="submitCount > 0 && errors.description" class="text-red-400 dark:text-red-300">
                {{ message(errors.description) }}
              </small>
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
                aria-required="true"
                :pt="{ label: { 'aria-describedby': unitDescribedBy, 'aria-required': 'true' } }"
                :invalid="submitCount > 0 && !!errors.measurement_unit_id"
              />
              <small id="unit-error" v-if="submitCount > 0 && errors.measurement_unit_id" class="text-red-400 dark:text-red-300">{{ message(errors.measurement_unit_id) }}</small>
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
                    :pt="{ pcToggleButton: { root: { class: 'min-w-0 flex-1' }, label: { class: 'whitespace-normal break-words text-center' } } }"
                  />
                  <small v-if="variantSelectorDisabled" class="text-surface-500 dark:text-surface-400">
                    {{ t("Delete all options to switch back to simple product") }}
                  </small>
                  <small v-if="conversionUnavailable" id="product-type-eligibility" class="text-surface-700 dark:text-surface-200">
                    {{ t("Variants cannot be added when the product has existing operations, additional units, or supplier offers.") }}
                  </small>
                </div>
                <div class="flex min-w-0 flex-col gap-2">
                  <label for="status">{{ t("Status") }}</label>
                  <Select
                     id="status"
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
                     :aria-describedby="errors.status ? 'status-error' : undefined"
                   />
                  <small v-if="errors.status" id="status-error" class="text-red-400 dark:text-red-300">{{ message(errors.status) }}</small>
                </div>
              </div>
            </section>
          </template>
        </Card>
        <Card v-if="hasVariants" class="border border-surface-200 dark:border-surface-700" :inert="saving || recovering || authorityLost || recoveryRequired">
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
          :mutation-disabled="saving || recovering || authorityLost || recoveryRequired"
          class="border border-surface-200 dark:border-surface-700"
          @toggle="togglePending"
          @remove="removePending"
          @busy="variantActionBusy = $event"
        />
        <p v-if="variantError" role="alert" class="text-red-700 dark:text-red-300">{{ variantError }}</p>
        <Card class="border border-surface-200 dark:border-surface-700" :inert="saving || recovering || authorityLost || recoveryRequired">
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
    <div class="mt-4 flex border-t border-surface-200 pt-4 dark:border-surface-700">
      <Button icon="fa fa-save" :label="saving ? t('Saving…') : t('Save')" class="edit-save-button uppercase" raised :loading="saving || isSubmitting" :disabled="mediaProcessing || saving || removingOptionValue || variantActionBusy || recoveryRequired || authorityLost || recovering" @click="onSubmit()" />
    </div>
    <CreateBrandDialog v-model:show-modal="showBrandEditor" @created="onBrandCreated" />
    <CreateCategoryDialog v-model:show-modal="showCategoryEditor" @created="onCategoryCreated" />
    <CreateMeasurementUnitDialog v-model:show-modal="showMeasurementUnitEditor" @created="onMeasurementUnitCreated" />
  </div>
</template>

<style scoped>
.edit-save-button {
  width: 100%;
}

@media (min-width: 768px) and (orientation: portrait) {
  .edit-save-button {
    width: 50%;
  }
}

@media (min-width: 900px) and (min-height: 500px) and (orientation: landscape), (min-width: 1280px) {
  .edit-save-button {
    width: 33%;
  }
}
</style>
