<script setup lang="ts">
import { Button, Card, Dialog, InputText, InputNumber, Message, Select, Tabs, Tab, TabList, TabPanel, TabPanels, useToast } from "primevue";

import { router } from "@inertiajs/vue3";
import { useI18n } from "vue-i18n";
import { useForm } from "vee-validate";
import { toTypedSchema } from "@vee-validate/yup";
import { object, string, number, type InferType } from "yup";
import { route } from "ziggy-js";
import AppLayout from "@layouts/admin.vue";
import { computed, nextTick, ref, shallowRef, useTemplateRef } from "vue";
import { useDatetimeFormatter } from "@composables/useDatetimeFormatter";
import type { SettingGrouped } from "@app-types/setting-types";

interface SettingsPageProps {
  settings: SettingGrouped & { general: Record<string, string> & { timezone: string } };
  timezoneVersion: number;
}

interface TimezoneConfirmation {
  from: string;
  to: string;
  version: number;
}

// Layout
defineOptions({ layout: AppLayout });
const props = defineProps<SettingsPageProps>();
const toast = useToast();
const { t, te } = useI18n();
const { formatZonedDatetime } = useDatetimeFormatter();

const supportedTimezones = Intl.supportedValuesOf("timeZone");
const activeTimezone = computed(() => props.settings.general.timezone);
const timezoneOptions = computed(() => [...new Set([activeTimezone.value, ...supportedTimezones])].map((tz) => ({
  label: tz.replace(/_/g, " "),
  value: tz,
})));

// Format options
const dateFormatOptions = [
  { label: "YYYY-MM-DD", value: "YYYY-MM-DD" },
  { label: "DD/MM/YYYY", value: "DD/MM/YYYY" },
  { label: "MM/DD/YYYY", value: "MM/DD/YYYY" },
  { label: "DD-MM-YYYY", value: "DD-MM-YYYY" },
];

const datetimeFormatOptions = [
  { label: "YYYY-MM-DD HH:mm", value: "YYYY-MM-DD HH:mm" },
  { label: "DD/MM/YYYY HH:mm", value: "DD/MM/YYYY HH:mm" },
  { label: "MM/DD/YYYY HH:mm", value: "MM/DD/YYYY HH:mm" },
  { label: "DD-MM-YYYY HH:mm", value: "DD-MM-YYYY HH:mm" },
];

const activeTab = ref("general");

// ─── General Form ──────────────────────────────────────────────────────────

const generalRules = object({
  business_name: string().required().max(100),
  business_address: string().nullable().optional().max(500),
  business_phone: string().nullable().optional().max(30),
  timezone: string().required(),
  date_format: string().required(),
  datetime_format: string().required(),
});
type GeneralSettingsValues = InferType<typeof generalRules>;

const generalForm = useTemplateRef<HTMLFormElement>("generalForm");
const generalSaving = shallowRef(false);
const generalSaveError = shallowRef("");
const pendingTimezoneSave = shallowRef<{
  values: GeneralSettingsValues;
  confirmation: TimezoneConfirmation;
  instant: string;
} | null>(null);

const {
  handleSubmit: handleSubmitGeneral,
  errors: generalErrors,
  defineField: generalDefineField,
  setErrors: generalSetErrors,
  submitCount: generalSubmitCount,
} = useForm({
  validationSchema: toTypedSchema(generalRules),
  validateOnMount: false,
  initialValues: {
    business_name: props.settings.general?.business_name ?? "My Store",
    business_address: props.settings.general?.business_address ?? "",
    business_phone: props.settings.general?.business_phone ?? "",
    timezone: activeTimezone.value,
    date_format: props.settings.general?.date_format ?? "YYYY-MM-DD",
    datetime_format: props.settings.general?.datetime_format ?? "YYYY-MM-DD HH:mm",
  },
});

