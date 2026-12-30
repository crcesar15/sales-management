<script setup lang="ts">
import AdminPageHeader from "@layouts/Components/AdminPageHeader.vue";
import { Button, Card, InputText, Select, useToast } from "primevue";
import { router } from "@inertiajs/vue3";
import { useForm } from "vee-validate";
import { toTypedSchema } from "@vee-validate/yup";
import { object, string } from "yup";
import { computed, nextTick, ref } from "vue";
import { useI18n } from "vue-i18n";
import type { Customer, CustomerPayload } from "@/Types/customer-types";
import { useCustomerListReturn, type CustomerListRoute } from "./customer-list-return";

const props = defineProps<{
  customer?: Customer;
  submitUrl: string;
  method: "post" | "put";
  listRoute: CustomerListRoute;
  toastGroup?: string;
}>();
const emit = defineEmits<{ saved: [payload: CustomerPayload] }>();
const { t } = useI18n();
const toast = useToast();
const processing = ref(false);
const { backUrl, listUrl } = useCustomerListReturn(props.listRoute);
const title = computed(() => props.customer ? t("Edit Customer") : t("Add Customer"));
const compactTitle = computed(() => props.customer ? `${title.value} #${props.customer.id}` : title.value);

function visitList(url: string | undefined) {
  if (url && !processing.value) router.visit(url);
}

const statusOptions = [{ name: t("Active"), value: "active" }, { name: t("Inactive"), value: "inactive" }];
const schema = toTypedSchema(object({ first_name: string().nullable().max(100), last_name: string().nullable().max(100), email: string().nullable().email().max(255), phone: string().nullable().max(50), tax_id: string().required().max(50), tax_id_name: string().required().max(100), status: string().required().oneOf(["active", "inactive"]) }));
const { handleSubmit, errors, defineField, setErrors, submitCount } = useForm({ validationSchema: schema, initialValues: { first_name: props.customer?.first_name ?? "", last_name: props.customer?.last_name ?? "", email: props.customer?.email ?? "", phone: props.customer?.phone ?? "", tax_id: props.customer?.tax_id ?? "", tax_id_name: props.customer?.tax_id_name ?? "", status: props.customer?.status ?? "active" } });
const [firstName, firstNameAttrs] = defineField("first_name");
const [lastName, lastNameAttrs] = defineField("last_name");
const [email, emailAttrs] = defineField("email");
const [phone, phoneAttrs] = defineField("phone");
const [taxId, taxIdAttrs] = defineField("tax_id");
const [taxIdName, taxIdNameAttrs] = defineField("tax_id_name");
const [status, statusAttrs] = defineField("status");

const submit = handleSubmit((values) => {
  processing.value = true;
  const payload = { ...values, first_name: values.first_name || null, last_name: values.last_name || null, email: values.email || null, phone: values.phone || null };
  router[props.method](props.submitUrl, payload, { preserveScroll: true, onSuccess: () => { emit("saved", payload); toast.add({ severity: "success", summary: t("Success"), detail: props.method === "post" ? t("Customer created successfully") : t("Customer updated successfully"), life: 3000, group: props.toastGroup }); }, onError: (errs) => { setErrors(errs); toast.add({ severity: "error", summary: t("Error"), detail: t("Please review the errors in the form"), life: 3000, group: props.toastGroup }); void nextTick(() => document.querySelector<HTMLInputElement>(".p-invalid")?.focus()); }, onFinish: () => { processing.value = false; } });
});
</script>

