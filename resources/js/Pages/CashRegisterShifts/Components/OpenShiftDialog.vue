<script setup lang="ts">
import { Dialog, Select, InputText, Textarea, Button, useToast } from "primevue";
import { useForm } from "vee-validate";
import { toTypedSchema } from "@vee-validate/yup";
import { object, number, string } from "yup";
import { router } from "@inertiajs/vue3";
import { route } from "ziggy-js";
import { watch, nextTick, computed, ref } from "vue";
import { useI18n } from "vue-i18n";
import { cashAmountText, useCashPrecision } from "@composables/useCashPrecision";
import { useCurrencyFormatter } from "@composables/useCurrencyFormatter";
import type { RegisterOption } from "@/Types/cash-register-types";

interface RegisterGroupOption {
  label: string;
  registers: Array<{ label: string; value: number }>;
}

const props = defineProps<{
  visible: boolean;
  registers: RegisterOption[];
}>();

const emit = defineEmits<{
  (e: "update:visible", value: boolean): void;
  (e: "shift-opened"): void;
}>();

const toast = useToast();
const { t } = useI18n();
const { amountRule, cashError } = useCashPrecision();
const { currencyCode } = useCurrencyFormatter();

const registerOptions = computed<RegisterGroupOption[]>(() => {
  const groups = new Map<string, RegisterGroupOption>();

  for (const register of props.registers) {
    const storeName = register.store.name;
    const group = groups.get(storeName) ?? { label: storeName, registers: [] };
    group.registers.push({ label: register.name, value: register.id });
    groups.set(storeName, group);
  }

  return [...groups.values()];
});

const operationError = ref("");
const schema = toTypedSchema(
  object({
    cash_register_id: number().required(t("Register is required")),
    opening_balance: amountRule(t("Opening balance is required")),
    opening_notes: string().nullable().optional(),
  }),
);

const { handleSubmit, errors, defineField, isSubmitting, setErrors, resetForm, submitCount } = useForm({
  validationSchema: schema,
  validateOnMount: false,
  initialValues: {
    cash_register_id: undefined as number | undefined,
    opening_balance: "0",
    opening_notes: null as string | null,
  },
});

const [cashRegisterId, cashRegisterIdAttrs] = defineField("cash_register_id");
const [openingBalance, openingBalanceAttrs] = defineField("opening_balance");
const [openingNotes, openingNotesAttrs] = defineField("opening_notes");

watch(
  () => props.visible,
  async (val) => {
    if (val) {
      operationError.value = "";
      resetForm({ values: { cash_register_id: undefined, opening_balance: "0", opening_notes: null } });
      await nextTick();
      document.getElementById("cash_register_id")?.focus();
    }
  },
);

const submit = handleSubmit((values) => {
  operationError.value = "";
  const onSuccess = () => {
    emit("update:visible", false);
    toast.add({ severity: "success", summary: t("Success"), detail: t("Shift opened successfully"), life: 3000 });
    emit("shift-opened");
  };

  const onError = (errs: Record<string, string>) => {
    operationError.value = errs.shift ? cashError(errs.shift) : "";
    setErrors(Object.fromEntries(Object.entries(errs).map(([key, message]) => [key, cashError(message)])));
    nextTick(() => {
      const el = document.querySelector<HTMLInputElement>(".p-invalid");
      el?.focus();
    });
  };

  router.post(route("shifts.open"), { ...values, opening_balance: cashAmountText(values.opening_balance) }, { onSuccess, onError });
});
</script>

<template>
  <Dialog
    :visible="visible"
    :header="t('Open Shift')"
    modal
    :closable="true"
    :breakpoints="{ '1100px': '50vw', '750px': '75vw', '500px': '90vw' }"
    :style="{ width: '35vw' }"
    @update:visible="emit('update:visible', $event)"
    @keydown.ctrl.enter="submit"
  >
    <div class="flex flex-col gap-4">
      <div class="flex flex-col gap-2">
        <label for="cash_register_id">
          {{ t("Register") }}
          <span class="text-red-500">*</span>
        </label>
        <Select
          id="cash_register_id"
          v-model="cashRegisterId"
          v-bind="cashRegisterIdAttrs"
          :options="registerOptions"
          option-label="label"
          option-value="value"
          option-group-label="label"
          option-group-children="registers"
          :placeholder="t('Select register')"
          :empty-message="t('No available options')"
          :class="{ 'p-invalid': submitCount > 0 && !!errors.cash_register_id }"
        />
        <small v-if="submitCount > 0 && errors.cash_register_id" class="text-red-400 dark:text-red-300">
          {{ errors.cash_register_id }}
        </small>
      </div>

      <div class="flex flex-col gap-2">
        <label for="opening_balance">
          {{ t("Opening Balance") }} ({{ currencyCode }})
          <span class="text-red-500">*</span>
        </label>
        <InputText
          id="opening_balance"
          v-model="openingBalance"
          v-bind="openingBalanceAttrs"
          inputmode="decimal"
          :invalid="submitCount > 0 && !!errors.opening_balance"
          :aria-describedby="submitCount > 0 && errors.opening_balance ? 'opening_balance-error' : undefined"
        />
        <small v-if="submitCount > 0 && errors.opening_balance" id="opening_balance-error" class="text-red-400 dark:text-red-300">
          {{ errors.opening_balance }}
        </small>
      </div>

      <div class="flex flex-col gap-2">
        <label for="opening_notes">{{ t("Optional notes") }}</label>
        <Textarea id="opening_notes" v-model="openingNotes" v-bind="openingNotesAttrs" rows="3" />
      </div>
    </div>
    <p v-if="operationError" role="alert" class="text-sm text-red-600 dark:text-red-300">{{ operationError }}</p>
    <template #footer>
      <Button severity="secondary" :label="t('Cancel')" :disabled="isSubmitting" @click="emit('update:visible', false)" />
      <Button severity="primary" :label="t('Open Shift')" :loading="isSubmitting" @click="submit" />
    </template>
  </Dialog>
</template>
