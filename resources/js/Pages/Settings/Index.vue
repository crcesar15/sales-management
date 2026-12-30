<script setup lang="ts">
import { Button, Card, Dialog, InputText, InputNumber, Message, Select, Tabs, Tab, TabList, TabPanel, TabPanels, useToast } from "primevue";

import { router } from "@inertiajs/vue3";
import { useI18n } from "vue-i18n";
import { useForm } from "vee-validate";
import { toTypedSchema } from "@vee-validate/yup";
import { object, string, number, type InferType } from "yup";
import { route } from "ziggy-js";
import SettingsFormActions from "./Components/SettingsFormActions.vue";
import AppLayout from "@layouts/admin.vue";
import AdminPageHeader from "@layouts/Components/AdminPageHeader.vue";
import { type Ref, computed, nextTick, ref, shallowRef, useTemplateRef } from "vue";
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
const { t: settingsText } = useI18n({
  useScope: "local",
  messages: {
    es: { "Applies to new sales.": "Se aplica a las ventas nuevas." },
    en: { "Applies to new sales.": "Applies to new sales." },
  },
});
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

function notifyFieldErrors(form: HTMLFormElement | null, count: number) {
  toast.add({ severity: "error", summary: t("{count} fields need attention", count), life: 3000 });
  nextTick(() => form?.querySelector<HTMLElement>("input[aria-invalid='true'], [role='combobox'][aria-invalid='true']")?.focus());
}

function submitSettings(
  url: string,
  data: Parameters<typeof router.put>[1],
  form: HTMLFormElement | null,
  saving: Ref<boolean>,
  saveError: Ref<string>,
  setErrors: (fields: Record<string, string>) => void,
) {
  if (saving.value) return;
  const submittedTab = activeTab.value;
  saveError.value = "";
  saving.value = true;
  router.put(url, data, {
    preserveScroll: true,
    onFinish: () => {
      saving.value = false;
      nextTick(() => {
        if (document.activeElement === document.body) form?.querySelector<HTMLElement>("button[type='submit']")?.focus();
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
          saveError.value = text;
        } else if (field === "timezone_confirmation" || field.startsWith("timezone_confirmation.")) {
          fieldErrors.timezone ??= text;
        } else {
          fieldErrors[field] = text;
        }
      }
      setErrors(fieldErrors);
      const count = Object.keys(fieldErrors).length;
      if (count) {
        activeTab.value = submittedTab;
        notifyFieldErrors(form, count);
      } else if (saveError.value) {
        toast.add({ severity: "error", summary: t("Error"), detail: saveError.value, life: 3000 });
      }
    },
  });
}

function saveGeneral(values: GeneralSettingsValues, confirmation?: TimezoneConfirmation) {
  // The server requires the zone and rejects a stale value without confirmation.
  const data = confirmation ? { ...values, timezone_confirmation: { ...confirmation } } : { ...values };

  submitSettings(route("settings.general.update"), data, generalForm.value, generalSaving, generalSaveError, generalSetErrors);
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
}, ({ errors }) => notifyFieldErrors(generalForm.value, Object.keys(errors).length));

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

const taxForm = useTemplateRef<HTMLFormElement>("taxForm");
const taxSaving = shallowRef(false);
const taxSaveError = shallowRef("");

const onSubmitTax = handleSubmitTax(
  (values) => submitSettings(route("settings.tax.update"), values, taxForm.value, taxSaving, taxSaveError, taxSetErrors),
  ({ errors }) => notifyFieldErrors(taxForm.value, Object.keys(errors).length),
);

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

const financeForm = useTemplateRef<HTMLFormElement>("financeForm");
const financeSaving = shallowRef(false);
const financeSaveError = shallowRef("");

const onSubmitFinance = handleSubmitFinance(
  (values) => submitSettings(route("settings.finance.update"), values, financeForm.value, financeSaving, financeSaveError, financeSetErrors),
  ({ errors }) => notifyFieldErrors(financeForm.value, Object.keys(errors).length),
);
</script>

