<script setup lang="ts">
import { Button, InputNumber, InputText, Message, Select, ToggleSwitch, useToast } from "primevue";

import { computed, ref, watch } from "vue";
import { router } from "@inertiajs/vue3";
import { toTypedSchema } from "@vee-validate/yup";
import { useForm } from "vee-validate";
import { boolean, number, object, string } from "yup";
import { useI18n } from "vue-i18n";
import { route } from "ziggy-js";
import type { InventoryVariantDetail, VariantOverviewPayload, VariantOverviewUpdatePayload } from "@app-types/inventory-variant-types";

import { retainVariantFieldErrors, useVariantValidationFeedback } from "./useVariantValidationFeedback";

const props = defineProps<{
  active: boolean;
  variant: InventoryVariantDetail;
  canEdit: boolean;
  siblingCount: number;
}>();
const emit = defineEmits<{
  (e: "update:dirty", value: boolean): void;
}>();
const { t } = useI18n();
const toast = useToast();
const { report, translate } = useVariantValidationFeedback();
const feedbackFields = {
  identifier: "identifier", barcode: "barcode", status: "variant-status",
  minimum_stock_level: "minimum-stock-level", has_expiration: "has-expiration",
} as const;
function reportErrors(errors: Record<string, string | undefined>) {
  const ids = Object.entries(feedbackFields).map(([field, id]) => errors[field] ? id : null);
  const other = Object.entries(errors).find(([field, message]) => message && !(field in feedbackFields))?.[1];
  report(ids, other);
}
const replicateInventoryPolicy = ref(false);
const isSaving = ref(false);

const schema = toTypedSchema(
  object({
    identifier: string().nullable().optional().max(50),
    barcode: string().nullable().optional().max(100),
    minimum_stock_level: number().nullable().optional().min(0),
    has_expiration: boolean().required(),
    status: string().required().oneOf(["active", "inactive", "archived"]),
  }),
);

const initialValues = (): VariantOverviewPayload => ({
  identifier: props.variant.identifier,
  barcode: props.variant.barcode,
  minimum_stock_level: props.variant.minimum_stock_level,
  has_expiration: props.variant.has_expiration,
  status: props.variant.status,
});

const { handleSubmit, errors: clientErrors, defineField, setErrors, resetForm, meta, submitCount, isSubmitting, values } = useForm<VariantOverviewPayload>({
  validationSchema: schema,
  validateOnMount: false,
  initialValues: initialValues(),
});
const { errors, rememberServerErrors, clearServerErrors } = retainVariantFieldErrors(clientErrors, () => ({ ...values }), setErrors);

const [identifier, identifierAttrs] = defineField("identifier");
const [barcode, barcodeAttrs] = defineField("barcode");
const [minimumStockLevel, minimumStockLevelAttrs] = defineField("minimum_stock_level");
const [hasExpiration, hasExpirationAttrs] = defineField("has_expiration");
const [status, statusAttrs] = defineField("status");

const statusOptions = [
  { name: t("Active"), value: "active" },
  { name: t("Inactive"), value: "inactive" },
  { name: t("Archived"), value: "archived" },
];

const isDirty = computed(() => meta.value.dirty || replicateInventoryPolicy.value);

const clearReplication = () => {
  replicateInventoryPolicy.value = false;
};

watch(isDirty, (value) => emit("update:dirty", value), { immediate: true });

watch(
  () => props.variant,
  (variant, previousVariant) => {
    if (variant.id === previousVariant?.id && isDirty.value) return;

    clearServerErrors();
    resetForm({ values: initialValues() });
    clearReplication();
  },
);

