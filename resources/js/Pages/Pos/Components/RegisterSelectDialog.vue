<script setup lang="ts">
import { computed, ref, watch } from "vue";
import { useI18n } from "vue-i18n";
import { cashAmountText, useCashPrecision } from "@composables/useCashPrecision";
import { getPosRequestError, usePosClient } from "@composables/usePosClient";
import { router } from "@inertiajs/vue3";
import { route } from "ziggy-js";
import { useForm } from "vee-validate";
import { toTypedSchema } from "@vee-validate/yup";
import { object, string } from "yup";
import { Dialog, Button, RadioButton, InputText, ProgressSpinner, Textarea } from "primevue";
import { usePosStore } from "@/Composables/usePosStore";
import { usePosLayout } from "@composables/usePosLayout";
import { useCurrencyFormatter } from "@/Composables/useCurrencyFormatter";
import type { CashRegister } from "@/Types/pos";

defineEmits<{
  (e: "cancel"): void;
}>();

const visible = defineModel<boolean>("visible", { default: false });

const { t } = useI18n();
const { amountRule, cashError } = useCashPrecision();
const posStore = usePosStore();
const posClient = usePosClient();
const { canOpenShift } = usePosLayout();
const { currencyCode } = useCurrencyFormatter();

const registers = ref<CashRegister[]>([]);
const loading = ref(false);
const error = ref<string | null>(null);
const openingError = ref("");
const selectedRegisterId = ref<number | null>(null);

const selectedRegister = computed(() => registers.value.find((register) => register.id === selectedRegisterId.value) ?? null);

// Opening balance form
const schema = toTypedSchema(
  object({
    opening_balance: amountRule(t("Opening balance is required")),
    opening_notes: string().nullable().optional(),
  }),
);

const { handleSubmit, errors, defineField, submitCount, setFieldError, isSubmitting } = useForm({
  validationSchema: schema,
  initialValues: { opening_balance: "0", opening_notes: null },
});

const [openingBalance, openingBalanceAttrs] = defineField("opening_balance");
const [openingNotes, openingNotesAttrs] = defineField("opening_notes");

async function loadRegisters(): Promise<void> {
  if (!visible.value || !canOpenShift.value) return;
  selectedRegisterId.value = null;
  loading.value = true;
  error.value = null;
  try {
    const storeId = posStore.store?.id;
    registers.value = await posClient.getRegisters(storeId);
    selectedRegisterId.value = registers.value.find((register) => register.is_default)?.id ?? null;
  } catch (err) {
    error.value = err instanceof Error ? t(err.message) : t("Failed to load registers");
  } finally {
    loading.value = false;
  }
}

// Load registers when dialog opens
watch(visible, (isVisible) => {
  if (isVisible) void loadRegisters();
}, { immediate: true });

const onSelectAndContinue = handleSubmit(async (values) => {
  const register = selectedRegister.value;
  if (!visible.value || !canOpenShift.value || !register || loading.value || error.value) return;

  openingError.value = "";
  try {
    const session = await posClient.openShift(register.id, cashAmountText(values.opening_balance), values.opening_notes);
    posStore.setSession(session);
    visible.value = false;
  } catch (err) {
    const { message, fields } = getPosRequestError(err);
    if (fields.opening_balance) setFieldError("opening_balance", cashError(fields.opening_balance));
    else openingError.value = cashError(fields.register_id ?? message ?? "Failed to open shift");
  }
});

function cancel(): void {
  router.visit(route("home"));
}
</script>

