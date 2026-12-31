<script setup lang="ts">
import {
  AutoComplete,
  Button,
  Checkbox,
  Column,
  ConfirmDialog,
  DataTable,
  Dialog,
  InputNumber,
  Message,
  Select,
  Tab,
  TabList,
  TabPanel,
  TabPanels,
  Tabs,
  Tag,
  useConfirm,
  useToast,
} from "primevue";

import { router, useForm } from "@inertiajs/vue3";
import { useI18n } from "vue-i18n";
import { ref, computed, watch } from "vue";
import { route } from "ziggy-js";
import { toTypedSchema } from "@vee-validate/yup";
import { useForm as useVeeForm } from "vee-validate";
import { number, object, string } from "yup";
import type { AutoCompleteOptionSelectEvent } from "primevue/autocomplete";
import type { InventoryVariantDetail, InventoryProductDetail, VariantUnitResource } from "@/Types/inventory-variant-types";
import { useInventoryAmount } from "@pages/Inventory/Components/useInventoryAmount";
import { usePricingPreview } from "@composables/usePricingPreview";
import type { MeasurementUnitResponse } from "@/Types/measurement-unit-types";
import { retainVariantFieldErrors, useVariantValidationFeedback } from "./useVariantValidationFeedback";

const props = defineProps<{
  product: InventoryProductDetail;
  variant: InventoryVariantDetail;
  measurementUnits: Pick<MeasurementUnitResponse, "id" | "name" | "abbreviation">[];
  siblingCount: number;
}>();
const toast = useToast();
const confirm = useConfirm();
const { t } = useI18n();
const { report, translate } = useVariantValidationFeedback();
const { money, currencyCode: currency } = useInventoryAmount();

const activeTab = ref<"sale" | "purchase">("sale");
const dialogVisible = ref(false);
const editing = ref<VariantUnitResource | null>(null);
const replicateToSiblings = ref(false);
const isEditing = computed(() => editing.value !== null);

const saleUnits = computed(() => props.variant.sale_units ?? []);
const purchaseUnits = computed(() => props.variant.purchase_units ?? []);
const currentType = computed(() => activeTab.value);

const baseUnitName = computed(() => props.product.measurement_unit?.name ?? t("Unit"));
const baseUnitAbbr = computed(() => props.product.measurement_unit?.abbreviation ?? baseUnitName.value);

type MeasurementUnitSuggestion = Pick<MeasurementUnitResponse, "id" | "name" | "abbreviation">;

const allMeasurementUnits = computed(() => props.measurementUnits);
const filteredUnits = ref<MeasurementUnitSuggestion[]>([]);

const searchUnits = (event: { query: string }) => {
  const query = event.query.trim().toLowerCase();
  filteredUnits.value = query
    ? allMeasurementUnits.value.filter((u) => u.name.toLowerCase().includes(query) || u.abbreviation.toLowerCase().includes(query))
    : allMeasurementUnits.value;
};

const selectMeasurementUnit = (event: AutoCompleteOptionSelectEvent) => {
  nameField.value = (event.value as MeasurementUnitSuggestion).name;
};

interface BaseUnitRow {
  id: number;
  isBase: true;
  name: string;
  conversion_factor: number;
  price: string | null;
  status: string;
  type: "sale" | "purchase";
}

type VariantUnitRow = VariantUnitResource & { isBase?: false };

const saleUnitsWithBase = computed<Array<BaseUnitRow | VariantUnitRow>>(() => {
  const base: BaseUnitRow = {
    id: 0,
    isBase: true,
    name: `${baseUnitName.value} (${t("Base").toLowerCase()})`,
    conversion_factor: 1,
    price: String(props.variant.price),
    status: "base",
    type: "sale",
  };
  return [base, ...saleUnits.value];
});

const purchaseUnitsWithBase = computed<Array<BaseUnitRow | VariantUnitRow>>(() => {
  const base: BaseUnitRow = {
    id: 0,
    isBase: true,
    name: `${baseUnitName.value} (${t("Base").toLowerCase()})`,
    conversion_factor: 1,
    price: null,
    status: "base",
    type: "purchase",
  };
  return [base, ...purchaseUnits.value];
});

