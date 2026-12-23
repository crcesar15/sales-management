<script setup lang="ts">
import { Button, Dialog, InputText, Tag, Textarea, useConfirm, useToast } from "primevue";
import { useForm } from "vee-validate";
import { toTypedSchema } from "@vee-validate/yup";
import { object, string } from "yup";
import Decimal from "decimal.js";
import { computed, nextTick, ref, watch } from "vue";
import { useI18n } from "vue-i18n";
import { useCurrencyFormatter } from "@/Composables/useCurrencyFormatter";
import { getPosRequestError, usePosClient } from "@/Composables/usePosClient";
import ShiftAmount from "@pages/CashRegisterShifts/Components/ShiftAmount.vue";
import type { PosCloseShiftResponse } from "@/Types/pos";
import type { ReviewedShiftClosing } from "@app-types/cash-register-types";

const props = defineProps<{ shiftId: number; exceptional: boolean; allowed: boolean }>();

const emit = defineEmits<{
  (e: "completed"): void;
}>();

const visible = defineModel<boolean>("visible", { default: false });
const { t } = useI18n();
const confirm = useConfirm();
const toast = useToast();
const { currencyCode } = useCurrencyFormatter();
const posClient = usePosClient();
const step = ref<"count" | "review" | "complete">("count");
const summary = ref<ReviewedShiftClosing | null>(null);
let reviewRequest = 0;
const closedShift = ref<PosCloseShiftResponse | null>(null);
const discardingDrafts = ref(false);
const closing = ref(false);
const problem = ref("");
const formStep = ref<HTMLElement | null>(null);
const finishedStep = ref<HTMLElement | null>(null);

const decimalInput = /^(?:\d+(?:[.,]\d{1,6})?|[.,]\d{1,6})$/;
const schema = toTypedSchema(
  object({
    closing_balance: string().required(t("Closing balance is required")).matches(decimalInput, {
      message: t("Enter a non-negative amount with up to six decimal places."),
      excludeEmptyString: true,
    }),
    closing_notes: string().nullable().optional(),
    discrepancy_reason: string().nullable().test(
      "reason-for-discrepancy",
      t("A discrepancy reason is required"),
      (value): boolean => !hasDiscrepancy.value || !!value?.trim(),
    ),
  }),
);

const { handleSubmit, defineField, errors, isSubmitting, resetForm, setErrors, validateField, values } = useForm({
  validationSchema: schema,
  initialValues: { closing_balance: "", closing_notes: null, discrepancy_reason: null },
});

const [closingBalance, closingBalanceAttrs] = defineField("closing_balance");
const [closingNotes, closingNotesAttrs] = defineField("closing_notes");
const [discrepancyReason, discrepancyReasonAttrs] = defineField("discrepancy_reason");

const difference = computed(() => summary.value ? new Decimal(summary.value.exact.difference) : null);
const hasDiscrepancy = computed(() => difference.value !== null && !difference.value.isZero());
const discrepancyLabel = computed(() =>
  !hasDiscrepancy.value ? t("No discrepancy") : difference.value?.gt(0) ? t("Overage") : t("Shortage"),
);
const differenceSeverity = computed(() =>
  !hasDiscrepancy.value ? "secondary" : difference.value?.gt(0) ? "warn" : "danger",
);
const canConfirmClose = computed(() => props.allowed && !discardingDrafts.value && summary.value?.open_drafts_count === 0);

watch([visible, () => props.shiftId, () => props.exceptional], ([isVisible]) => {
  reviewRequest++;
  summary.value = null;
  if (!isVisible) return;
  step.value = "count";
  closedShift.value = null;
  problem.value = "";
  resetForm({ values: { closing_balance: "", closing_notes: null, discrepancy_reason: null } });
});

async function reportFieldErrors() {
  await nextTick();
  const controls = formStep.value?.querySelectorAll<HTMLElement>("[aria-invalid='true']");
  if (!controls?.length) return false;
  const control = controls[0];
  control?.parentElement?.scrollIntoView({ block: "nearest" });
  control?.focus({ preventScroll: true });
  toast.add({ severity: "error", summary: t("{count} fields need attention", controls.length), life: 3000, group: "pos" });
  return true;
}

function recount(): void {
  summary.value = null;
  step.value = "count";
  problem.value = "";
  void nextTick(() => formStep.value?.querySelector<HTMLElement>("#pos-closing-balance")?.focus());
}

const review = handleSubmit(async ({ closing_balance }) => {
  if (!visible.value || !props.allowed) return;
  const request = ++reviewRequest;
  problem.value = "";

  try {
    const closingSummary = await posClient.reviewClosing({
      closing_balance: closing_balance.replace(",", "."),
      exceptional: props.exceptional,
    });
    if (request !== reviewRequest || !props.allowed) return;
    summary.value = closingSummary;
    step.value = "review";
    await nextTick();
    formStep.value?.focus({ preventScroll: true });
  } catch (error) {
    if (request !== reviewRequest) return;
    const { fields } = getPosRequestError(error);
    if (fields.closing_balance) {
      setErrors({ closing_balance: t(fields.closing_balance) });
      void reportFieldErrors();
    } else {
      problem.value = messageFor(error, t("Unable to review shift closure"));
    }
  }
}, reportFieldErrors);

