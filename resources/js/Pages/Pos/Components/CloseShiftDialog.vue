<script setup lang="ts">
import { Button, Dialog, InputText, Tag, Textarea, useConfirm, useToast } from "primevue";
import { useForm } from "vee-validate";
import { toTypedSchema } from "@vee-validate/yup";
import { object, string } from "yup";
import Decimal from "decimal.js";
import { computed, ref, watch } from "vue";
import { useI18n } from "vue-i18n";
import { useCurrencyFormatter } from "@/Composables/useCurrencyFormatter";
import { getPosRequestError, usePosClient } from "@/Composables/usePosClient";
import { usePosLayout } from "@composables/usePosLayout";
import ShiftAmount from "@pages/CashRegisterShifts/Components/ShiftAmount.vue";
import type { PosCloseShiftResponse, ShiftReconciliation } from "@/Types/pos";

const emit = defineEmits<{
  (e: "completed"): void;
}>();

const visible = defineModel<boolean>("visible", { default: false });
const { t } = useI18n();
const confirm = useConfirm();
const toast = useToast();
const { currencyCode } = useCurrencyFormatter();
const posClient = usePosClient();
const { canCloseShift } = usePosLayout();
const step = ref<"count" | "review" | "complete">("count");
const summary = ref<ShiftReconciliation | null>(null);
const closedShift = ref<PosCloseShiftResponse | null>(null);
const discardingDrafts = ref(false);
const closing = ref(false);
const problem = ref("");
const needsReconfirmation = ref(false);

const decimalInput = /^(?:\d+(?:[.,]\d{0,6})?|[.,]\d{1,6})$/;
const schema = toTypedSchema(
  object({
    closing_balance: string().required(t("Closing balance is required")).matches(decimalInput, {
      message: t("Enter a non-negative amount with up to six decimal places."),
      excludeEmptyString: true,
    }),
    closing_notes: string().nullable().optional(),
    discrepancy_reason: string().nullable().optional(),
  }),
);

const { handleSubmit, defineField, errors, isSubmitting, resetForm, setErrors, values } = useForm({
  validationSchema: schema,
  initialValues: { closing_balance: "0", closing_notes: null, discrepancy_reason: null },
});

const [closingBalance, closingBalanceAttrs] = defineField("closing_balance");
const [closingNotes, closingNotesAttrs] = defineField("closing_notes");
const [discrepancyReason, discrepancyReasonAttrs] = defineField("discrepancy_reason");

const countedCash = computed(() => {
  const value = values.closing_balance;
  return value && decimalInput.test(value) ? value.replace(",", ".") : null;
});
const difference = computed(() => {
  if (!summary.value || countedCash.value === null) return null;
  return new Decimal(countedCash.value).minus(summary.value.exact.expected_closing);
});
const hasDiscrepancy = computed(() => difference.value !== null && !difference.value.isZero());
const discrepancyLabel = computed(() => (difference.value?.gt(0) ? t("Overage") : t("Shortage")));
const differenceSeverity = computed(() =>
  difference.value?.isZero() ? "success" : difference.value?.gt(0) ? "warn" : "danger",
);
const canConfirmClose = computed(() => canCloseShift.value && summary.value?.open_drafts_count === 0);

watch(visible, (isVisible) => {
  if (!isVisible) return;
  step.value = "count";
  summary.value = null;
  closedShift.value = null;
  problem.value = "";
  needsReconfirmation.value = false;
  resetForm({ values: { closing_balance: "0", closing_notes: null, discrepancy_reason: null } });
});

const review = handleSubmit(async () => {
  if (!visible.value || !canCloseShift.value) return;

  try {
    const closingSummary = await posClient.getClosingSummary();
    if (!visible.value || !canCloseShift.value) return;
    summary.value = closingSummary;
    problem.value = "";
    step.value = "review";
  } catch (error) {
    toast.add({ severity: "error", summary: t("Error"), detail: messageFor(error), life: 3000, group: "pos" });
  }
});

