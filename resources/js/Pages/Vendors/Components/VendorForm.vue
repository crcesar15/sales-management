<script setup lang="ts">
import AdminPageHeader from "@layouts/Components/AdminPageHeader.vue";
import { useAuth } from "@composables/useAuth";
import { Button, Card, InputText, Select, Textarea, ToggleSwitch, useToast } from "primevue";
import { useForm } from "vee-validate";
import { toTypedSchema } from "@vee-validate/yup";
import { object, string } from "yup";
import { router } from "@inertiajs/vue3";
import { route } from "ziggy-js";
import { computed, nextTick, ref, shallowRef, useTemplateRef } from "vue";
import { useI18n } from "vue-i18n";
import type { AdditionalContact, VendorResponse } from "@/Types/vendor-types";
import AdditionalContactsEditor from "./AdditionalContactsEditor.vue";
import VendorFormError from "./VendorFormError.vue";
import { useVendorDraftGuard, useVendorListReturn } from "./vendorFormNavigation";

const props = defineProps<{
  vendor?: VendorResponse;
  submitUrl: string;
  method: "post" | "put";
  catalogUrl?: string;
}>();

const { can } = useAuth();
const { t } = useI18n();
const toast = useToast();
const form = useTemplateRef<HTMLFormElement>("form");
const processing = shallowRef(false);
const title = computed(() => props.vendor ? t("Edit Vendor") : t("Add Vendor"));
const recordTitle = computed(() => props.vendor ? `${title.value} #${props.vendor.id}` : title.value);
const listUrl = computed(() => can("vendor.view") ? route("vendors") : undefined);
const vendorListReturn = useVendorListReturn();

const additionalContacts = ref<AdditionalContact[]>(props.vendor?.additional_contacts?.map((contact) => ({ ...contact })) ?? []);
const hasAdditionalContacts = shallowRef(additionalContacts.value.length > 0);
const serverErrors = shallowRef<Record<string, string>>({});
const fields = ["fullname", "phone", "email", "address", "details", "status"] as const;
type VendorField = (typeof fields)[number];
const statusOptions = computed(() => [
  { name: t("Active"), value: "active" },
  { name: t("Inactive"), value: "inactive" },
  { name: t("Archived"), value: "archived" },
]);
const schema = toTypedSchema(object({
  fullname: string().required().max(255),
  email: string().nullable().email().max(255),
  phone: string().nullable().max(50),
  address: string().nullable().max(500),
  details: string().nullable().max(1000),
  status: string().required().oneOf(["active", "inactive", "archived"]),
}));
const { handleSubmit, errors, defineField, isSubmitting, setErrors, submitCount, values } = useForm({
  validationSchema: schema,
  validateOnMount: false,
  initialValues: {
    fullname: props.vendor?.fullname ?? "",
    email: props.vendor?.email ?? "",
    phone: props.vendor?.phone ?? "",
    address: props.vendor?.address ?? "",
    details: props.vendor?.details ?? "",
    status: props.vendor?.status ?? "active",
  },
});
const [fullname, fullnameAttrs] = defineField("fullname");
const [phone, phoneAttrs] = defineField("phone");
const [email, emailAttrs] = defineField("email");
const [address, addressAttrs] = defineField("address");
const [details, detailsAttrs] = defineField("details");
const [status, statusAttrs] = defineField("status");
const { captureSubmission } = useVendorDraftGuard(
  () => [values, hasAdditionalContacts.value, additionalContacts.value],
  () => processing.value || isSubmitting.value,
);

const fieldError = (field: VendorField) => serverErrors.value[field] ?? (submitCount.value > 0 ? errors.value[field] : undefined);
const contactError = computed(() => serverErrors.value.additional_contacts);
const indexedContactError = /^additional_contacts\.(\d+)\.(name|phone|email|role)$/;
const formErrors = computed(() => Object.entries(serverErrors.value).filter(([key]) => {
  if (fields.some((field) => field === key) || key === "additional_contacts") return false;
  const match = indexedContactError.exec(key);
  return !match || Number(match[1]) >= additionalContacts.value.length;
}));

function visit(url: string) {
  if (!processing.value && !isSubmitting.value) router.visit(url);
}

function returnToList() {
  if (listUrl.value) visit(vendorListReturn(listUrl.value));
}