<template>
  <div class="admin-form-page mx-auto flex w-full max-w-5xl flex-1 flex-col gap-4">
    <AdminPageHeader title-id="settings-heading" :title="t('Settings')" :compact-title="t('Settings')" />

    <Card class="flex-1" :pt="{ body: { class: 'flex-1' }, content: { class: 'flex flex-1 flex-col' } }">
      <template #content>
        <Tabs v-model:value="activeTab" class="flex flex-1 flex-col">
          <TabList :pt="{ tabList: { 'aria-labelledby': 'settings-heading' } }">
            <Tab value="general" class="min-h-12 min-w-0 flex-auto justify-center px-1! whitespace-normal! wrap-anywhere sm:flex-none sm:px-4!">{{ t("General") }}</Tab>
            <Tab value="tax" class="min-h-12 min-w-0 flex-auto justify-center px-1! whitespace-normal! wrap-anywhere sm:flex-none sm:px-4!">{{ t("Tax") }}</Tab>
            <Tab value="finance" class="min-h-12 min-w-0 flex-auto justify-center px-1! whitespace-normal! wrap-anywhere sm:flex-none sm:px-4!">{{ t("Finance") }}</Tab>
          </TabList>
          <TabPanels class="flex flex-1 flex-col px-0! pb-0!">
            <TabPanel value="general" class="flex flex-1 flex-col">
              <form ref="generalForm" class="@container flex flex-1 flex-col gap-4" @submit.prevent="onSubmitGeneral">
                <p class="text-sm text-surface-600 dark:text-surface-400">{{ t("Fields marked * are required.") }}</p>
                <div class="grid grid-cols-1 gap-4 @xl:grid-cols-2">
                  <div class="flex min-w-0 flex-col gap-2">
                    <label class="text-sm font-medium" for="business_name">{{ t("Business Name") }} <span aria-hidden="true">*</span></label>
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
                    <label class="text-sm font-medium" for="business_phone">{{ t("Business Phone") }}</label>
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

                  <div class="flex min-w-0 flex-col gap-2 @xl:col-span-2">
                    <label class="text-sm font-medium" for="business_address">{{ t("Business Address") }}</label>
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

                  <div class="flex min-w-0 flex-col gap-2 @xl:col-span-2">
                    <label class="text-sm font-medium" id="timezone-label" for="timezone">{{ t("Timezone") }} <span aria-hidden="true">*</span></label>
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
                    <p id="active-timezone" class="wrap-anywhere text-sm text-surface-600 dark:text-surface-400">
                      {{ t("Current business timezone: {zone}", { zone: activeTimezone }) }}
                    </p>
                    <Message v-if="generalSubmitCount > 0 && generalErrors.timezone" id="timezone-error" severity="error" variant="simple" icon="fa fa-circle-exclamation">
                      {{ generalErrors.timezone }}
                    </Message>
                  </div>

                  <div class="flex min-w-0 flex-col gap-2">
                    <label class="text-sm font-medium" id="date-format-label" for="date_format">{{ t("Date Format") }} <span aria-hidden="true">*</span></label>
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
                    <label class="text-sm font-medium" id="datetime-format-label" for="datetime_format">{{ t("Datetime Format") }} <span aria-hidden="true">*</span></label>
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

                <SettingsFormActions :saving="generalSaving" :error="generalSaveError" />
              </form>
            </TabPanel>

            <TabPanel value="tax" class="flex flex-1 flex-col">
              <form ref="taxForm" class="@container flex flex-1 flex-col gap-4" @submit.prevent="onSubmitTax">
                <p class="text-sm text-surface-600 dark:text-surface-400">{{ t("Fields marked * are required.") }}</p>
                <div class="grid grid-cols-1 gap-4 @xl:grid-cols-2">
                  <div class="flex min-w-0 flex-col gap-2">
                    <label class="text-sm font-medium" for="tax_rate">{{ t("Tax Rate (%)") }} <span aria-hidden="true">*</span></label>
                    <InputNumber
                      input-id="tax_rate"
                      v-model="taxTaxRate"
                      v-bind="taxTaxRateAttrs"
                      :min="0"
                      :max="100"
                      :min-fraction-digits="0"
                      :max-fraction-digits="2"
                      suffix=" %"
                      class="w-full"
                      :invalid="taxSubmitCount > 0 && !!taxErrors.tax_rate"
                      :pt="{ pcInputText: { root: { 'aria-required': 'true', 'aria-describedby': taxSubmitCount > 0 && taxErrors.tax_rate ? 'tax-rate-help tax-rate-error' : 'tax-rate-help' } } }"
                    />
                    <p id="tax-rate-help" class="text-sm text-surface-600 dark:text-surface-400">{{ settingsText("Applies to new sales.") }}</p>
                    <Message v-if="taxSubmitCount > 0 && taxErrors.tax_rate" id="tax-rate-error" severity="error" variant="simple" icon="fa fa-circle-exclamation">
                      {{ taxErrors.tax_rate }}
                    </Message>
                  </div>
                </div>

                <SettingsFormActions :saving="taxSaving" :error="taxSaveError" />
              </form>
            </TabPanel>

            <TabPanel value="finance" class="flex flex-1 flex-col">
              <form ref="financeForm" class="@container flex flex-1 flex-col gap-4" @submit.prevent="onSubmitFinance">
                <p class="text-sm text-surface-600 dark:text-surface-400">{{ t("Fields marked * are required.") }}</p>
                <div class="grid grid-cols-1 gap-4 @xl:grid-cols-2">
                  <div class="flex min-w-0 flex-col gap-2">
                    <label class="text-sm font-medium" id="currency-label" for="currency">{{ t("Currency Code") }} <span aria-hidden="true">*</span></label>
                    <Select
                      input-id="currency"
                      aria-labelledby="currency-label"
                      v-model="financeCurrency"
                      v-bind="financeCurrencyAttrs"
                      :options="currencyOptions"
                      option-label="label"
                      option-value="value"
                      :placeholder="t('Select currency')"
                      :invalid="financeSubmitCount > 0 && !!financeErrors.currency"
                      :pt="{ label: { 'aria-required': 'true', 'aria-describedby': financeSubmitCount > 0 && financeErrors.currency ? 'currency-error' : undefined } }"
                    />
                    <Message v-if="financeSubmitCount > 0 && financeErrors.currency" id="currency-error" severity="error" variant="simple" icon="fa fa-circle-exclamation">
                      {{ financeErrors.currency }}
                    </Message>
                  </div>

                  <div class="flex min-w-0 flex-col gap-2">
                    <label class="text-sm font-medium" for="currency_symbol">{{ t("Currency Symbol") }} <span aria-hidden="true">*</span></label>
                    <InputText
                      id="currency_symbol"
                      v-model="financeCurrencySymbol"
                      v-bind="financeCurrencySymbolAttrs"
                      autocomplete="off"
                      :invalid="financeSubmitCount > 0 && !!financeErrors.currency_symbol"
                      aria-required="true"
                      :aria-describedby="financeSubmitCount > 0 && financeErrors.currency_symbol ? 'currency-symbol-error' : undefined"
                    />
                    <Message v-if="financeSubmitCount > 0 && financeErrors.currency_symbol" id="currency-symbol-error" severity="error" variant="simple" icon="fa fa-circle-exclamation">
                      {{ financeErrors.currency_symbol }}
                    </Message>
                  </div>

                  <div class="flex min-w-0 flex-col gap-2">
                    <label class="text-sm font-medium" for="decimal_precision">{{ t("Decimal Precision") }} <span aria-hidden="true">*</span></label>
                    <InputNumber
                      input-id="decimal_precision"
                      v-model="financeDecimalPrecision"
                      v-bind="financeDecimalPrecisionAttrs"
                      :min="0"
                      :max="6"
                      class="w-full"
                      :invalid="financeSubmitCount > 0 && !!financeErrors.decimal_precision"
                      :pt="{ pcInputText: { root: { 'aria-required': 'true', 'aria-describedby': financeSubmitCount > 0 && financeErrors.decimal_precision ? 'decimal-precision-help decimal-precision-error' : 'decimal-precision-help' } } }"
                    />
                    <p id="decimal-precision-help" class="text-sm text-surface-600 dark:text-surface-400">{{ t("Applied to all monetary values") }}</p>
                    <Message v-if="financeSubmitCount > 0 && financeErrors.decimal_precision" id="decimal-precision-error" severity="error" variant="simple" icon="fa fa-circle-exclamation">
                      {{ financeErrors.decimal_precision }}
                    </Message>
                  </div>
                </div>

                <SettingsFormActions :saving="financeSaving" :error="financeSaveError" />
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