async function confirmClose(): Promise<void> {
  const closingBalance = countedCash.value;
  if (!visible.value || !canConfirmClose.value || closing.value || closingBalance === null) return;

  if (hasDiscrepancy.value && !values.discrepancy_reason?.trim()) {
    setErrors({ discrepancy_reason: t("A discrepancy reason is required") });
    return;
  }

  closing.value = true;
  try {
    closedShift.value = await posClient.closeShift({
      closing_balance: closingBalance,
      closing_notes: values.closing_notes,
      discrepancy_reason: values.discrepancy_reason,
      review_token: summary.value?.review_token,
    });
    problem.value = "";
    step.value = "complete";
  } catch (error) {
    const { message, fields } = getPosRequestError(error);
    if (message === "The cash breakdown changed or has not been reviewed. Refresh it and confirm the close again." || fields.review_token) {
      needsReconfirmation.value = true;
      summary.value = null;
      step.value = "count";
      problem.value = t(fields.review_token ?? message ?? "Unable to close shift");
      try {
        const refreshed = await posClient.getClosingSummary();
        if (visible.value && canCloseShift.value) {
          summary.value = refreshed;
          step.value = "review";
        }
      } catch (refreshError) {
        problem.value = `${problem.value} ${messageFor(refreshError)}`;
      }
    } else {
      setErrors(Object.fromEntries(Object.entries(fields).map(([field, detail]) => [field, t(detail)])));
      if (fields.closing_balance || fields.closing_notes) step.value = "count";
      toast.add({ severity: "error", summary: t("Error"), detail: messageFor(error), life: 3000, group: "pos" });
    }
  } finally {
    closing.value = false;
  }
}

function discardAllDrafts(): void {
  if (!visible.value || !canCloseShift.value || !summary.value || summary.value.open_drafts_count === 0) return;

  confirm.require({
    header: t("Discard all drafts"),
    message: t("Discard all {count} saved drafts for this shift?", { count: summary.value.open_drafts_count }),
    icon: "fa fa-triangle-exclamation",
    rejectLabel: t("Cancel"),
    acceptLabel: t("Discard all drafts"),
    acceptProps: { severity: "danger" },
    accept: async () => {
      if (!visible.value || !canCloseShift.value) return;
      discardingDrafts.value = true;

      try {
        const { discarded_count: discardedCount } = await posClient.discardCurrentShiftDrafts();
        if (visible.value && canCloseShift.value) summary.value = await posClient.getClosingSummary();
        toast.add({
          severity: "success",
          summary: t("Drafts discarded"),
          detail: t("{count} drafts were discarded", { count: discardedCount }),
          life: 3000,
          group: "pos",
        });
      } catch (error) {
        toast.add({
          severity: "error",
          summary: t("Unable to discard drafts"),
          detail: messageFor(error, t("Unable to discard drafts")),
          life: 4000,
          group: "pos",
        });
      } finally {
        discardingDrafts.value = false;
      }
    },
  });
}

function messageFor(error: unknown, fallback = t("Unable to close shift")): string {
  const { message } = getPosRequestError(error);
  return message ? t(message) : fallback;
}
</script>

