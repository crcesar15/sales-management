<script setup lang="ts">
import { Dialog, Select, InputText, Button, useToast, Textarea } from "primevue";
import { useForm } from "vee-validate";
import { toTypedSchema } from "@vee-validate/yup";
import { object, string } from "yup";
import Decimal from "decimal.js";
import { router } from "@inertiajs/vue3";
import { route } from "ziggy-js";
import { watch, nextTick, computed, ref } from "vue";
import { useI18n } from "vue-i18n";
import { cashDecimalPlaces, cashAmountText, useCashPrecision } from "@composables/useCashPrecision";
import { useCurrencyFormatter } from "@/Composables/useCurrencyFormatter";

const props = defineProps<{
  visible: boolean;
  shiftId: number;
}>();

const emit = defineEmits<{
  (e: "update:visible", value: boolean): void;
  (e: "movement-added"): void;
}>();

const { currencyCode } = useCurrencyFormatter();
const toast = useToast();
const { t } = useI18n();
const { amountRule, cashError } = useCashPrecision();

const typeOptions = computed(() => [
  { label: t("Cash In"), value: "cash_in" },
  { label: t("Cash Out"), value: "cash_out" },
]);

const operationError = ref("");
const schema = toTypedSchema(
  object({
    type: string().required(t("Movement type is required")),
    amount: amountRule(t("Amount is required"))
      .test("minimum", t("Amount must be at least 0.01"), (value) => {
        if (!value || cashDecimalPlaces(value) === null) return true;
        return new Decimal(cashAmountText(value)).gte("0.01");
      }),
    reason: string().required(t("Reason is required")).max(255, t("Reason must not exceed 255 characters")),
  }),
);

const { handleSubmit, errors, defineField, isSubmitting, setErrors, resetForm, submitCount } = useForm({
  validationSchema: schema,
  validateOnMount: false,
  initialValues: {
    type: "cash_in",
    amount: "",
    reason: "",
  },
});

const [type, typeAttrs] = defineField("type");
const [amount, amountAttrs] = defineField("amount");
const [reason, reasonAttrs] = defineField("reason");

watch(
  () => props.visible,
  async (val) => {
    if (val) {
      operationError.value = "";
      resetForm({ values: { type: "cash_in", amount: "", reason: "" } });
      await nextTick();
      document.getElementById("movement_type")?.focus();
    }
  },
);

const submit = handleSubmit((values) => {
  operationError.value = "";
  const onSuccess = () => {
    emit("update:visible", false);
    toast.add({ severity: "success", summary: t("Success"), detail: t("Movement added successfully"), life: 3000 });
    emit("movement-added");
  };

  const onError = (errs: Record<string, string>) => {
    operationError.value = errs.movement ? cashError(errs.movement) : "";
    setErrors(Object.fromEntries(Object.entries(errs).map(([key, message]) => [key, cashError(message)])));
    nextTick(() => {
      const el = document.querySelector<HTMLInputElement>(".p-invalid");
      el?.focus();
    });
  };

  router.post(route("shifts.movements.store", props.shiftId), { ...values, amount: cashAmountText(values.amount) }, { onSuccess, onError });
});
</script>

<template>
  <Dialog
    :visible="visible"
    :header="t('Add Movement')"
    modal
    :closable="true"
    :breakpoints="{ '1100px': '50vw', '750px': '75vw', '500px': '90vw' }"
    :style="{ width: '35vw' }"
    @update:visible="emit('update:visible', $event)"
    @keydown.ctrl.enter="submit"
  >
    <div class="flex flex-col gap-4">
      <div class="flex flex-col gap-2">
        <label for="movement_type">
          {{ t("Movement Type") }}
          <span class="text-red-500">*</span>
        </label>
        <Select
          id="movement_type"
          v-model="type"
          v-bind="typeAttrs"
          :options="typeOptions"
          option-label="label"
          option-value="value"
          :empty-message="t('No available options')"
          :class="{ 'p-invalid': submitCount > 0 && !!errors.type }"
        />
        <small v-if="submitCount > 0 && errors.type" class="text-red-400 dark:text-red-300">
          {{ errors.type }}
        </small>
      </div>

      <div class="flex flex-col gap-2">
        <label for="movement_amount">
          {{ t("Amount") }} ({{ currencyCode }})
          <span class="text-red-500">*</span>
        </label>
        <InputText
          id="movement_amount"
          v-model="amount"
          v-bind="amountAttrs"
          inputmode="decimal"
          :invalid="submitCount > 0 && !!errors.amount"
          :aria-describedby="submitCount > 0 && errors.amount ? 'movement_amount-error' : undefined"
        />
        <small v-if="submitCount > 0 && errors.amount" id="movement_amount-error" class="text-red-400 dark:text-red-300">
          {{ errors.amount }}
        </small>
      </div>

      <div class="flex flex-col gap-2">
        <label for="movement_reason">
          {{ t("Reason") }}
          <span class="text-red-500">*</span>
        </label>
        <Textarea
          id="movement_reason"
          v-model="reason"
          v-bind="reasonAttrs"
          autocomplete="off"
          :class="{ 'p-invalid': submitCount > 0 && !!errors.reason }"
        />
        <small v-if="submitCount > 0 && errors.reason" class="text-red-400 dark:text-red-300">
          {{ errors.reason }}
        </small>
      </div>
    </div>
    <p v-if="operationError" role="alert" class="text-sm text-red-600 dark:text-red-300">{{ operationError }}</p>
    <template #footer>
      <Button severity="secondary" :label="t('Cancel')" :disabled="isSubmitting" @click="emit('update:visible', false)" />
      <Button severity="primary" :label="t('Save')" :loading="isSubmitting" @click="submit" />
    </template>
  </Dialog>
</template>