function contactRemoved(index: number) {
  const shifted: Record<string, string> = {};
  for (const [key, message] of Object.entries(serverErrors.value)) {
    const match = indexedContactError.exec(key);
    if (!match || Number(match[1]) < index) shifted[key] = message;
    else if (Number(match[1]) > index) shifted[`additional_contacts.${Number(match[1]) - 1}.${match[2]}`] = message;
  }
  serverErrors.value = shifted;
}

async function reportInvalid() {
  await nextTick();
  const invalid = form.value?.querySelectorAll<HTMLElement>("[aria-invalid='true']");
  if (!invalid?.length && !formErrors.value.length) return;

  toast.add({
    severity: "error",
    summary: t("Error"),
    detail: invalid?.length ? t("{count} fields need attention", invalid.length) : formErrors.value[0]?.[1],
    life: 3000,
  });
  const first = invalid?.[0];
  first?.scrollIntoView({ block: "center", inline: "nearest" });
  first?.focus({ preventScroll: true });
}

const submit = handleSubmit((formValues) => {
  if (processing.value) return;
  const markSaved = captureSubmission();
  const payload = {
    ...formValues,
    email: formValues.email || null,
    phone: formValues.phone || null,
    address: formValues.address || null,
    details: formValues.details || null,
    additional_contacts: hasAdditionalContacts.value ? additionalContacts.value : null,
  };

  router[props.method](props.submitUrl, payload, {
    preserveScroll: "errors",
    onStart: () => { processing.value = true; },
    onSuccess: () => {
      markSaved();
      toast.add({
        severity: "success",
        summary: t("Success"),
        detail: props.method === "post" ? t("Vendor created successfully") : t("Vendor updated successfully"),
        life: 3000,
      });
    },
    onError: (errs) => {
      processing.value = false;
      serverErrors.value = errs;
      setErrors(Object.fromEntries(fields.map((key) => [key, errs[key]])));
      if (Object.keys(errs).some((key) => indexedContactError.test(key))) hasAdditionalContacts.value = true;
      void reportInvalid();
    },
    onFinish: () => { processing.value = false; },
  });
}, reportInvalid);
</script>