const [generalBusinessName, generalBusinessNameAttrs] = generalDefineField("business_name");
const [generalBusinessAddress, generalBusinessAddressAttrs] = generalDefineField("business_address");
const [generalBusinessPhone, generalBusinessPhoneAttrs] = generalDefineField("business_phone");
const [generalTimezone, generalTimezoneAttrs] = generalDefineField("timezone");
const [generalDateFormat, generalDateFormatAttrs] = generalDefineField("date_format");
const [generalDatetimeFormat, generalDatetimeFormatAttrs] = generalDefineField("datetime_format");

function notifyGeneralFieldErrors(count: number) {
  toast.add({ severity: "error", summary: t("{count} fields need attention", count), life: 3000 });
  nextTick(() => generalForm.value?.querySelector<HTMLElement>("[aria-invalid='true']")?.focus());
}

function saveGeneral(values: GeneralSettingsValues, confirmation?: TimezoneConfirmation) {
  generalSaveError.value = "";
  // The server requires the zone and rejects a stale value without confirmation.
  const data = confirmation ? { ...values, timezone_confirmation: { ...confirmation } } : { ...values };

  router.put(route("settings.general.update"), data, {
    preserveScroll: true,
    onStart: () => { generalSaving.value = true; },
    onFinish: () => {
      generalSaving.value = false;
      nextTick(() => {
        if (document.activeElement === document.body) generalForm.value?.querySelector<HTMLElement>("button[type='submit']")?.focus();
      });
    },
    onSuccess: () => {
      toast.add({
        severity: "success",
        summary: t("Saved"),
        detail: t("Settings updated successfully"),
        life: 3000,
      });
    },
    onError: (errors) => {
      const fieldErrors: Record<string, string> = {};
      for (const [field, message] of Object.entries(errors)) {
        const text = te(message) ? t(message) : message;
        if (field === "settings" || field === "body") {
          generalSaveError.value = text;
        } else if (field === "timezone_confirmation" || field.startsWith("timezone_confirmation.")) {
          fieldErrors.timezone ??= text;
        } else {
          fieldErrors[field] = text;
        }
      }
      generalSetErrors(fieldErrors);
      const count = Object.keys(fieldErrors).length;
      if (count) notifyGeneralFieldErrors(count);
      else if (generalSaveError.value) toast.add({ severity: "error", summary: t("Error"), detail: generalSaveError.value, life: 3000 });
    },
  });
}

const onSubmitGeneral = handleSubmitGeneral((values) => {
  if (generalSaving.value || pendingTimezoneSave.value) return;

  const from = activeTimezone.value;
  if (values.timezone === from) {
    saveGeneral(values);
    return;
  }

  // PrimeVue restores focus to the active control when its dialog closes.
  generalForm.value?.querySelector<HTMLElement>("button[type='submit']")?.focus();
  pendingTimezoneSave.value = {
    values,
    confirmation: { from, to: values.timezone, version: props.timezoneVersion },
    instant: new Date().toISOString(),
  };
}, ({ errors }) => notifyGeneralFieldErrors(Object.keys(errors).length));

function cancelTimezoneChange() {
  pendingTimezoneSave.value = null;
}

function confirmTimezoneChange() {
  const pending = pendingTimezoneSave.value;
  if (!pending || generalSaving.value) return;

  // Consume the snapshot once. Any retry requires a new comparison and explicit confirmation.
  pendingTimezoneSave.value = null;
  saveGeneral(pending.values, pending.confirmation);
}

// ─── Tax Form ──────────────────────────────────────────────────────────────

const taxSchema = toTypedSchema(
  object({
    tax_rate: number().required().min(0).max(100),
  }),
);

const {
  handleSubmit: handleSubmitTax,
  errors: taxErrors,
  defineField: taxDefineField,
  isSubmitting: taxIsSubmitting,
  setErrors: taxSetErrors,
  submitCount: taxSubmitCount,
} = useForm({
  validationSchema: taxSchema,
  validateOnMount: false,
  initialValues: {
    tax_rate: parseFloat(props.settings.tax?.tax_rate ?? "0") || 0,
  },
});

const [taxTaxRate, taxTaxRateAttrs] = taxDefineField("tax_rate");