<template>
  <div class="admin-form-page flex min-w-0 flex-1 flex-col">
    <AdminPageHeader v-if="listRoute === 'customers'" :title="title" :compact-title="compactTitle" class="mb-3">
      <template #actions>
        <Button
          v-if="backUrl" type="button" severity="secondary" text :aria-label="t('Back')" :disabled="processing"
          class="max-md:order-first max-md:size-[44px] max-md:shrink-0 max-md:p-0" @click="visitList(backUrl)"
        >
          <i class="fa fa-arrow-left" aria-hidden="true" />
          <span class="hidden md:inline">{{ t('Back') }}</span>
        </Button>
        <Button
          v-if="listUrl" type="button" severity="secondary" outlined :aria-label="t('View list')" :disabled="processing"
          class="max-md:ml-auto max-md:size-[44px] max-md:shrink-0 max-md:p-0" @click="visitList(listUrl)"
        >
          <i class="fa fa-list md:hidden" aria-hidden="true" />
          <span class="hidden md:inline">{{ t('View list') }}</span>
        </Button>
      </template>
    </AdminPageHeader>
    <div v-else class="mb-3 flex items-center gap-2">
      <Button
        v-if="backUrl" type="button" icon="fa fa-arrow-left" text severity="secondary" class="min-h-11 min-w-11"
        :aria-label="t('Back')" :disabled="processing" @click="visitList(backUrl)"
      />
      <h2 class="m-0 wrap-anywhere text-2xl font-bold">{{ title }}</h2>
    </div>
    <div class="flex flex-col gap-4">
      <Card>
        <template #title>{{ t("Customer Information") }}</template>
        <template #content>
          <div class="@container">
            <div class="grid gap-4 @md:grid-cols-2">
              <div class="flex flex-col gap-1">
                <label for="first_name">{{ t("First Name") }}</label>
                <InputText id="first_name" v-model="firstName" v-bind="firstNameAttrs" autocomplete="off" :class="{ 'p-invalid': submitCount > 0 && !!errors.first_name }" />
                <small v-if="submitCount > 0 && errors.first_name" class="text-red-400 dark:text-red-300">{{ errors.first_name }}</small>
              </div>
              <div class="flex flex-col gap-1">
                <label for="last_name">{{ t("Last Name") }}</label>
                <InputText id="last_name" v-model="lastName" v-bind="lastNameAttrs" autocomplete="off" :class="{ 'p-invalid': submitCount > 0 && !!errors.last_name }" />
                <small v-if="submitCount > 0 && errors.last_name" class="text-red-400 dark:text-red-300">{{ errors.last_name }}</small>
              </div>
              <div class="flex flex-col gap-1">
                <label for="email">{{ t("Email") }}</label>
                <InputText id="email" v-model="email" v-bind="emailAttrs" autocomplete="off" :class="{ 'p-invalid': submitCount > 0 && !!errors.email }" />
                <small v-if="submitCount > 0 && errors.email" class="text-red-400 dark:text-red-300">{{ errors.email }}</small>
              </div>
              <div class="flex flex-col gap-1">
                <label for="phone">{{ t("Phone") }}</label>
                <InputText id="phone" v-model="phone" v-bind="phoneAttrs" autocomplete="off" :class="{ 'p-invalid': submitCount > 0 && !!errors.phone }" />
                <small v-if="submitCount > 0 && errors.phone" class="text-red-400 dark:text-red-300">{{ errors.phone }}</small>
              </div>
            </div>
          </div>
        </template>
      </Card>
      <Card>
        <template #title>{{ t("Configuration") }}</template>
        <template #content>
          <div class="flex flex-col gap-1">
            <label for="status">{{ t("Status") }} <span class="text-red-500">*</span></label>
            <Select id="status" v-model="status" v-bind="statusAttrs" :options="statusOptions" option-label="name" option-value="value" :class="{ 'p-invalid': submitCount > 0 && !!errors.status }" />
            <small v-if="submitCount > 0 && errors.status" class="text-red-400 dark:text-red-300">{{ errors.status }}</small>
          </div>
        </template>
      </Card>
      <Card>
        <template #title>{{ t("Tax Information") }}</template>
        <template #content>
          <div class="flex flex-col gap-1">
            <label for="tax_id">{{ t("Tax ID") }}</label>
            <InputText id="tax_id" v-model="taxId" v-bind="taxIdAttrs" autocomplete="off" :class="{ 'p-invalid': submitCount > 0 && !!errors.tax_id }" />
            <small v-if="submitCount > 0 && errors.tax_id" class="text-red-400 dark:text-red-300">{{ errors.tax_id }}</small>
          </div>
          <div class="mt-4 flex flex-col gap-1">
            <label for="tax_id_name">{{ t("Tax ID Name") }}</label>
            <InputText id="tax_id_name" v-model="taxIdName" v-bind="taxIdNameAttrs" autocomplete="off" :class="{ 'p-invalid': submitCount > 0 && !!errors.tax_id_name }" />
            <small v-if="submitCount > 0 && errors.tax_id_name" class="text-red-400 dark:text-red-300">{{ errors.tax_id_name }}</small>
          </div>
        </template>
      </Card>
    </div>
    <div class="@container mt-auto">
      <hr class="my-4 border-t border-surface-200 dark:border-surface-700" />
      <div class="flex justify-end">
        <Button icon="fa fa-save" :label="t('Save')" class="min-h-12 w-full [--admin-control-min:3rem] @xl:w-1/2 @4xl:w-1/3" :loading="processing" @click="submit" />
      </div>
    </div>
  </div>
</template>
