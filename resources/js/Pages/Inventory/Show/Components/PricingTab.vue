<script setup lang="ts">
import { Button, Message, ToggleSwitch, useToast } from "primevue";
import { computed, shallowRef, watch } from "vue";
import { router } from "@inertiajs/vue3";
import { toTypedSchema } from "@vee-validate/yup";
import { useForm } from "vee-validate";
import { number, object, string } from "yup";
import { useI18n } from "vue-i18n";
import { route } from "ziggy-js";
import type { PricedInventoryVariantDetail, VariantPricingPayload, VariantPricingUpdatePayload } from "@app-types/inventory-variant-types";
import ReplacementPricing from "./ReplacementPricing.vue";
import { retainVariantFieldErrors, useVariantValidationFeedback } from "./useVariantValidationFeedback";

const props = defineProps<{ active: boolean; variant: PricedInventoryVariantDetail; canEdit: boolean; siblingCount: number }>();
const emit = defineEmits<{ "update:dirty": [value: boolean] }>();
const { t } = useI18n();
const toast = useToast();
const { report } = useVariantValidationFeedback();
const feedbackFields = {
  get pricing_catalog_id() { return `pricing-supplier-${props.variant.id}`; },
  margin_value: "pricing-target", margin_type: "pricing-margin-type", price: "pricing-selling",
} as const;
function reportErrors(errors: Record<string, string | undefined>) {
  const ids = Object.entries(feedbackFields).map(([field, id]) => errors[field] ? id : null);
  const other = Object.entries(errors).find(([field, message]) => message && !(field in feedbackFields))?.[1];
  report(ids, other);
}
const replicatePricing = shallowRef(false);
const isSaving = shallowRef(false);
const schema = toTypedSchema(
  object({
    pricing_catalog_id: number().nullable().optional(),
    reference_id: number().nullable().optional(),
    margin_type: string().required().oneOf(["percent", "amount"]),
    margin_value: number()
      .nullable()
      .optional()
      .min(0)
      .when("margin_type", { is: "percent", then: (value) => value.lessThan(100) }),
    price: number().required().min(0),
  }),
);

function initialValues(): VariantPricingPayload {
  const eligibleOffers = props.variant.pricing.offers.filter((offer) => offer.eligible);
  return {
    pricing_catalog_id: props.variant.pricing.catalog_id ?? (eligibleOffers.length === 1 ? eligibleOffers[0].id : null),
    reference_id: props.variant.pricing.reference_id,
    margin_type: props.variant.margin_type,
    margin_value: props.variant.margin_value,
    price: props.variant.price,
  };
}

const { handleSubmit, errors: clientErrors, defineField, setErrors, resetForm, meta, submitCount, isSubmitting, values } = useForm<VariantPricingPayload>({
  validationSchema: schema,
  validateOnMount: false,
  initialValues: initialValues(),
});
const { errors, rememberServerErrors, clearServerErrors } = retainVariantFieldErrors(clientErrors, () => ({ ...values }), setErrors);
const [catalogId] = defineField("pricing_catalog_id");
const [marginType] = defineField("margin_type");
const [marginValue] = defineField("margin_value");
const [price] = defineField("price");
const isDirty = computed(() => meta.value.dirty || replicatePricing.value);
watch(isDirty, (value) => emit("update:dirty", value), { immediate: true });
watch(
  () => props.variant,
  (variant, previous) => {
    if (variant.id === previous?.id && isDirty.value) return;
    clearServerErrors();
    resetForm({ values: initialValues() });
    replicatePricing.value = false;
  },
);

const onSubmit = handleSubmit((values) => {
  if (isSaving.value) return;
  isSaving.value = true;
  let rejection: Record<string, string> | undefined;
  const replicated = replicatePricing.value;
  const payload: VariantPricingUpdatePayload = { ...values, section: "pricing", replicate_pricing: replicated };
  router.put(
    route("inventory.variant.update", props.variant.id),
    { ...payload },
    {
      preserveScroll: true,
      onSuccess: () => {
        clearServerErrors();
        resetForm({ values: initialValues() });
        replicatePricing.value = false;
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
  <form id="inventory-pricing-form" class="@container flex flex-col gap-4" @submit.prevent="onSubmit">
    <h2 class="m-0 text-lg font-semibold">{{ t("Pricing") }}</h2>
    <ReplacementPricing
      v-model:catalog-id="catalogId"
      v-model:margin-type="marginType"
      v-model:margin-value="marginValue"
      v-model:price="price"
      :variant="variant"
      :target-error="submitCount > 0 ? errors.margin_value : undefined"
      :type-error="submitCount > 0 ? errors.margin_type : undefined"
      :price-error="submitCount > 0 ? errors.price : undefined"
      :supplier-error="submitCount > 0 ? errors.pricing_catalog_id : undefined"
      :form-dirty="isDirty"
      :can-edit="canEdit && !isSaving"
    >
      <template v-if="siblingCount > 0 && canEdit" #before-history>
        <div class="flex flex-wrap items-center gap-3 pt-4">
          <div class="flex items-center gap-3">
            <ToggleSwitch input-id="replicate-pricing" v-model="replicatePricing" :disabled="isSaving" />
            <label for="replicate-pricing" class="font-medium">{{ t("Apply to all variants") }}</label>
          </div>
          <Message v-if="replicatePricing" severity="warn" icon="fa fa-triangle-exclamation" :closable="false" class="m-0 min-w-0 basis-full">
            {{ t("Copies pricing to {count} variants.", { count: siblingCount }) }}
          </Message>
        </div>
      </template>
    </ReplacementPricing>
    <Teleport v-if="active && canEdit" defer to="#inventory-form-actions">
      <hr class="mt-0 mb-4 border-0 border-t border-surface-300 dark:border-surface-700" />
      <div class="flex justify-end">
        <Button type="submit" form="inventory-pricing-form" :label="t(isSaving ? 'Saving…' : 'Save changes')" icon="fa fa-save" class="[--admin-control-min:3rem] !min-h-12 w-full @xl:w-1/2 @4xl:w-1/3" :loading="isSaving || isSubmitting" :disabled="!isDirty || isSaving || isSubmitting" />
      </div>
    </Teleport>
  </form>
</template>
