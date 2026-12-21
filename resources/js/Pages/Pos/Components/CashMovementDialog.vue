<script setup lang="ts">
import { Button, Dialog, Select, InputText, useToast } from "primevue";
import Decimal from "decimal.js";
import { useForm } from "vee-validate";
import { toTypedSchema } from "@vee-validate/yup";
import { object, string } from "yup";
import { computed, nextTick, ref, watch } from "vue";
import { useI18n } from "vue-i18n";
import { cashDecimalPlaces, cashAmountText, useCashPrecision } from "@composables/useCashPrecision";
import { getPosRequestError, usePosClient } from "@composables/usePosClient";
import { useCurrencyFormatter } from "@/Composables/useCurrencyFormatter";
import { usePosStore } from "@/Composables/usePosStore";

const visible = defineModel<boolean>("visible", { default: false });
const { t } = useI18n();
const { amountRule, cashError } = useCashPrecision();
const toast = useToast();
const { currencyCode } = useCurrencyFormatter();
const posClient = usePosClient();
const posStore = usePosStore();
const operationError = ref("");
const typeOptions = computed(() => [
  { label: t("Cash In"), value: "cash_in" },
  { label: t("Cash Out"), value: "cash_out" },
]);
const schema = toTypedSchema(
  object({
    type: string().required(),
    amount: amountRule(t("Amount is required"))
      .test("minimum", t("Amount must be at least 0.01"), (value) => {
        if (!value || cashDecimalPlaces(value) === null) return true;
        return new Decimal(cashAmountText(value)).gte("0.01");
      }),
    reason: string().trim().required(t("Reason is required")).max(255, t("Reason must not exceed 255 characters")),
  }),
);
const { handleSubmit, defineField, errors, isSubmitting, resetForm, setErrors, submitCount } = useForm({
  validationSchema: schema,
  initialValues: { type: "cash_in", amount: "", reason: "" },
});
const [type, typeAttrs] = defineField("type");
const [amount, amountAttrs] = defineField("amount");
const [reason, reasonAttrs] = defineField("reason");

watch(visible, (isVisible) => {
  if (!isVisible) return;
  operationError.value = "";
  resetForm({ values: { type: "cash_in", amount: "", reason: "" } });
  nextTick(() => document.getElementById("pos-movement-type")?.focus());
});

const submit = handleSubmit(async (values) => {
  operationError.value = "";
  try {
    const session = await posClient.addMovement({
      type: values.type as "cash_in" | "cash_out",
      amount: cashAmountText(values.amount),
      reason: values.reason,
    });
    if (session.shift) posStore.setShift(session.shift);
    visible.value = false;
    toast.add({ severity: "success", summary: t("Success"), detail: t("Movement added successfully"), life: 3000, group: "pos" });
  } catch (error) {
    const { fields, message } = getPosRequestError(error);
    setErrors({
      amount: fields.amount && cashError(fields.amount),
      type: fields.type && cashError(fields.type),
      reason: fields.reason && cashError(fields.reason),
    });
    if (!Object.keys(fields).length) operationError.value = message ? cashError(message) : t("Unable to save movement");
  }
});
</script>

<template>
  <Dialog
    v-model:visible="visible"
    modal
    :header="t('Add Movement')"
    :style="{ width: '480px', maxHeight: 'calc(100dvh - 1rem)' }"
    :breakpoints="{ '768px': '98vw' }"
  >
    <div class="flex flex-col gap-4">
      <div class="flex flex-col gap-2">
        <label for="pos-movement-type">{{ t("Movement Type") }}</label>
        <Select
          input-id="pos-movement-type"
          v-model="type"
          v-bind="typeAttrs"
          :options="typeOptions"
          option-label="label"
          option-value="value"
          :invalid="!!errors.type"
          :aria-describedby="errors.type ? 'pos-movement-type-error' : undefined"
        />
        <small v-if="errors.type" id="pos-movement-type-error" class="text-red-600 dark:text-red-300">{{ errors.type }}</small>
      </div>
      <div class="flex flex-col gap-2">
        <label for="pos-movement-amount">{{ t("Amount") }} ({{ currencyCode }})</label>
        <InputText
          id="pos-movement-amount"
          v-model="amount"
          v-bind="amountAttrs"
          inputmode="decimal"
          :invalid="submitCount > 0 && !!errors.amount"
          :aria-describedby="submitCount > 0 && errors.amount ? 'pos-movement-amount-error' : undefined"
        />
        <small v-if="submitCount > 0 && errors.amount" id="pos-movement-amount-error" class="text-red-600 dark:text-red-300">
          {{ errors.amount }}
        </small>
      </div>
      <div class="flex flex-col gap-2">
        <label for="pos-movement-reason">{{ t("Reason") }}</label>
        <InputText id="pos-movement-reason" v-model="reason" v-bind="reasonAttrs" :invalid="!!errors.reason" :aria-describedby="errors.reason ? 'pos-movement-reason-error' : undefined" />
        <small v-if="errors.reason" id="pos-movement-reason-error" class="text-red-600 dark:text-red-300">{{ errors.reason }}</small>
      </div>
    </div>
    <p v-if="operationError" role="alert" class="text-sm text-red-600 dark:text-red-300">{{ operationError }}</p>
    <template #footer>
      <Button severity="secondary" :label="t('Cancel')" @click="visible = false" />
      <Button :label="t('Save')" :loading="isSubmitting" @click="submit" />
    </template>
  </Dialog>
</template>