const statusOptions = computed(() => [
  { name: t("Active"), value: "active" },
  { name: t("Inactive"), value: "inactive" },
]);

const statusLabel = (s: string) => (s === "active" ? t("Active") : t("Inactive"));

const conversionDisplay = (unit: { name: string; conversion_factor: number; isBase?: boolean }): string => {
  if (unit.conversion_factor === 1 && unit.isBase) {
    return baseUnitName.value;
  }
  return `1 ${unit.name} = ${unit.conversion_factor} ${baseUnitAbbr.value}`;
};

// VeeValidate + Yup schema for the create/edit dialog.
const schema = toTypedSchema(
  object({
    type: string().required().oneOf(["sale", "purchase"]),
    name: string().required().max(100),
    conversion_factor: number().required().integer().min(1),
    price: number()
      .nullable()
      .min(0)
      .when("type", {
        is: "sale",
        then: (s) => s.required(),
      }),
    status: string().required().oneOf(["active", "inactive"]),
    sort_order: number().nullable().integer().min(0),
  }),
);

const { handleSubmit, errors: clientErrors, defineField, setErrors, resetForm, validateField, submitCount, values } = useVeeForm({
  validationSchema: schema,
  validateOnMount: false,
  initialValues: {
    type: "sale",
    name: "",
    conversion_factor: 1,
    price: null,
    status: "active",
    sort_order: 0,
  },
});
const { errors, rememberServerErrors, clearServerErrors } = retainVariantFieldErrors(clientErrors, () => ({ ...values }), setErrors);

// Hidden type field is tracked separately (not user-editable inside the dialog).
const formType = ref<"sale" | "purchase">("sale");
const setFormType = (value: "sale" | "purchase") => {
  formType.value = value;
};

const [nameField, nameAttrs] = defineField("name");
const [conversionField, conversionAttrs] = defineField("conversion_factor");
const [priceField, priceAttrs] = defineField("price");
const [statusField, statusAttrs] = defineField("status");
const [sortOrderField, sortOrderAttrs] = defineField("sort_order");

const saleUnitsCount = computed(() => saleUnits.value.length);
const purchaseUnitsCount = computed(() => purchaseUnits.value.length);

const {
  results: pricingResults,
  loading: pricingLoading,
  failed: pricingFailed,
} = usePricingPreview(() =>
  !dialogVisible.value ||
  formType.value !== "sale" ||
  props.variant.pricing?.replacement_cost == null ||
  !conversionField.value ||
  conversionField.value < 1
    ? []
    : [
        {
          product_variant_id: props.variant.id,
          price: props.variant.pricing.replacement_cost,
          selling_price: priceField.value ?? 0,
          sale_factor: conversionField.value,
        },
      ],
);
const suggestedPrice = computed(() => pricingResults.value[0]?.suggested_price ?? null);

const openCreate = () => {
  editing.value = null;
  replicateToSiblings.value = false;
  setFormType(currentType.value);
  clearServerErrors();
  resetForm({
    values: {
      type: currentType.value,
      name: "",
      conversion_factor: 1,
      price: currentType.value === "sale" ? 0 : null,
      status: "active",
      sort_order: 0,
    },
  });
  filteredUnits.value = [];
  dialogVisible.value = true;
};

const openEdit = (unit: VariantUnitResource) => {
  editing.value = unit;
  replicateToSiblings.value = false;
  setFormType(unit.type);
  clearServerErrors();
  resetForm({
    values: {
      type: unit.type,
      name: unit.name,
      conversion_factor: unit.conversion_factor,
      price: unit.price,
      status: unit.status,
      sort_order: unit.sort_order,
    },
  });
  filteredUnits.value = [];
  dialogVisible.value = true;
};

const applySuggestedPrice = () => {
  if (suggestedPrice.value !== null) {
    priceField.value = suggestedPrice.value;
  }
};

const deleteForm = useForm({});