const onSubmitTax = handleSubmitTax((values) => {
  router.put(route("settings.tax.update"), values, {
    preserveScroll: true,
    onSuccess: () => {
      toast.add({
        severity: "success",
        summary: t("Saved"),
        detail: t("Settings updated successfully"),
        life: 3000,
      });
    },
    onError: (errors) => {
      taxSetErrors(errors);
      toast.add({
        severity: "error",
        summary: t("Error"),
        detail: t("An unexpected error occurred."),
        life: 3000,
      });
    },
  });
});

// ─── Finance Form ──────────────────────────────────────────────────────────

const currencyOptions = [
  { label: "USD ($)", value: "USD" },
  { label: "EUR (€)", value: "EUR" },
  { label: "MXN ($)", value: "MXN" },
  { label: "COP ($)", value: "COP" },
  { label: "BOB (Bs)", value: "BOB" },
];

const financeSchema = toTypedSchema(
  object({
    currency: string().required(),
    currency_symbol: string().required().max(5),
    decimal_precision: number().required().min(0).max(6),
  }),
);

const {
  handleSubmit: handleSubmitFinance,
  errors: financeErrors,
  defineField: financeDefineField,
  isSubmitting: financeIsSubmitting,
  setErrors: financeSetErrors,
  submitCount: financeSubmitCount,
} = useForm({
  validationSchema: financeSchema,
  validateOnMount: false,
  initialValues: {
    currency: props.settings.finance?.currency ?? "USD",
    currency_symbol: props.settings.finance?.currency_symbol ?? "$",
    decimal_precision: parseInt(props.settings.finance?.decimal_precision ?? "2", 10),
  },
});

const [financeCurrency, financeCurrencyAttrs] = financeDefineField("currency");
const [financeCurrencySymbol, financeCurrencySymbolAttrs] = financeDefineField("currency_symbol");
const [financeDecimalPrecision, financeDecimalPrecisionAttrs] = financeDefineField("decimal_precision");

const onSubmitFinance = handleSubmitFinance((values) => {
  router.put(route("settings.finance.update"), values, {
    preserveScroll: true,
    onSuccess: () => {
      toast.add({
        severity: "success",
        summary: t("Saved"),
        detail: t("Settings updated successfully"),
        life: 3000,
      });
    },
    onError: (errors) => {
      financeSetErrors(errors);
      toast.add({
        severity: "error",
        summary: t("Error"),
        detail: t("An unexpected error occurred."),
        life: 3000,
      });
    },
  });
});
</script>