async function confirmClose(): Promise<void> {
  const reviewed = summary.value;
  if (!visible.value || !canConfirmClose.value || closing.value || !reviewed) return;

  if (hasDiscrepancy.value && !values.discrepancy_reason?.trim()) {
    void validateField("discrepancy_reason").then(reportFieldErrors);
    return;
  }

  closing.value = true;
  problem.value = "";
  try {
    closedShift.value = await posClient.closeShift({
      closing_balance: reviewed.exact.closing_balance,
      exceptional: props.exceptional,
      closing_notes: values.closing_notes,
      discrepancy_reason: values.discrepancy_reason,
      review_token: reviewed.review_token,
    });
    problem.value = "";
    step.value = "complete";
    await nextTick();
    finishedStep.value?.focus({ preventScroll: true });
  } catch (error) {
    const { message, fields } = getPosRequestError(error);
    if (!fields.discrepancy_reason || fields.closing_balance || fields.closing_notes || fields.review_token) recount();
    setErrors(Object.fromEntries(Object.entries(fields).map(([field, detail]) => [field, t(detail)])));
    if (!(await reportFieldErrors())) problem.value = t(fields.review_token ?? message ?? "Unable to close shift");
  } finally {
    closing.value = false;
  }
}

function discardAllDrafts(): void {
  const reviewed = summary.value;
  if (!visible.value || !props.allowed || !reviewed || reviewed.open_drafts_count === 0 || discardingDrafts.value) return;

  confirm.require({
    header: t("Discard all drafts"),
    message: t("Discard all {count} saved drafts for this shift?", { count: reviewed.open_drafts_count }),
    icon: "fa fa-triangle-exclamation",
    rejectLabel: t("Cancel"),
    acceptLabel: t("Discard all drafts"),
    acceptProps: { severity: "danger" },
    accept: async () => {
      if (!visible.value || !props.allowed || summary.value !== reviewed || discardingDrafts.value) return;
      discardingDrafts.value = true;

      try {
        const { discarded_count: discardedCount } = await posClient.discardCurrentShiftDrafts();
        if (visible.value && summary.value === reviewed) recount();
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
    :closable="step !== 'complete' && !closing && !isSubmitting && !discardingDrafts"
    :close-on-escape="step !== 'complete' && !closing && !isSubmitting && !discardingDrafts"
    :header="t(exceptional ? 'Force Close Shift' : 'Close Shift')"
    :style="{ width: '560px', maxHeight: 'calc(100dvh - 1rem)' }"
    :breakpoints="{ '768px': '98vw' }"
  >
    <p v-if="problem" role="alert" class="mb-4 mt-0 text-sm text-red-700 dark:text-red-300">{{ problem }}</p>
    <div v-if="step === 'count'" ref="formStep" class="flex flex-col gap-5">
      <p class="m-0 text-surface-600 dark:text-surface-300">
        {{ t("Count the cash in the register before reviewing the expected total.") }}
      </p>
      <p class="m-0 text-sm text-surface-600 dark:text-surface-300">{{ t("* Required fields") }}</p>
      <div class="flex flex-col gap-2">
        <div class="flex items-baseline gap-1">
          <label for="pos-closing-balance" class="font-medium">{{ t("Counted Cash") }} ({{ currencyCode }})</label>
          <span aria-hidden="true" class="text-red-700 dark:text-red-300">*</span>
        </div>
        <InputText
          id="pos-closing-balance"
          v-model="closingBalance"
          v-bind="closingBalanceAttrs"
          inputmode="decimal"
          autofocus
          :readonly="isSubmitting"
          class="w-full"
          aria-required="true"
          :invalid="!!errors.closing_balance"
          :aria-describedby="errors.closing_balance ? 'pos-closing-balance-error' : undefined"
        />
        <small v-if="errors.closing_balance" id="pos-closing-balance-error" class="text-red-700 dark:text-red-300">
          <i class="fa fa-circle-exclamation mr-1" aria-hidden="true" /> {{ errors.closing_balance }}
        </small>
      </div>
      <div class="flex flex-col gap-2">
        <label for="pos-closing-notes" class="font-medium">{{ t("Closing Notes") }} ({{ t("Optional") }})</label>
        <Textarea
          id="pos-closing-notes" v-model="closingNotes" v-bind="closingNotesAttrs" rows="3"
          :invalid="!!errors.closing_notes"
          :aria-describedby="errors.closing_notes ? 'pos-closing-notes-error' : undefined"
        />
        <small v-if="errors.closing_notes" id="pos-closing-notes-error" class="text-red-700 dark:text-red-300">
          <i class="fa fa-circle-exclamation mr-1" aria-hidden="true" /> {{ errors.closing_notes }}
        </small>
      </div>
    </div>

    <div v-else-if="step === 'review' && summary" ref="formStep" tabindex="-1" class="flex flex-col gap-5">
      <div class="grid grid-cols-2 gap-x-6 gap-y-3 border-y border-surface-200 py-4 dark:border-surface-700">
        <span class="text-surface-600 dark:text-surface-300">{{ t("Opening Balance") }}</span>
        <strong><ShiftAmount :amount="summary.exact.opening_balance" /></strong>
        <span class="text-surface-600 dark:text-surface-300">{{ t("Cash Receipts") }} ({{ summary.cash_sales_count }})</span>
        <strong><ShiftAmount :amount="summary.exact.cash_sales" /></strong>
        <span class="text-surface-600 dark:text-surface-300">{{ t("Cash In") }}</span>
        <strong><ShiftAmount :amount="summary.exact.cash_in" /></strong>
        <span class="text-surface-600 dark:text-surface-300">{{ t("Cash Out") }}</span>
        <strong>-<ShiftAmount :amount="summary.exact.cash_out" /></strong>
        <span class="border-t border-surface-200 pt-3 font-medium dark:border-surface-700">{{ t("Expected Closing") }}</span>
        <strong class="border-t border-surface-200 pt-3 dark:border-surface-700">
          <ShiftAmount :amount="summary.exact.expected_closing" />
        </strong>
        <span class="font-medium">{{ t("Counted Cash") }}</span>
        <strong><ShiftAmount :amount="summary.exact.closing_balance" /></strong>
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
        <p class="m-0 text-sm text-surface-600 dark:text-surface-300">{{ t("* Required fields") }}</p>
        <div class="flex items-baseline gap-1">
          <label for="pos-discrepancy-reason" class="font-medium">{{ t("Discrepancy Reason") }}</label>
          <span aria-hidden="true" class="text-red-700 dark:text-red-300">*</span>
        </div>
        <Textarea
          id="pos-discrepancy-reason"
          v-model="discrepancyReason"
          v-bind="discrepancyReasonAttrs"
          rows="3"
          aria-required="true"
          :invalid="!!errors.discrepancy_reason"
          :aria-describedby="errors.discrepancy_reason ? 'pos-discrepancy-reason-error' : undefined"
        />
        <small v-if="errors.discrepancy_reason" id="pos-discrepancy-reason-error" class="text-red-700 dark:text-red-300">
          <i class="fa fa-circle-exclamation mr-1" aria-hidden="true" /> {{ errors.discrepancy_reason }}
        </small>
      </div>
    </div>

    <div v-else-if="closedShift" ref="finishedStep" tabindex="-1" class="flex flex-col gap-5">
      <div class="flex items-center gap-3">
        <i class="fa fa-circle-check text-2xl text-green-600 dark:text-green-400" aria-hidden="true" />
        <div>
          <h3 class="m-0 text-lg">{{ t(exceptional ? "Shift force closed successfully" : "Shift closed successfully") }}</h3>
          <p class="m-0 text-surface-600 dark:text-surface-300">{{ t("Final close summary") }}</p>
        </div>
      </div>
      <div class="grid grid-cols-2 gap-y-3 border-y border-surface-200 py-4 dark:border-surface-700">
        <span class="text-surface-600 dark:text-surface-300">{{ t("Expected Closing") }}</span>
        <strong><ShiftAmount :amount="closedShift.shift.exact.expected_closing" /></strong>
        <span class="text-surface-600 dark:text-surface-300">{{ t("Counted Cash") }}</span>
        <strong><ShiftAmount :amount="closedShift.shift.exact.closing_balance" /></strong>
        <span class="text-surface-600 dark:text-surface-300">{{ t("Difference") }}</span>
        <strong><ShiftAmount :amount="closedShift.shift.exact.difference" /></strong>
      </div>
    </div>

    <template #footer>
      <Button v-if="step === 'count'" severity="secondary" :label="t('Cancel')" :disabled="isSubmitting || closing" @click="visible = false" />
      <Button v-if="step === 'count' && allowed" :label="t('Review Closing')" :loading="isSubmitting || closing" @click="review" />
      <Button v-if="step === 'review'" severity="secondary" :label="t('Back')" :disabled="closing || discardingDrafts" @click="recount" />
      <Button
        v-if="step === 'review'" severity="danger" :label="t(exceptional ? 'Confirm exceptional close' : 'Confirm Close')"
        :disabled="!canConfirmClose" :loading="closing" @click="confirmClose"
      />
      <Button v-if="step === 'complete'" :label="t('Finish')" @click="emit('completed')" />
    </template>
  </Dialog>
</template>