<template>
  <Dialog
    v-model:visible="visible"
    modal
    :header="t('Select Register')"
    :style="{ width: '520px', maxHeight: 'calc(100dvh - 1rem)' }"
    :breakpoints="{ '768px': '98vw' }"
    :closable="false"
    data-testid="register-select-dialog"
  >
    <!-- Loading state -->
    <div v-if="loading" class="flex items-center justify-center py-8">
      <ProgressSpinner style="width: 32px; height: 32px" />
      <span class="ml-2 text-surface-500">{{ t("Loading registers...") }}</span>
    </div>

    <!-- Error state -->
    <div v-else-if="error" class="text-center py-8">
      <i class="fa fa-times-circle text-4xl text-red-500 mb-4" aria-hidden="true" />
      <h3 class="text-lg font-semibold mb-2">{{ t("Failed to load registers") }}</h3>
      <p class="text-surface-500 dark:text-surface-400 mb-4">{{ error }}</p>
      <Button :label="t('Retry')" @click="loadRegisters" data-testid="retry-button" />
    </div>

    <!-- Empty state -->
    <div v-else-if="registers.length === 0" class="text-center py-8">
      <i class="fa fa-exclamation-triangle text-4xl text-yellow-500 mb-4" aria-hidden="true" />
      <h3 class="text-lg font-semibold mb-2">{{ t("No registers available") }}</h3>
      <p class="text-surface-500 dark:text-surface-400">
        {{ t("Please contact your manager to set up a register.") }}
      </p>
    </div>

    <!-- Register list -->
    <div v-else>
      <div class="flex flex-col gap-2 mb-4">
        <div
          v-for="reg in registers"
          :key="reg.id"
          class="flex items-center justify-between p-3 border rounded-lg border-surface-200 dark:border-surface-700"
          :class="{
            'bg-primary-50 dark:bg-primary-900/20 border-primary-300 dark:border-primary-700': selectedRegisterId === reg.id,
          }"
          data-testid="register-item"
        >
          <div class="flex items-center gap-3">
            <RadioButton v-model="selectedRegisterId" :value="reg.id" :data-testid="`register-radio-${reg.id}`" />
            <div>
              <span class="font-medium">{{ reg.name }}</span>
              <span class="text-sm text-surface-500 dark:text-surface-400 ml-2">({{ reg.code }})</span>
              <p class="text-sm text-surface-500 dark:text-surface-400">{{ reg.store?.name }}</p>
            </div>
          </div>
          <span class="text-sm text-green-600 dark:text-green-400">{{ t("Available") }}</span>
        </div>
      </div>

      <div v-if="selectedRegister" class="mb-4">
        <label for="opening-balance" class="block text-sm font-medium mb-2">
          {{ t("Opening Balance") }} ({{ currencyCode }})
        </label>
        <InputText
          id="opening-balance"
          v-model="openingBalance"
          v-bind="openingBalanceAttrs"
          inputmode="decimal"
          class="w-full"
          :invalid="submitCount > 0 && !!errors.opening_balance"
          :aria-describedby="submitCount > 0 && errors.opening_balance ? 'opening-balance-error' : undefined"
          data-testid="opening-balance-input"
        />
        <small v-if="submitCount > 0 && errors.opening_balance" id="opening-balance-error" class="text-red-600 dark:text-red-300">
          {{ errors.opening_balance }}
        </small>
      </div>

      <div v-if="selectedRegister" class="flex flex-col gap-2">
        <label for="opening-notes" class="text-sm font-medium">{{ t("Optional notes") }}</label>
        <Textarea id="opening-notes" v-model="openingNotes" v-bind="openingNotesAttrs" rows="3" class="w-full" />
      </div>
    </div>

    <p v-if="openingError" role="alert" class="text-sm text-red-600 dark:text-red-300">{{ openingError }}</p>
    <template #footer>
      <div class="flex justify-end gap-2">
        <Button :label="t('Cancel')" severity="secondary" @click="cancel" data-testid="cancel-button" />
        <Button
          :label="t('Open Shift')"
          :disabled="!selectedRegister || loading || !!error"
          :loading="isSubmitting"
          @click="onSelectAndContinue"
          data-testid="select-button"
        />
      </div>
    </template>
  </Dialog>
</template>