<template>
  <div class="max-w-5xl mx-auto">
    <div class="flex justify-between mb-3">
      <h4 class="text-2xl font-bold flex items-center m-0">
        {{ t("Settings") }}
      </h4>
    </div>

    <Card>
      <template #content>
        <Tabs v-model:value="activeTab">
          <TabList
            :pt="{
              activeBar: {
                class: 'border-2 border-primary',
              },
            }"
          >
            <Tab
              value="general"
              :pt="{
                root: ({ context }: any) => ({
                  class: [{ 'bg-primary-50 !rounded-t-lg dark:bg-primary-900': context.active }],
                }),
              }"
            >
              {{ t("General") }}
            </Tab>
            <Tab
              value="tax"
              :pt="{
                root: ({ context }: any) => ({
                  class: [{ 'bg-primary-50 !rounded-t-lg dark:bg-primary-900': context.active }],
                }),
              }"
            >
              {{ t("Tax") }}
            </Tab>
            <Tab
              value="finance"
              :pt="{
                root: ({ context }: any) => ({
                  class: [{ 'bg-primary-50 !rounded-t-lg dark:bg-primary-900': context.active }],
                }),
              }"
            >
              {{ t("Finance") }}
            </Tab>
          </TabList>
          <TabPanels>
            <TabPanel value="general">
              <form ref="generalForm" class="space-y-4" @submit.prevent="onSubmitGeneral">
                <p class="text-sm text-surface-600 dark:text-surface-400">{{ t("Fields marked * are required.") }}</p>
                <div class="grid grid-cols-1 gap-4 md:grid-cols-2">
                  <div class="flex min-w-0 flex-col gap-2">
                    <label for="business_name">{{ t("Business Name") }} <span aria-hidden="true">*</span></label>
                    <InputText
                      id="business_name"
                      v-model="generalBusinessName"
                      v-bind="generalBusinessNameAttrs"
                      autocomplete="off"
                      aria-required="true"
                      :invalid="generalSubmitCount > 0 && !!generalErrors.business_name"
                      :aria-describedby="generalSubmitCount > 0 && generalErrors.business_name ? 'business-name-error' : undefined"
                    />
                    <Message v-if="generalSubmitCount > 0 && generalErrors.business_name" id="business-name-error" severity="error" variant="simple" icon="fa fa-circle-exclamation">
                      {{ generalErrors.business_name }}
                    </Message>
                  </div>

                  <div class="flex min-w-0 flex-col gap-2">
                    <label for="business_phone">{{ t("Business Phone") }}</label>
                    <InputText
                      id="business_phone"
                      v-model="generalBusinessPhone"
                      v-bind="generalBusinessPhoneAttrs"
                      type="tel"
                      autocomplete="off"
                      :invalid="generalSubmitCount > 0 && !!generalErrors.business_phone"
                      :aria-describedby="generalSubmitCount > 0 && generalErrors.business_phone ? 'business-phone-error' : undefined"
                    />
                    <Message v-if="generalSubmitCount > 0 && generalErrors.business_phone" id="business-phone-error" severity="error" variant="simple" icon="fa fa-circle-exclamation">
                      {{ generalErrors.business_phone }}
                    </Message>
                  </div>

                  <div class="flex min-w-0 flex-col gap-2 md:col-span-2">
                    <label for="business_address">{{ t("Business Address") }}</label>
                    <InputText
                      id="business_address"
                      v-model="generalBusinessAddress"
                      v-bind="generalBusinessAddressAttrs"
                      autocomplete="off"
                      :invalid="generalSubmitCount > 0 && !!generalErrors.business_address"
                      :aria-describedby="generalSubmitCount > 0 && generalErrors.business_address ? 'business-address-error' : undefined"
                    />
                    <Message v-if="generalSubmitCount > 0 && generalErrors.business_address" id="business-address-error" severity="error" variant="simple" icon="fa fa-circle-exclamation">
                      {{ generalErrors.business_address }}
                    </Message>
                  </div>

                  <div class="flex min-w-0 flex-col gap-2">
                    <label id="timezone-label" for="timezone">{{ t("Timezone") }} <span aria-hidden="true">*</span></label>
                    <Select
                      v-model="generalTimezone"
                      v-bind="generalTimezoneAttrs"
                      input-id="timezone"
                      aria-labelledby="timezone-label"
                      :options="timezoneOptions"
                      option-label="label"
                      option-value="value"
                      filter
                      :placeholder="t('Select timezone')"
                      :invalid="generalSubmitCount > 0 && !!generalErrors.timezone"
                      :pt="{
                        label: {
                          'aria-required': 'true',
                          'aria-describedby': generalSubmitCount > 0 && generalErrors.timezone ? 'active-timezone timezone-error' : 'active-timezone',
                        },
                        pcFilter: { root: { 'aria-label': t('Search timezones') } },
                      }"
                    />
                    <p id="active-timezone" class="text-sm text-surface-600 dark:text-surface-400">
                      {{ t("Current business timezone: {zone}", { zone: activeTimezone }) }}
                    </p>
                    <Message v-if="generalSubmitCount > 0 && generalErrors.timezone" id="timezone-error" severity="error" variant="simple" icon="fa fa-circle-exclamation">
                      {{ generalErrors.timezone }}
                    </Message>
                  </div>

                  <div class="flex min-w-0 flex-col gap-2">
                    <label id="date-format-label" for="date_format">{{ t("Date Format") }} <span aria-hidden="true">*</span></label>
                    <Select
                      v-model="generalDateFormat"
                      v-bind="generalDateFormatAttrs"
                      input-id="date_format"
                      aria-labelledby="date-format-label"
                      :options="dateFormatOptions"
                      option-label="label"
                      option-value="value"
                      :placeholder="t('Select date format')"
                      :invalid="generalSubmitCount > 0 && !!generalErrors.date_format"
                      :pt="{ label: { 'aria-required': 'true', 'aria-describedby': generalSubmitCount > 0 && generalErrors.date_format ? 'date-format-error' : undefined } }"
                    />
                    <Message v-if="generalSubmitCount > 0 && generalErrors.date_format" id="date-format-error" severity="error" variant="simple" icon="fa fa-circle-exclamation">
                      {{ generalErrors.date_format }}
                    </Message>
                  </div>

                  <div class="flex min-w-0 flex-col gap-2">
                    <label id="datetime-format-label" for="datetime_format">{{ t("Datetime Format") }} <span aria-hidden="true">*</span></label>
                    <Select
                      v-model="generalDatetimeFormat"
                      v-bind="generalDatetimeFormatAttrs"
                      input-id="datetime_format"
                      aria-labelledby="datetime-format-label"
                      :options="datetimeFormatOptions"
                      option-label="label"
                      option-value="value"
                      :placeholder="t('Select datetime format')"
                      :invalid="generalSubmitCount > 0 && !!generalErrors.datetime_format"
                      :pt="{ label: { 'aria-required': 'true', 'aria-describedby': generalSubmitCount > 0 && generalErrors.datetime_format ? 'datetime-format-error' : undefined } }"
                    />
                    <Message v-if="generalSubmitCount > 0 && generalErrors.datetime_format" id="datetime-format-error" severity="error" variant="simple" icon="fa fa-circle-exclamation">
                      {{ generalErrors.datetime_format }}
                    </Message>
                  </div>
                </div>

                <Message v-if="generalSaveError" severity="error" icon="fa fa-circle-exclamation">
                  {{ generalSaveError }}
                </Message>
                <hr class="my-4 border-surface-300 dark:border-surface-700" />
                <div class="@container flex justify-end">
                  <Button
                    type="submit"
                    :label="generalSaving ? t('Saving…') : t('Save')"
                    icon="fa fa-save"
                    class="[--admin-control-min:3rem] w-full @xl:w-1/2 @4xl:w-1/3"
                    :loading="generalSaving"
                    :disabled="generalSaving"
                  />
                </div>
              </form>
            </TabPanel>

            <TabPanel value="tax">
              <form @submit.prevent="onSubmitTax" class="space-y-4">
                <div class="grid grid-cols-12 gap-4">
                  <div class="col-span-12 md:col-span-6">
                    <div class="flex flex-col gap-2 mb-3">
                      <label for="tax_rate">{{ t("Tax Rate (%)") }}</label>
                      <InputNumber
                        id="tax_rate"
                        v-model="taxTaxRate"
                        v-bind="taxTaxRateAttrs"
                        :min="0"
                        :max="100"
                        :min-fraction-digits="0"
                        :max-fraction-digits="2"
                        suffix=" %"
                        class="w-full"
                        :class="{ 'p-invalid': taxSubmitCount > 0 && !!taxErrors.tax_rate }"
                      />
                      <small class="text-gray-500">{{ t("Applied to all sales transactions") }}</small>
                      <small v-if="taxSubmitCount > 0 && taxErrors.tax_rate" class="text-red-400 dark:text-red-300">
                        {{ taxErrors.tax_rate }}
                      </small>
                    </div>
                  </div>
                </div>

                <div class="flex justify-end mt-4">
                  <Button type="submit" :label="t('Save')" icon="fa fa-save" class="uppercase" raised :loading="taxIsSubmitting" />
                </div>
              </form>
            </TabPanel>

            <TabPanel value="finance">
              <form @submit.prevent="onSubmitFinance" class="space-y-4">
                <div class="grid grid-cols-12 gap-4">
                  <div class="col-span-12 md:col-span-6">
                    <div class="flex flex-col gap-2 mb-3">
                      <label for="currency">{{ t("Currency Code") }}</label>
                      <Select
                        id="currency"
                        v-model="financeCurrency"
                        v-bind="financeCurrencyAttrs"
                        :options="currencyOptions"
                        option-label="label"
                        option-value="value"
                        :placeholder="t('Select currency')"
                        :class="{ 'p-invalid': financeSubmitCount > 0 && !!financeErrors.currency }"
                      />
                      <small v-if="financeSubmitCount > 0 && financeErrors.currency" class="text-red-400 dark:text-red-300">
                        {{ financeErrors.currency }}
                      </small>
                    </div>
                  </div>

                  <div class="col-span-12 md:col-span-6">
                    <div class="flex flex-col gap-2 mb-3">
                      <label for="currency_symbol">{{ t("Currency Symbol") }}</label>
                      <InputText
                        id="currency_symbol"
                        v-model="financeCurrencySymbol"
                        v-bind="financeCurrencySymbolAttrs"
                        autocomplete="off"
                        :class="{ 'p-invalid': financeSubmitCount > 0 && !!financeErrors.currency_symbol }"
                      />
                      <small v-if="financeSubmitCount > 0 && financeErrors.currency_symbol" class="text-red-400 dark:text-red-300">
                        {{ financeErrors.currency_symbol }}
                      </small>
                    </div>
                  </div>

                  <div class="col-span-12 md:col-span-6">
                    <div class="flex flex-col gap-2 mb-3">
                      <label for="decimal_precision">{{ t("Decimal Precision") }}</label>
                      <InputNumber
                        id="decimal_precision"
                        v-model="financeDecimalPrecision"
                        v-bind="financeDecimalPrecisionAttrs"
                        :min="0"
                        :max="6"
                        class="w-full"
                        :class="{ 'p-invalid': financeSubmitCount > 0 && !!financeErrors.decimal_precision }"
                      />
                      <small class="text-gray-500">{{ t("Applied to all monetary values") }}</small>
                      <small v-if="financeSubmitCount > 0 && financeErrors.decimal_precision" class="text-red-400 dark:text-red-300">
                        {{ financeErrors.decimal_precision }}
                      </small>
                    </div>
                  </div>
                </div>

                <div class="flex justify-end mt-4">
                  <Button type="submit" :label="t('Save')" icon="fa fa-save" class="uppercase" raised :loading="financeIsSubmitting" />
                </div>
              </form>
            </TabPanel>
          </TabPanels>
        </Tabs>
      </template>
    </Card>

    <Dialog
      :visible="pendingTimezoneSave !== null"
      modal
      :header="t('Change business timezone?')"
      :draggable="false"
      :closable="false"
      class="w-[min(30rem,calc(100vw-2rem))]"
      aria-describedby="timezone-change-consequence"
      @update:visible="cancelTimezoneChange"
    >
      <p id="timezone-change-consequence">
        {{ t("The business timezone changes when you confirm, if all cash register shifts are closed. Both times below show the same instant.") }}
      </p>
      <dl v-if="pendingTimezoneSave" class="mt-4 grid gap-3">
        <div>
          <dt class="text-sm text-surface-600 dark:text-surface-400">{{ t("Current timezone") }}</dt>
          <dd class="wrap-anywhere font-medium tabular-nums">
            <time :datetime="pendingTimezoneSave.instant">
              {{ formatZonedDatetime(pendingTimezoneSave.instant, pendingTimezoneSave.confirmation.from, pendingTimezoneSave.values.datetime_format) }}
            </time>
          </dd>
        </div>
        <div>
          <dt class="text-sm text-surface-600 dark:text-surface-400">{{ t("New timezone") }}</dt>
          <dd class="wrap-anywhere font-medium tabular-nums">
            <time :datetime="pendingTimezoneSave.instant">
              {{ formatZonedDatetime(pendingTimezoneSave.instant, pendingTimezoneSave.confirmation.to, pendingTimezoneSave.values.datetime_format) }}
            </time>
          </dd>
        </div>
      </dl>
      <template #footer>
        <div class="grid w-full gap-2 sm:flex sm:justify-end">
          <Button type="button" :label="t('Cancel')" severity="secondary" outlined autofocus @click="cancelTimezoneChange" />
          <Button type="button" :label="t('Confirm timezone change')" @click="confirmTimezoneChange" />
        </div>
      </template>
    </Dialog>
  </div>
</template>