<template>
  <Dialog
    v-model:visible="visible"
    modal
    :closable="step !== 'complete' && !closing"
    :close-on-escape="!closing"
    :header="t('Close Shift')"
    :style="{ width: '560px', maxHeight: 'calc(100dvh - 1rem)' }"
    :breakpoints="{ '768px': '98vw' }"
  >
    <p v-if="problem" role="alert" class="mb-4 mt-0 text-sm text-red-700 dark:text-red-300">{{ problem }}</p>
    <div v-if="step === 'count'" class="flex flex-col gap-5">
      <p class="m-0 text-surface-600 dark:text-surface-300">
        {{ t("Count the cash in the register before reviewing the expected total.") }}
      </p>
      <div class="flex flex-col gap-2">
        <label for="pos-closing-balance" class="font-medium">{{ t("Counted Cash") }} ({{ currencyCode }})</label>
        <InputText
          id="pos-closing-balance"
          v-model="closingBalance"
          v-bind="closingBalanceAttrs"
          inputmode="decimal"
          class="w-full"
          :invalid="!!errors.closing_balance"
        />
        <small v-if="errors.closing_balance" class="text-red-400 dark:text-red-300">{{ errors.closing_balance }}</small>
      </div>
      <div class="flex flex-col gap-2">
        <label for="pos-closing-notes" class="font-medium">{{ t("Closing Notes") }} ({{ t("Optional") }})</label>
        <Textarea id="pos-closing-notes" v-model="closingNotes" v-bind="closingNotesAttrs" rows="3" />
      </div>
    </div>

    <div v-else-if="step === 'review' && summary" class="flex flex-col gap-5">
      <div class="grid grid-cols-2 gap-x-6 gap-y-3 border-y border-surface-200 py-4 dark:border-surface-700">
        <span class="text-surface-500">{{ t("Opening Balance") }}</span>
        <strong><ShiftAmount :amount="summary.exact.opening_balance" /></strong>
        <span class="text-surface-500">{{ t("Cash Receipts") }} ({{ summary.cash_sales_count }})</span>
        <strong><ShiftAmount :amount="summary.exact.cash_sales" /></strong>
        <span class="text-surface-500">{{ t("Cash In") }}</span>
        <strong><ShiftAmount :amount="summary.exact.cash_in" /></strong>
        <span class="text-surface-500">{{ t("Cash Out") }}</span>
        <strong>-<ShiftAmount :amount="summary.exact.cash_out" /></strong>
        <span class="border-t border-surface-200 pt-3 font-medium dark:border-surface-700">{{ t("Expected Closing") }}</span>
        <strong class="border-t border-surface-200 pt-3 dark:border-surface-700">
          <ShiftAmount :amount="summary.exact.expected_closing" />
        </strong>
        <span class="font-medium">{{ t("Counted Cash") }}</span>
        <strong><ShiftAmount :amount="countedCash" /></strong>
      </div>
      <p v-if="summary.has_missing_receipt_evidence" class="m-0 text-sm text-surface-600 dark:text-surface-300">
        {{ t("Some historical cash payments have no receipt evidence. Their applied amounts are included in the cash calculation.") }}
      </p>
      <div class="flex items-center justify-between gap-4 rounded-md bg-surface-100 p-4 dark:bg-surface-800">
        <span class="font-medium">{{ t("Difference") }}</span>
        <Tag :severity="differenceSeverity">
          {{ discrepancyLabel }}: <ShiftAmount :amount="difference?.abs().toFixed() ?? null" />
        </Tag>
      </div>
      <div
        v-if="summary.open_drafts_count > 0"
        class="flex flex-col gap-3 rounded-md border border-orange-200 bg-orange-50 p-4 dark:border-orange-700 dark:bg-orange-950"
      >
        <div class="flex items-start gap-3">
          <i class="fa fa-triangle-exclamation mt-0.5 text-orange-600 dark:text-orange-300" aria-hidden="true" />
          <div>
            <p class="m-0 font-medium text-orange-950 dark:text-orange-100">{{ t("Drafts must be resolved before closing") }}</p>
            <p class="m-0 mt-1 text-sm text-orange-800 dark:text-orange-200">
              {{ t("{count} saved drafts are still open for this shift", { count: summary.open_drafts_count }) }}
            </p>
          </div>
        </div>
        <Button
          :label="t('Discard all drafts')"
          icon="fa fa-trash-can"
          severity="danger"
          outlined
          :loading="discardingDrafts"
          @click="discardAllDrafts"
        />
      </div>
      <div v-if="hasDiscrepancy" class="flex flex-col gap-2">
        <label for="pos-discrepancy-reason" class="font-medium">
          {{ t("Discrepancy Reason") }}
          <span class="text-red-500">*</span>
        </label>
        <Textarea
          id="pos-discrepancy-reason"
          v-model="discrepancyReason"
          v-bind="discrepancyReasonAttrs"
          rows="3"
          :class="{ 'p-invalid': errors.discrepancy_reason }"
        />
        <small v-if="errors.discrepancy_reason" class="text-red-400 dark:text-red-300">{{ errors.discrepancy_reason }}</small>
      </div>
    </div>

    <div v-else-if="closedShift" class="flex flex-col gap-5">
      <div class="flex items-center gap-3">
        <i class="fa fa-circle-check text-2xl text-green-600 dark:text-green-400" aria-hidden="true" />
        <div>
          <h3 class="m-0 text-lg">{{ t("Shift closed successfully") }}</h3>
          <p class="m-0 text-surface-500">{{ t("Final close summary") }}</p>
        </div>
      </div>
      <div class="grid grid-cols-2 gap-y-3 border-y border-surface-200 py-4 dark:border-surface-700">
        <span class="text-surface-500">{{ t("Expected Closing") }}</span>
        <strong><ShiftAmount :amount="closedShift.shift.exact.expected_closing" /></strong>
        <span class="text-surface-500">{{ t("Counted Cash") }}</span>
        <strong><ShiftAmount :amount="closedShift.shift.exact.closing_balance" /></strong>
        <span class="text-surface-500">{{ t("Difference") }}</span>
        <strong><ShiftAmount :amount="closedShift.shift.exact.difference" /></strong>
      </div>
    </div>

    <template #footer>
      <Button v-if="step === 'count'" severity="secondary" :label="t('Cancel')" :disabled="closing" @click="visible = false" />
      <Button v-if="step === 'count' && canCloseShift" :label="t('Review Closing')" :loading="isSubmitting || closing" @click="review" />
      <Button v-if="step === 'review'" severity="secondary" :label="t('Back')" :disabled="closing" @click="step = 'count'" />
      <Button
        v-if="step === 'review'" severity="danger" :label="t(needsReconfirmation ? 'Confirm updated close' : 'Confirm Close')"
        :disabled="!canConfirmClose" :loading="closing" @click="confirmClose"
      />
      <Button v-if="step === 'complete'" :label="t('Finish')" @click="emit('completed')" />
    </template>
  </Dialog>
</template>