const onSubmit = handleSubmit((values) => {
  if (isSaving.value) return;

  isSaving.value = true;
  let rejection: Record<string, string> | undefined;
  const payload: VariantOverviewUpdatePayload = {
    ...values,
    section: "overview",
    replicate_inventory_policy: replicateInventoryPolicy.value,
  };

  router.put(
    route("inventory.variant.update", { variant: props.variant.id }),
    { ...payload },
    {
      preserveScroll: true,
      onSuccess: () => {
        clearServerErrors();
        resetForm({ values: initialValues() });
        const replicated = replicateInventoryPolicy.value;
        clearReplication();
        toast.add({
          severity: "success",
          summary: t("Success"),
          detail: replicated ? t("Variant configuration applied to all variants") : t("Variant updated successfully"),
          life: 3000,
        });
      },
      onError: (serverErrors) => {
        rejection = serverErrors;
        rememberServerErrors(serverErrors);
      },
      onFinish: () => {
        isSaving.value = false;
        if (rejection) reportErrors(rejection);
      },
    },
  );
}, ({ errors: invalidErrors }) => reportErrors({ ...invalidErrors, ...errors.value }));
</script>

<template>
  <form id="inventory-overview-form" class="@container flex flex-col gap-4" @submit.prevent="onSubmit">
    <section class="flex flex-col gap-4" aria-labelledby="variant-identification-heading">
      <div>
        <h2 id="variant-identification-heading" class="m-0 text-lg font-semibold">{{ t("Identification") }}</h2>
      </div>
      <div class="grid grid-cols-12 gap-4">
        <div class="col-span-12 @lg:col-span-6 flex flex-col gap-2">
          <label for="identifier">{{ t("Identifier") }}</label>
          <InputText
            id="identifier"
            v-model="identifier"
            v-bind="identifierAttrs"
            autocomplete="off"
            :disabled="!canEdit || isSaving"
            :invalid="submitCount > 0 && !!errors.identifier"
            :aria-describedby="errors.identifier ? 'identifier-error' : undefined"
          />
          <small v-if="submitCount > 0 && errors.identifier" id="identifier-error" class="flex gap-1 text-red-700 dark:text-red-300"><i class="fa fa-circle-exclamation mt-0.5" aria-hidden="true" /> {{ translate(errors.identifier) }}</small>
        </div>
        <div class="col-span-12 @lg:col-span-6 flex flex-col gap-2">
          <label for="barcode">{{ t("Barcode") }}</label>
          <InputText
            id="barcode"
            v-model="barcode"
            v-bind="barcodeAttrs"
            autocomplete="off"
            :disabled="!canEdit || isSaving"
            :invalid="submitCount > 0 && !!errors.barcode"
            :aria-describedby="errors.barcode ? 'barcode-error' : undefined"
          />
          <small v-if="submitCount > 0 && errors.barcode" id="barcode-error" class="flex gap-1 text-red-700 dark:text-red-300"><i class="fa fa-circle-exclamation mt-0.5" aria-hidden="true" /> {{ translate(errors.barcode) }}</small>
        </div>
      </div>
    </section>
    <hr class="m-0 border-0 border-t border-surface-300 dark:border-surface-700" />
    <section class="flex flex-col gap-4" aria-labelledby="variant-policy-heading">
      <div>
        <h2 id="variant-policy-heading" class="m-0 text-lg font-semibold">{{ t("Inventory Policy") }}</h2>
      </div>
      <p class="m-0 text-sm text-surface-600 dark:text-surface-300">{{ t("Fields marked * are required.") }}</p>
      <div class="grid grid-cols-12 gap-4">
        <div class="col-span-12 @2xl:col-span-4 flex flex-col gap-2">
          <label for="variant-status">{{ t("Status") }} <span aria-hidden="true" class="text-red-700 dark:text-red-300">*</span></label>
          <Select
            input-id="variant-status"
            v-model="status"
            v-bind="statusAttrs"
            :options="statusOptions"
            option-label="name"
            option-value="value"
            :disabled="!canEdit || isSaving"
            :invalid="submitCount > 0 && !!errors.status"
            :pt="{ label: { 'aria-required': 'true', 'aria-describedby': errors.status ? 'variant-status-error' : undefined } }"
          />
          <small v-if="errors.status" id="variant-status-error" class="flex gap-1 text-red-700 dark:text-red-300"><i class="fa fa-circle-exclamation mt-0.5" aria-hidden="true" /> {{ translate(errors.status) }}</small>
        </div>
        <div class="col-span-12 @2xl:col-span-4 flex flex-col gap-2">
          <label for="minimum-stock-level">{{ t("Minimum Stock Level") }}</label>
          <InputNumber
            input-id="minimum-stock-level"
            v-model="minimumStockLevel"
            v-bind="minimumStockLevelAttrs"
            :min="0"
            :disabled="!canEdit || isSaving"
            :invalid="submitCount > 0 && !!errors.minimum_stock_level"
            :pt="{ pcInputText: { root: { 'aria-describedby': errors.minimum_stock_level ? 'minimum-stock-error' : undefined } } }"
            fluid
            placeholder="—"
            autocomplete="off"
          />
          <small v-if="errors.minimum_stock_level" id="minimum-stock-error" class="flex gap-1 text-red-700 dark:text-red-300"><i class="fa fa-circle-exclamation mt-0.5" aria-hidden="true" /> {{ translate(errors.minimum_stock_level) }}</small>
        </div>
        <div class="col-span-12 @2xl:col-span-4 flex flex-col gap-2">
          <label for="has-expiration">{{ t("Requires Expiration Date") }}</label>
          <div class="flex min-h-11 items-center gap-3">
            <ToggleSwitch
              input-id="has-expiration"
              v-model="hasExpiration"
              v-bind="hasExpirationAttrs"
              :disabled="!canEdit || isSaving"
              :invalid="submitCount > 0 && !!errors.has_expiration"
              :pt="{ input: { 'aria-describedby': errors.has_expiration ? 'expiration-help expiration-error' : 'expiration-help' } }"
            />
            <span class="text-sm text-surface-600 dark:text-surface-300">{{ hasExpiration ? t("Yes") : t("No") }}</span>
          </div>
          <small id="expiration-help" class="text-surface-600 dark:text-surface-300">{{ t("When enabled, expiry date will be required when receiving or editing batches") }}</small>
          <small v-if="errors.has_expiration" id="expiration-error" class="flex gap-1 text-red-700 dark:text-red-300"><i class="fa fa-circle-exclamation mt-0.5" aria-hidden="true" /> {{ translate(errors.has_expiration) }}</small>
        </div>
      </div>
      <div v-if="siblingCount > 0 && canEdit" class="flex flex-wrap items-start gap-3 pt-4">
        <div class="flex items-center gap-3">
          <ToggleSwitch input-id="replicate-inventory-policy" v-model="replicateInventoryPolicy" :disabled="isSaving" />
          <label for="replicate-inventory-policy" class="font-medium">{{ t("Apply to all variants") }}</label>
        </div>
        <Message v-if="replicateInventoryPolicy" severity="warn" icon="fa fa-triangle-exclamation" :closable="false" class="m-0 min-w-0 basis-full">
          {{ t("Copies stock policy to {count} variants. Statuses stay unchanged.", { count: siblingCount }) }}
        </Message>
      </div>
    </section>
    <Teleport v-if="active && canEdit" defer to="#inventory-form-actions">
      <hr class="mt-0 mb-4 border-0 border-t border-surface-300 dark:border-surface-700" />
      <div class="flex justify-end">
        <Button type="submit" form="inventory-overview-form" :label="t(isSaving ? 'Saving…' : 'Save changes')" icon="fa fa-save" class="[--admin-control-min:3rem] !min-h-12 w-full @xl:w-1/2 @4xl:w-1/3" :loading="isSaving || isSubmitting" :disabled="!isDirty || isSaving || isSubmitting" />
      </div>
    </Teleport>
  </form>
</template>