const feedbackFields = {
  name: "unit-name", conversion_factor: "unit-conversion", price: "unit-price",
  status: "unit-status", sort_order: "unit-sort-order",
} as const;
function reportErrors(errors: Record<string, string | undefined>) {
  const ids = Object.entries(feedbackFields).map(([field, id]) => errors[field] ? id : null);
  const other = Object.entries(errors).find(([field, message]) => message && !(field in feedbackFields))?.[1];
  report(ids, other);
}

const onSubmit = handleSubmit((values) => {
  const payload = {
    reference_id: props.variant.pricing?.reference_id,
    type: formType.value,
    name: values.name,
    conversion_factor: values.conversion_factor,
    price: formType.value === "purchase" ? null : values.price,
    status: values.status,
    sort_order: values.sort_order ?? 0,
    replicate_to_siblings: replicateToSiblings.value,
  };

  const onSuccess = () => {
    dialogVisible.value = false;
    toast.add({ severity: "success", summary: t("Success"), detail: isEditing.value ? t("Unit updated") : t("Unit created"), life: 3000 });
    router.reload({ only: ["variant"] });
  };

  const onError = (errs: Record<string, string>) => {
    rememberServerErrors(errs);
    reportErrors(errs);
  };

  if (isEditing.value) {
    const unit = editing.value;

    if (!unit) return;

    router.put(route("variant.units.update", [props.product.id, props.variant.id, unit.id]), payload, {
      onSuccess,
      onError,
    });
    return;
  }

  router.post(route("variant.units.store", [props.product.id, props.variant.id]), payload, {
    onSuccess,
    onError,
  });
}, ({ errors: invalidErrors }) => reportErrors({ ...invalidErrors, ...errors.value }));

const onDelete = (unit: VariantUnitResource) => {
  confirm.require({
    message: t("Are you sure you want to delete this unit?"),
    header: t("Confirm"),
    icon: "fa fa-triangle-exclamation",
    acceptLabel: t("Delete"),
    rejectLabel: t("Cancel"),
    rejectClass: "p-button-secondary",
    accept: () => {
      deleteForm.delete(route("variant.units.destroy", [props.product.id, props.variant.id, unit.id]), {
        onSuccess: () => {
          toast.add({ severity: "success", summary: t("Success"), detail: t("Unit deleted"), life: 3000 });
          router.reload({ only: ["variant"] });
        },
        onError: (errs) => {
          toast.add({ severity: "error", summary: t("Error"), detail: t(Object.values(errs)[0] ?? "An unexpected error occurred."), life: 3000 });
        },
      });
    },
  });
};

watch(activeTab, () => {
  dialogVisible.value = false;
});

// Re-validate price when type toggles (sale requires price, purchase doesn't).
watch(formType, () => {
  if (submitCount.value > 0) {
    validateField("price");
  }
});
</script>

