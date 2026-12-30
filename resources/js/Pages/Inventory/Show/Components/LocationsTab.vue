<script setup lang="ts">
import { Button, useToast } from "primevue";
import { router } from "@inertiajs/vue3";
import { toTypedSchema } from "@vee-validate/yup";
import { useForm } from "vee-validate";
import { array, object, string, number } from "yup";
import { computed, ref, watch } from "vue";
import { useI18n } from "vue-i18n";
import { route } from "ziggy-js";
import type { VariantLocationStore } from "@app-types/inventory-variant-types";
import StoreLocationInput from "./StoreLocationInput.vue";
import { retainVariantFieldErrors, useVariantValidationFeedback } from "./useVariantValidationFeedback";

const props = defineProps<{ active: boolean; variantId: number; stores: VariantLocationStore[]; canEdit: boolean; siblingCount: number }>();
const emit = defineEmits<{ (e: "update:dirty", value: boolean): void }>();
const { t } = useI18n();
const toast = useToast();
const { report } = useVariantValidationFeedback();
const saving = ref(false);
interface LocationForm { locations: Array<{ store_id: number; location_code: string }> }
const initial = () => ({ locations: props.stores.map((store) => ({ store_id: store.store_id, location_code: store.location_code ?? "" })) });
const schema = toTypedSchema(object({ locations: array().required().of(object({ store_id: number().required(), location_code: string().defined().max(50) }).required()) }));
const { values, errors: clientErrors, setFieldValue, setErrors, resetForm, handleSubmit, meta } = useForm<LocationForm>({ validationSchema: schema, initialValues: initial() });
const locationField = (index: number) => `locations[${index}].location_code` as const;
function normalizeLocationErrors(errors: Record<string, string | undefined>) {
  return Object.fromEntries(Object.entries(errors).map(([field, message]) => {
    const index = /^locations(?:\.(\d+)|\[['"]?(\d+)['"]?\])\.location_code$/.exec(field);
    return [index ? locationField(Number(index[1] ?? index[2])) : field, message];
  }));
}
const { errors, rememberServerErrors, clearServerErrors } = retainVariantFieldErrors(
  computed(() => normalizeLocationErrors(clientErrors.value)),
  () => Object.fromEntries(values.locations.map((location, index) => [locationField(index), location.location_code])),
  setErrors,
);
// VeeValidate's Path accepts bracket indices, but PathValue only resolves dot segments.
const setLocationCode = setFieldValue as (field: ReturnType<typeof locationField>, value: LocationForm["locations"][number]["location_code"]) => void;
function updateLocation(index: number, code: string): void {
  if (code !== values.locations[index]?.location_code) setLocationCode(locationField(index), code);
}
function resetLocations() {
  clearServerErrors();
  resetForm({ values: initial() });
}
const isDirty = computed(() => meta.value.dirty);
watch(isDirty, (value) => emit("update:dirty", value), { immediate: true });
watch(() => props.variantId, resetLocations);

const hasLocation = computed(() => values.locations.some((item) => item.location_code.trim() !== ""));

function reportErrors(errors: Record<string, string | undefined>) {
  const keys = props.stores.map((_, index) => locationField(index));
  const other = Object.entries(errors).find(([key, message]) => message && !keys.some(field => field === key))?.[1];
  report(props.stores.map((store, index) => errors[keys[index]] ? `location-${store.store_id}` : null), other);
}

const save = (replicate: boolean) => handleSubmit((form) => {
  if (saving.value) return;
  let rejection: Record<string, string> | undefined;
  const changes = form.locations.filter((item) => {
    if (replicate) return true;
    const original = props.stores.find((store) => store.store_id === item.store_id)?.location_code ?? "";
    return item.location_code.trim().toUpperCase() !== original;
  }).map((item) => ({ ...item, location_code: item.location_code.trim().toUpperCase() || null }));
  if (!changes.length) { resetLocations(); return; }
  saving.value = true;
  router.put(route("inventory.variants.locations.update", { variant: props.variantId }), { locations: changes, replicate_locations: replicate }, {
    preserveScroll: true,
    onSuccess: () => { resetLocations(); toast.add({ severity: "success", summary: t("Success"), detail: t(replicate ? "Locations applied to all variants" : "Locations saved successfully"), life: 3000 }); },
    onError: (serverErrors) => {
      const mapped: Record<string, string> = {};
      for (const [key, message] of Object.entries(serverErrors)) {
        const match = /^locations\.(\d+)\.(.+)$/.exec(key);
        const storeId = match ? changes[Number(match[1])]?.store_id : undefined;
        const index = props.stores.findIndex((store) => store.store_id === storeId);
        mapped[index >= 0 && match ? `locations[${index}].${match[2]}` : key] = message;
      }
      rejection = mapped;
      rememberServerErrors(mapped);
    },
    onFinish: () => { saving.value = false; if (rejection) reportErrors(rejection); },
  });
}, ({ errors: invalidErrors }) => reportErrors({ ...normalizeLocationErrors(invalidErrors), ...errors.value }));
const submit = save(false);
const replicateLocations = save(true);
</script>

<template>
  <form id="inventory-locations-form" class="@container flex flex-col gap-4" @submit.prevent="submit">
    <div>
      <h2 class="m-0 text-lg font-semibold">{{ t("Locations by Store") }}</h2>
      <p class="mb-0 mt-1 text-sm text-surface-600 dark:text-surface-300">{{ t("Choose an existing location or enter a new code for each store.") }}</p>
    </div>
    <p v-if="!stores.length" class="m-0 text-surface-600 dark:text-surface-300">{{ t("No active stores available") }}</p>
    <div v-else class="flex flex-col divide-y divide-surface-200 border-y border-surface-200 dark:divide-surface-700 dark:border-surface-700">
      <div v-for="(store, index) in stores" :key="store.store_id" class="grid gap-2 py-4 @xl:grid-cols-2 @xl:items-start @xl:gap-4">
        <label :for="`location-${store.store_id}`" class="font-medium">{{ store.store_name }} <span class="text-sm font-normal text-surface-600 dark:text-surface-300">({{ store.store_code }})</span></label>
        <StoreLocationInput
          :model-value="values.locations[index]?.location_code ?? ''"
          :store-id="store.store_id"
          :store-name="store.store_name"
          :disabled="!canEdit || saving"
          :error="errors[locationField(index)]"
          @update:model-value="updateLocation(index, $event)"
        />
      </div>
    </div>
    <p v-if="canEdit && siblingCount > 0 && stores.length" class="m-0 text-sm text-surface-600 dark:text-surface-300">
      {{ t("Apply nonempty locations to {count} other variants, replacing their existing locations for those stores. Blank locations are ignored.", { count: siblingCount }) }}
    </p>
    <Button v-if="canEdit && stores.length && siblingCount > 0" type="button" :label="t('Apply locations to all variants')" icon="fa fa-copy" outlined severity="secondary" class="self-start" :disabled="!hasLocation || saving" @click="replicateLocations" />
    <Teleport v-if="active && canEdit && stores.length" defer to="#inventory-form-actions">
      <hr class="mt-0 mb-4 border-0 border-t border-surface-300 dark:border-surface-700" />
      <div class="flex justify-end">
        <Button type="submit" form="inventory-locations-form" :label="t(saving ? 'Saving…' : 'Save changes')" icon="fa fa-save" class="[--admin-control-min:3rem] !min-h-12 w-full @xl:w-1/2 @4xl:w-1/3" :loading="saving" :disabled="!isDirty || saving" />
      </div>
    </Teleport>
  </form>
</template>