<template>
  <div class="admin-form-page flex min-w-0 flex-1 flex-col">
    <AdminPageHeader :title="recordTitle" :compact-title="recordTitle" :navigation-disabled="processing" class="mb-3">
      <template v-if="listUrl" #actions>
        <Button
          type="button" severity="contrast" text :aria-label="t('Back')" :disabled="processing || isSubmitting"
          class="min-h-11 max-md:order-first max-md:-ms-3 max-md:size-11 max-md:shrink-0 max-md:p-0" @click="returnToList"
        >
          <i class="fa fa-arrow-left" aria-hidden="true" />
          <span class="hidden md:inline">{{ t('Back') }}</span>
        </Button>
      </template>
    </AdminPageHeader>

    <form ref="form" novalidate class="flex min-w-0 flex-1 flex-col" @submit.prevent="submit">
      <p v-if="formErrors.length" class="m-0 mb-4 text-sm text-red-700 dark:text-red-300">
        {{ formErrors.map(([, message]) => message).join(' ') }}
      </p>
      <div class="flex min-w-0 flex-col gap-4">
        <Card class="min-w-0">
          <template #title><h2 class="m-0 text-xl font-semibold">{{ t('Vendor Information') }}</h2></template>
          <template #content>
            <p class="mb-4 mt-0 text-sm text-surface-600 dark:text-surface-300">{{ t('* Required fields') }}</p>
            <div class="@container">
              <div class="grid gap-4 @md:grid-cols-2">
                <div class="flex min-w-0 flex-col gap-1">
                  <label for="fullname">{{ t('Full Name') }} <span aria-hidden="true" class="text-red-700 dark:text-red-300">*</span></label>
                  <InputText
                    id="fullname" v-model="fullname" v-bind="fullnameAttrs" autocomplete="off" aria-required="true" fluid
                    :disabled="processing" :invalid="!!fieldError('fullname')" :aria-describedby="fieldError('fullname') ? 'fullname-error' : undefined"
                  />
                  <VendorFormError id="fullname-error" :message="fieldError('fullname')" />
                </div>
                <div class="flex min-w-0 flex-col gap-1">
                  <label for="phone">{{ t('Phone') }}</label>
                  <InputText
                    id="phone" v-model="phone" v-bind="phoneAttrs" inputmode="tel" autocomplete="off" fluid
                    :disabled="processing" :invalid="!!fieldError('phone')" :aria-describedby="fieldError('phone') ? 'phone-error' : undefined"
                  />
                  <VendorFormError id="phone-error" :message="fieldError('phone')" />
                </div>
                <div class="flex min-w-0 flex-col gap-1">
                  <label for="email">{{ t('Email') }}</label>
                  <InputText
                    id="email" v-model="email" v-bind="emailAttrs" inputmode="email" autocomplete="off" fluid
                    :disabled="processing" :invalid="!!fieldError('email')" :aria-describedby="fieldError('email') ? 'email-error' : undefined"
                  />
                  <VendorFormError id="email-error" :message="fieldError('email')" />
                </div>
                <div class="flex min-w-0 flex-col gap-1">
                  <label for="address">{{ t('Address') }}</label>
                  <InputText
                    id="address" v-model="address" v-bind="addressAttrs" autocomplete="off" fluid
                    :disabled="processing" :invalid="!!fieldError('address')" :aria-describedby="fieldError('address') ? 'address-error' : undefined"
                  />
                  <VendorFormError id="address-error" :message="fieldError('address')" />
                </div>
                <div class="flex min-w-0 flex-col gap-1 @md:col-span-2">
                  <label for="details">{{ t('Details') }}</label>
                  <Textarea
                    id="details" v-model="details" v-bind="detailsAttrs" rows="3" fluid
                    :disabled="processing" :invalid="!!fieldError('details')" :aria-describedby="fieldError('details') ? 'details-error' : undefined"
                  />
                  <VendorFormError id="details-error" :message="fieldError('details')" />
                </div>
              </div>
            </div>
          </template>
        </Card>

        <Card class="min-w-0">
          <template #title><h2 class="m-0 text-xl font-semibold">{{ t('Additional Contacts') }}</h2></template>
          <template #content>
            <div class="mb-3 flex flex-wrap items-center gap-x-3">
              <label for="hasAdditionalContacts" class="flex min-h-11 items-center">{{ t('This vendor has additional contacts?') }}</label>
              <ToggleSwitch
                v-model="hasAdditionalContacts" input-id="hasAdditionalContacts" :disabled="processing" :invalid="!!contactError"
                :pt="{ input: { 'aria-describedby': contactError ? 'additional-contacts-error' : undefined } }"
              />
            </div>
            <VendorFormError v-if="contactError" id="additional-contacts-error" :message="contactError" />
            <AdditionalContactsEditor
              v-if="hasAdditionalContacts" v-model="additionalContacts" :errors="serverErrors" :disabled="processing" @removed="contactRemoved"
            />
            <p v-else class="m-0 text-sm text-surface-600 dark:text-surface-300">{{ t('No additional contacts added') }}</p>
          </template>
        </Card>

        <Card class="min-w-0">
          <template #title><h2 class="m-0 text-xl font-semibold">{{ t('Configuration') }}</h2></template>
          <template #content>
            <div class="flex min-w-0 flex-col gap-1">
              <label id="status-label" for="status">{{ t('Status') }} <span aria-hidden="true" class="text-red-700 dark:text-red-300">*</span></label>
              <Select
                v-model="status" v-bind="statusAttrs" input-id="status" aria-labelledby="status-label" fluid
                :options="statusOptions" option-label="name" option-value="value" :disabled="processing" :invalid="!!fieldError('status')"
                :pt="{ label: { 'aria-required': true, 'aria-describedby': fieldError('status') ? 'status-error' : undefined } }"
              />
              <VendorFormError id="status-error" :message="fieldError('status')" />
            </div>
            <Button
              v-if="catalogUrl" type="button" icon="fa fa-table-list" :label="t('View Catalog')" severity="secondary" outlined
              class="mt-4 min-h-11 max-md:w-full" :disabled="processing || isSubmitting" @click="visit(catalogUrl)"
            />
          </template>
        </Card>
      </div>

      <div class="@container mt-auto">
        <hr class="my-4 border-t border-surface-200 dark:border-surface-700" />
        <div class="flex justify-end">
          <Button
            type="submit" icon="fa fa-save" :label="t(processing ? 'Saving…' : 'Save')" :loading="processing" :disabled="processing || isSubmitting"
            class="min-h-12 w-full [--admin-control-min:3rem] @xl:w-1/2 @4xl:w-1/3"
          />
        </div>
      </div>
    </form>
  </div>
</template>