<template>
  <div class="@container flex min-w-0 flex-col gap-4 wrap-anywhere">
    <ConfirmDialog />

    <Tabs v-model:value="activeTab">
      <TabList
        :pt="{
          tabList: { class: 'flex-wrap gap-1' },
          activeBar: { class: 'hidden' },
        }"
      >
        <Tab value="sale">
          <div class="flex items-center gap-2">
            <span>{{ t("Sale Units") }}</span>
            <Tag :value="saleUnitsCount" severity="secondary" rounded />
          </div>
        </Tab>
        <Tab value="purchase">
          <div class="flex items-center gap-2">
            <span>{{ t("Purchase Units") }}</span>
            <Tag :value="purchaseUnitsCount" severity="secondary" rounded />
          </div>
        </Tab>
      </TabList>
      <TabPanels
        :pt="{
          root: {
            class: ['!m-0 !p-0'],
          },
        }"
      >
        <!-- Sale Units Tab -->
        <TabPanel value="sale">
          <div class="hidden @3xl:block">
            <DataTable :value="saleUnitsWithBase">
              <Column :header="t('Name')">
                <template #body="{ data: unit }">
                  <span :class="{ 'italic text-surface-600 dark:text-surface-300': unit.isBase }">
                    {{ unit.name }}
                  </span>
                </template>
              </Column>
              <Column :header="t('Conversion Factor')">
                <template #body="{ data: unit }">
                  {{ conversionDisplay(unit) }}
                </template>
              </Column>
              <Column :header="t('Price')" :pt="{ columnHeaderContent: { class: 'justify-end' } }">
                <template #body="{ data: unit }">
                  <span class="block text-right tabular-nums">{{ money(unit.price) }}</span>
                </template>
              </Column>
              <Column :header="t('Status')">
                <template #body="{ data: unit }">
                  <Tag v-if="unit.isBase" :value="t('Base')" severity="info" />
                  <Tag v-else :value="statusLabel(unit.status)" :severity="unit.status === 'active' ? 'success' : 'warn'" />
                </template>
              </Column>
              <Column :header="t('Actions')" style="width: 8rem">
                <template #body="{ data: unit }">
                  <template v-if="!unit.isBase">
                    <div class="flex gap-1">
                      <Button
                        v-can="'product.manage'"
                        icon="fa fa-pen"
                        text
                        rounded
                        :aria-label="t('Edit unit: {name}', { name: unit.name })"
                        v-tooltip.top="t('Edit')"
                        @click="openEdit(unit as VariantUnitResource)"
                      />
                      <Button
                        v-can="'product.manage'"
                        icon="fa fa-trash"
                        text
                        rounded
                        severity="danger"
                        class="unit-delete !min-h-11 !min-w-11"
                        :aria-label="t('Delete unit: {name}', { name: unit.name })"
                        v-tooltip.top="t('Delete')"
                        @click="onDelete(unit as VariantUnitResource)"
                      />
                    </div>
                  </template>
                  <span v-else class="text-surface-300 dark:text-surface-600">&mdash;</span>
                </template>
              </Column>
              <template #empty>
                <div class="text-center py-8">
                  <i class="fa fa-box-open text-3xl text-surface-300 dark:text-surface-600 mb-2 block" />
                  <p class="text-surface-600 dark:text-surface-300">{{ t("No sale units defined") }}</p>
                </div>
              </template>
            </DataTable>
          </div>
          <div class="flex flex-col divide-y divide-surface-300 border-y border-surface-300 @3xl:hidden dark:divide-surface-700 dark:border-surface-700">
            <div
              v-for="unit in saleUnitsWithBase"
              :key="unit.isBase ? 'sale-base' : unit.id"
              class="py-3"
            >
              <div class="flex items-start justify-between gap-3">
                <div class="min-w-0">
                  <p class="m-0 font-medium" :class="{ 'italic text-surface-600 dark:text-surface-300': unit.isBase }">{{ unit.name }}</p>
                  <p class="m-0 text-sm text-surface-600 dark:text-surface-300">{{ conversionDisplay(unit) }}</p>
                </div>
                <Tag v-if="unit.isBase" :value="t('Base')" severity="info" />
                <Tag v-else :value="statusLabel(unit.status)" :severity="unit.status === 'active' ? 'success' : 'warn'" />
              </div>
              <div class="mt-3 flex items-center justify-between gap-3">
                <span class="font-medium">
                  {{ money(unit.price) }}
                </span>
                <div v-if="!unit.isBase" class="flex gap-1">
                  <Button
                    v-can="'product.manage'"
                    icon="fa fa-pen"
                    text
                    rounded
                    :aria-label="t('Edit unit: {name}', { name: unit.name })"
                    @click="openEdit(unit as VariantUnitResource)"
                  />
                  <Button
                    v-can="'product.manage'"
                    icon="fa fa-trash"
                    text
                    rounded
                    severity="danger"
                    class="unit-delete !min-h-11 !min-w-11"
                    :aria-label="t('Delete unit: {name}', { name: unit.name })"
                    @click="onDelete(unit as VariantUnitResource)"
                  />
                </div>
              </div>
            </div>
          </div>
          <div class="flex justify-end mt-3">
            <Button v-can="'product.manage'" :label="t('Add Sale Unit')" icon="fa fa-plus" @click="openCreate" />
          </div>
        </TabPanel>

        <!-- Purchase Units Tab -->
        <TabPanel value="purchase">
          <div class="hidden @3xl:block">
            <DataTable :value="purchaseUnitsWithBase">
              <Column :header="t('Name')">
                <template #body="{ data: unit }">
                  <span :class="{ 'italic text-surface-600 dark:text-surface-300': unit.isBase }">
                    {{ unit.name }}
                  </span>
                </template>
              </Column>
              <Column :header="t('Conversion Factor')">
                <template #body="{ data: unit }">
                  {{ conversionDisplay(unit) }}
                </template>
              </Column>
              <Column :header="t('Status')">
                <template #body="{ data: unit }">
                  <Tag v-if="unit.isBase" :value="t('Base')" severity="info" />
                  <Tag v-else :value="statusLabel(unit.status)" :severity="unit.status === 'active' ? 'success' : 'warn'" />
                </template>
              </Column>
              <Column :header="t('Actions')" style="width: 8rem">
                <template #body="{ data: unit }">
                  <template v-if="!unit.isBase">
                    <div class="flex gap-1">
                      <Button
                        v-can="'product.manage'"
                        icon="fa fa-pen"
                        text
                        rounded
                        :aria-label="t('Edit unit: {name}', { name: unit.name })"
                        v-tooltip.top="t('Edit')"
                        @click="openEdit(unit as VariantUnitResource)"
                      />
                      <Button
                        v-can="'product.manage'"
                        icon="fa fa-trash"
                        text
                        rounded
                        severity="danger"
                        class="unit-delete !min-h-11 !min-w-11"
                        :aria-label="t('Delete unit: {name}', { name: unit.name })"
                        v-tooltip.top="t('Delete')"
                        @click="onDelete(unit as VariantUnitResource)"
                      />
                    </div>
                  </template>
                  <span v-else class="text-surface-300 dark:text-surface-600">&mdash;</span>
                </template>
              </Column>
              <template #empty>
                <div class="text-center py-8">
                  <i class="fa fa-box-open text-3xl text-surface-300 dark:text-surface-600 mb-2 block" />
                  <p class="text-surface-600 dark:text-surface-300">{{ t("No purchase units defined") }}</p>
                </div>
              </template>
            </DataTable>
          </div>
          <div class="flex flex-col divide-y divide-surface-300 border-y border-surface-300 @3xl:hidden dark:divide-surface-700 dark:border-surface-700">
            <div
              v-for="unit in purchaseUnitsWithBase"
              :key="unit.isBase ? 'purchase-base' : unit.id"
              class="py-3"
            >
              <div class="flex items-start justify-between gap-3">
                <div class="min-w-0">
                  <p class="m-0 font-medium" :class="{ 'italic text-surface-600 dark:text-surface-300': unit.isBase }">{{ unit.name }}</p>
                  <p class="m-0 text-sm text-surface-600 dark:text-surface-300">{{ conversionDisplay(unit) }}</p>
                </div>
                <Tag v-if="unit.isBase" :value="t('Base')" severity="info" />
                <Tag v-else :value="statusLabel(unit.status)" :severity="unit.status === 'active' ? 'success' : 'warn'" />
              </div>
              <div v-if="!unit.isBase" class="mt-3 flex justify-end gap-1">
                <Button
                  v-can="'product.manage'"
                  icon="fa fa-pen"
                  text
                  rounded
                  :aria-label="t('Edit unit: {name}', { name: unit.name })"
                  @click="openEdit(unit as VariantUnitResource)"
                />
                <Button
                  v-can="'product.manage'"
                  icon="fa fa-trash"
                  text
                  rounded
                  severity="danger"
                  class="unit-delete !min-h-11 !min-w-11"
                  :aria-label="t('Delete unit: {name}', { name: unit.name })"
                  @click="onDelete(unit as VariantUnitResource)"
                />
              </div>
            </div>
          </div>
          <div class="flex justify-end mt-3">
            <Button v-can="'product.manage'" :label="t('Add Purchase Unit')" icon="fa fa-plus" @click="openCreate" />
          </div>
        </TabPanel>
      </TabPanels>
    </Tabs>

    <!-- Create/Edit Dialog -->
    <Dialog
      v-model:visible="dialogVisible"
      :header="isEditing ? t('Edit Unit') : t('Add Unit')"
      modal
      :draggable="false"
      :style="{ width: 'min(450px, calc(100vw - 2rem))' }"
    >
      <form id="variant-unit-form" class="flex min-w-0 flex-col gap-4" @submit.prevent="onSubmit">
        <p class="m-0 text-sm text-surface-600 dark:text-surface-300">{{ t("Fields marked * are required.") }}</p>
        <div class="flex flex-col gap-2">
          <label for="unit-name">
            {{ t("Name") }}
            <span aria-hidden="true" class="text-red-700 dark:text-red-300">*</span>
          </label>
          <AutoComplete
            input-id="unit-name"
            v-model="nameField"
            v-bind="nameAttrs"
            :suggestions="filteredUnits"
            option-label="name"
            @complete="searchUnits"
            @option-select="selectMeasurementUnit"
            :delay="0"
            :min-length="1"
            :invalid="submitCount > 0 && !!errors.name"
            :empty-search-message="t('No results found')"
            :placeholder="t('For example: Box, Dozen, Blister')"
            :pt="{ pcInputText: { root: { autofocus: true, 'aria-required': 'true', 'aria-describedby': errors.name ? 'unit-name-help unit-name-error' : 'unit-name-help' } } }"
            fluid
          >
            <template #option="{ option }">
              <div class="flex items-center gap-2">
                <span>{{ option.name }}</span>
                <span v-if="option.abbreviation" class="text-surface-500 text-sm">({{ option.abbreviation }})</span>
              </div>
            </template>
            <template #empty>
              <div class="flex items-center gap-2 px-3 py-2 text-surface-500">
                <i class="fa fa-keyboard" />
                <span>{{ t("No matches — type a custom name") }}</span>
              </div>
            </template>
          </AutoComplete>
          <small id="unit-name-help" class="text-surface-600 dark:text-surface-300">{{ t("Suggestions are optional") }}</small>
          <small id="unit-name-error" v-if="submitCount > 0 && errors.name" class="flex gap-1 text-red-700 dark:text-red-300"><i class="fa fa-circle-exclamation mt-0.5" aria-hidden="true" /> {{ translate(errors.name) }}</small>
        </div>

        <div class="flex flex-col gap-2">
          <label for="unit-conversion">
            {{ t("Conversion Factor") }}
            <span aria-hidden="true" class="text-red-700 dark:text-red-300">*</span>
          </label>
          <InputNumber
            input-id="unit-conversion"
            v-model="conversionField"
            v-bind="conversionAttrs"
            :min="1"
            :use-grouping="false"
            :invalid="submitCount > 0 && !!errors.conversion_factor"
            :pt="{ pcInputText: { root: { 'aria-required': 'true', 'aria-describedby': errors.conversion_factor ? 'unit-conversion-error' : undefined } } }"
            fluid
          />
          <small v-if="conversionField && nameField" class="text-surface-600 dark:text-surface-300">
            {{ `1 ${nameField} ${t("is equal to")} ${conversionField} ${baseUnitName}` }}
          </small>
          <small id="unit-conversion-error" v-if="submitCount > 0 && errors.conversion_factor" class="flex gap-1 text-red-700 dark:text-red-300"><i class="fa fa-circle-exclamation mt-0.5" aria-hidden="true" /> {{ translate(errors.conversion_factor) }}</small>
        </div>

        <div v-if="formType === 'sale'" class="flex flex-col gap-2">
          <label for="unit-price">
            {{ t("Price") }}
            <span aria-hidden="true" class="text-red-700 dark:text-red-300">*</span>
          </label>
          <InputNumber
            input-id="unit-price"
            v-model="priceField"
            v-bind="priceAttrs"
            mode="currency"
            :currency="currency"
            show-clear
            :min="0"
            :invalid="submitCount > 0 && !!errors.price"
            :pt="{ pcInputText: { root: { 'aria-required': 'true', 'aria-describedby': errors.price ? 'unit-price-error' : undefined } } }"
            fluid
          />
          <div v-if="suggestedPrice !== null" class="flex flex-wrap items-center gap-2">
            <small class="text-surface-600 dark:text-surface-300">{{ t("Suggested selling price") }}: {{ money(suggestedPrice) }}</small>
            <Button
              v-can="'product.manage'"
              :label="t('Apply suggested price')"
              icon="fa fa-check"
              link
              size="small"
              @click="applySuggestedPrice"
            />
          </div>
          <small v-if="pricingLoading">{{ t("Calculating price impact...") }}</small>
          <Message v-if="pricingFailed" severity="warn" :closable="false">
            {{ t("Price impact could not be calculated. Change a value to retry.") }}
          </Message>
          <Message v-if="pricingResults[0]?.below_cost" severity="error" :closable="false">{{ t("Below replacement cost") }}</Message>
          <Message v-else-if="pricingResults[0]?.below_target" severity="warn" :closable="false">{{ t("Below target margin") }}</Message>
          <small id="unit-price-error" v-if="submitCount > 0 && errors.price" class="flex gap-1 text-red-700 dark:text-red-300"><i class="fa fa-circle-exclamation mt-0.5" aria-hidden="true" /> {{ translate(errors.price) }}</small>
        </div>

        <div class="flex flex-col gap-2">
          <label for="unit-status">{{ t("Status") }} <span aria-hidden="true" class="text-red-700 dark:text-red-300">*</span></label>
          <Select
            input-id="unit-status"
            v-model="statusField"
            v-bind="statusAttrs"
            :invalid="submitCount > 0 && !!errors.status"
            :pt="{ label: { 'aria-required': 'true', 'aria-describedby': errors.status ? 'unit-status-error' : undefined } }"
            :options="statusOptions"
            option-label="name"
            option-value="value"
          />
          <small id="unit-status-error" v-if="submitCount > 0 && errors.status" class="flex gap-1 text-red-700 dark:text-red-300"><i class="fa fa-circle-exclamation mt-0.5" aria-hidden="true" /> {{ translate(errors.status) }}</small>
        </div>

        <div class="flex flex-col gap-2">
          <label for="unit-sort-order">{{ t("Display Order") }}</label>
          <InputNumber input-id="unit-sort-order" v-model="sortOrderField" v-bind="sortOrderAttrs" :invalid="submitCount > 0 && !!errors.sort_order" :pt="{ pcInputText: { root: { 'aria-describedby': errors.sort_order ? 'unit-sort-order-error' : undefined } } }" fluid :min="0" :use-grouping="false" />
          <small id="unit-sort-order-error" v-if="submitCount > 0 && errors.sort_order" class="flex gap-1 text-red-700 dark:text-red-300"><i class="fa fa-circle-exclamation mt-0.5" aria-hidden="true" /> {{ translate(errors.sort_order) }}</small>
        </div>

        <div v-if="siblingCount > 0" class="flex flex-col gap-2 rounded-lg border border-surface-200 p-3 dark:border-surface-700">
          <div class="flex items-center gap-3">
            <Checkbox input-id="replicate-unit" v-model="replicateToSiblings" binary />
            <label for="replicate-unit" class="font-medium">{{ t("Apply to all sibling variants") }}</label>
          </div>
          <small class="text-surface-600 dark:text-surface-300">
            {{ t("Copies this unit to {count} sibling variants. Matching units will be updated.", { count: siblingCount }) }}
          </small>
        </div>
      </form>

      <template #footer>
        <Button :label="t('Cancel')" severity="secondary" outlined @click="dialogVisible = false" />
        <Button type="submit" form="variant-unit-form" :label="isEditing ? t('Save') : t('Add Unit')" :icon="isEditing ? 'fa fa-save' : 'fa fa-plus'" class="!min-h-12" />
      </template>
    </Dialog>
  </div>
</template>
<style scoped>
.unit-delete:not(:hover, :focus-visible, :active) {
  color: var(--p-button-text-secondary-color);
}
</style>
