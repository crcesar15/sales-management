<script setup lang="ts">
import { Button, ConfirmDialog, Dialog, InputText, Tag, Textarea, useConfirm, useToast } from "primevue";
import { useForm } from "vee-validate";
import { toTypedSchema } from "@vee-validate/yup";
import { object, string } from "yup";
import Decimal from "decimal.js";
import { router } from "@inertiajs/vue3";
import { route } from "ziggy-js";
import { computed, nextTick, ref, watch } from "vue";
import { useI18n } from "vue-i18n";
import { useCurrencyFormatter } from "@composables/useCurrencyFormatter";
import ShiftAmount from "@pages/CashRegisterShifts/Components/ShiftAmount.vue";
import type { CashRegisterShiftResponse, CloseShiftPayload, ShiftReconciliation } from "@/Types/cash-register-types";

const props = defineProps<{
  visible: boolean;
  shift: CashRegisterShiftResponse;
  reconciliation: ShiftReconciliation;
  forceClose?: boolean;
}>();
const emit = defineEmits<{ (e: "update:visible", value: boolean): void; (e: "shift-closed"): void }>();
const toast = useToast();
const confirm = useConfirm();
const { t } = useI18n();
const { currencyCode } = useCurrencyFormatter();
const step = ref<"count" | "review">("count");
const reviewed = ref<ShiftReconciliation | null>(null);
const closing = ref(false);
const problem = ref("");
const formStep = ref<HTMLElement | null>(null);
const schema = toTypedSchema(
  object({
    closing_balance: string().required(t("Closing balance is required"))
      .matches(/^(?:\d+(?:[.,]\d{0,6})?|[.,]\d{1,6})$/, { message: t("Enter a non-negative amount with up to six decimal places."), excludeEmptyString: true }),
    closing_notes: string().nullable().optional(),
    discrepancy_reason: string().nullable().test(
      "reason-for-discrepancy",
      t("A discrepancy reason is required"),
      (value): boolean => !hasDiscrepancy.value || !!value?.trim(),
    ),
  }),
);
const { handleSubmit, errors, defineField, isSubmitting, setErrors, resetForm, validateField, values } = useForm({
  validationSchema: schema,
  initialValues: { closing_balance: "", closing_notes: null, discrepancy_reason: null },
});
const [closingBalance, closingBalanceAttrs] = defineField("closing_balance");
const [closingNotes, closingNotesAttrs] = defineField("closing_notes");
const [discrepancyReason, discrepancyReasonAttrs] = defineField("discrepancy_reason");
const countedCash = computed(() => values.closing_balance?.replace(",", ".") ?? null);
const difference = computed(() =>
  reviewed.value && step.value === "review" && countedCash.value !== null
    ? new Decimal(countedCash.value).minus(reviewed.value.exact.expected_closing)
    : null,
);
const hasDiscrepancy = computed(() => difference.value !== null && !difference.value.isZero());
const discrepancyLabel = computed(() =>
  !hasDiscrepancy.value ? t("No discrepancy") : difference.value?.gt(0) ? t("Overage") : t("Shortage"),
);
const differenceSeverity = computed(() =>
  !hasDiscrepancy.value ? "secondary" : difference.value?.gt(0) ? "warn" : "danger",
);

watch(
  () => props.visible,
  (visible) => {
    if (!visible) return;
    step.value = "count";
    reviewed.value = null;
    problem.value = "";
    resetForm({ values: { closing_balance: "", closing_notes: null, discrepancy_reason: null } });
  },
);

async function reportFieldErrors() {
  await nextTick();
  const controls = formStep.value?.querySelectorAll<HTMLElement>("[aria-invalid='true']");
  if (!controls?.length) return;
  const control = controls[0];
  control?.parentElement?.scrollIntoView({ block: "nearest" });
  control?.focus({ preventScroll: true });
  toast.add({ severity: "error", summary: t("{count} fields need attention", controls.length), life: 3000 });
}

const review = handleSubmit(() => {
  reviewed.value = props.reconciliation;
  problem.value = "";
  step.value = "review";
}, reportFieldErrors);

function submit(): void {
  if (!reviewed.value || closing.value) return;
  if (hasDiscrepancy.value && !values.discrepancy_reason?.trim()) {
    void validateField("discrepancy_reason").then(reportFieldErrors);
    return;
  }

  if (props.forceClose) {
    confirm.require({
      message: t("Are you sure you want to force close this shift?"),
      header: t("Confirm"),
      icon: "fa fa-exclamation-triangle",
      rejectLabel: t("Cancel"),
      rejectClass: "p-button-text",
      acceptLabel: t("Confirm Close"),
      acceptClass: "p-button-danger",
      accept: doClose,
    });
    return;
  }

  doClose();
}

function doClose(): void {
  const closingBalance = countedCash.value;
  if (!reviewed.value || closing.value || !props.visible || closingBalance === null) return;
  closing.value = true;
  problem.value = "";
  const routeName = props.forceClose ? "shifts.force-close" : "shifts.close";
  const reviewToken = reviewed.value.review_token;
  const payload: CloseShiftPayload = { ...values, closing_balance: closingBalance, review_token: reviewToken };
  router.patch(route(routeName, props.shift.id), { ...payload }, {
    onSuccess: () => {
      emit("update:visible", false);
      toast.add({
        severity: "success",
        summary: t("Success"),
        detail: props.forceClose ? t("Shift force closed successfully") : t("Shift closed successfully"),
        life: 3000,
      });
      emit("shift-closed");
    },
    onError: (serverErrors) => {
      const { shift, review_token: tokenError, ...fields } = serverErrors;
      setErrors(Object.fromEntries(Object.entries(fields).map(([field, message]) => [field, t(message)])));
      // The rejected visit already returned fresh props. Invalidate the pinned review, not the counted cash or notes.
      if (shift || tokenError || props.reconciliation.review_token !== reviewToken) {
        problem.value = t(shift ?? tokenError ?? "The cash breakdown changed or has not been reviewed. Refresh it and confirm the close again.");
      }
      if (shift || tokenError || fields.closing_balance || fields.closing_notes || props.reconciliation.review_token !== reviewToken) {
        reviewed.value = null;
        step.value = "count";
      }
      void reportFieldErrors();
    },
    onFinish: () => { closing.value = false; },
  });
}
</script>

<template>
  <div>
    <ConfirmDialog />
    <Dialog
      :visible="visible"
      :header="forceClose ? t('Force Close Shift') : t('Close Shift')"
      modal
      :style="{ width: '560px' }"
      :breakpoints="{ '768px': '95vw' }"
      :closable="!closing" :close-on-escape="!closing"
      @update:visible="emit('update:visible', $event)"
    >
      <p v-if="problem" role="alert" class="mb-4 mt-0 text-sm text-red-700 dark:text-red-300">{{ problem }}</p>
      <div v-if="step === 'count'" ref="formStep" class="flex flex-col gap-4">
        <p class="m-0 text-surface-600 dark:text-surface-300">
          {{ t("Count the cash in the register before reviewing the expected total.") }}
        </p>
        <p class="m-0 text-sm text-surface-600 dark:text-surface-300">{{ t("* Required fields") }}</p>
        <div class="flex flex-col gap-2">
          <div class="flex items-baseline gap-1">
            <label for="closing_balance">{{ t("Counted Cash") }} ({{ currencyCode }})</label>
            <span aria-hidden="true" class="text-red-700 dark:text-red-300">*</span>
          </div>
          <InputText
            id="closing_balance"
            v-model="closingBalance"
            v-bind="closingBalanceAttrs"
            inputmode="decimal"
            aria-required="true"
            :invalid="!!errors.closing_balance"
            :aria-describedby="errors.closing_balance ? 'closing_balance-error' : undefined"
          />
          <small v-if="errors.closing_balance" id="closing_balance-error" class="text-red-700 dark:text-red-300">
            <i class="fa fa-circle-exclamation mr-1" aria-hidden="true" /> {{ errors.closing_balance }}
          </small>
        </div>
        <div class="flex flex-col gap-2">
          <label for="closing_notes">{{ t("Closing Notes") }} ({{ t("Optional") }})</label>
          <Textarea
            id="closing_notes" v-model="closingNotes" v-bind="closingNotesAttrs" rows="3"
            :invalid="!!errors.closing_notes"
            :aria-describedby="errors.closing_notes ? 'closing_notes-error' : undefined"
          />
          <small v-if="errors.closing_notes" id="closing_notes-error" class="text-red-700 dark:text-red-300">
            <i class="fa fa-circle-exclamation mr-1" aria-hidden="true" /> {{ errors.closing_notes }}
          </small>
        </div>
      </div>
      <div v-else-if="reviewed" ref="formStep" class="flex flex-col gap-4">
        <div class="grid grid-cols-2 gap-x-6 gap-y-3 border-y border-surface-200 py-4 dark:border-surface-700">
          <span class="text-surface-600 dark:text-surface-300">{{ t("Opening Balance") }}</span>
          <strong><ShiftAmount :amount="reviewed.exact.opening_balance" /></strong>
          <span class="text-surface-600 dark:text-surface-300">{{ t("Cash Receipts") }} ({{ reviewed.cash_sales_count }})</span>
          <strong><ShiftAmount :amount="reviewed.exact.cash_sales" /></strong>
          <span class="text-surface-600 dark:text-surface-300">{{ t("Cash In") }}</span>
          <strong><ShiftAmount :amount="reviewed.exact.cash_in" /></strong>
          <span class="text-surface-600 dark:text-surface-300">{{ t("Cash Out") }}</span>
          <strong>-<ShiftAmount :amount="reviewed.exact.cash_out" /></strong>
          <span class="border-t border-surface-200 pt-3 font-medium dark:border-surface-700">{{ t("Expected Closing") }}</span>
          <strong class="border-t border-surface-200 pt-3 dark:border-surface-700">
            <ShiftAmount :amount="reviewed.exact.expected_closing" />
          </strong>
          <span class="font-medium">{{ t("Counted Cash") }}</span>
          <strong><ShiftAmount :amount="countedCash" /></strong>
        </div>
        <p v-if="reviewed.has_missing_receipt_evidence" class="m-0 text-sm text-surface-600 dark:text-surface-300">
          {{ t("Some historical cash payments have no receipt evidence. Their applied amounts are included in the cash calculation.") }}
        </p>
        <div class="flex items-center justify-between rounded-md bg-surface-100 p-4 dark:bg-surface-800">
          <span class="font-medium">{{ t("Difference") }}</span>
          <Tag :severity="differenceSeverity">
            {{ discrepancyLabel }}: <ShiftAmount :amount="difference?.abs().toFixed() ?? null" />
          </Tag>
        </div>
        <div v-if="hasDiscrepancy" class="flex flex-col gap-2">
          <p class="m-0 text-sm text-surface-600 dark:text-surface-300">{{ t("* Required fields") }}</p>
          <div class="flex items-baseline gap-1">
            <label for="discrepancy_reason">{{ t("Discrepancy Reason") }}</label>
            <span aria-hidden="true" class="text-red-700 dark:text-red-300">*</span>
          </div>
          <Textarea
            id="discrepancy_reason"
            v-model="discrepancyReason"
            v-bind="discrepancyReasonAttrs"
            rows="3"
            aria-required="true"
            :invalid="!!errors.discrepancy_reason"
            :aria-describedby="errors.discrepancy_reason ? 'discrepancy_reason-error' : undefined"
          />
          <small v-if="errors.discrepancy_reason" id="discrepancy_reason-error" class="text-red-700 dark:text-red-300">
            <i class="fa fa-circle-exclamation mr-1" aria-hidden="true" /> {{ errors.discrepancy_reason }}
          </small>
        </div>
      </div>
      <template #footer>
        <Button v-if="step === 'count'" severity="secondary" :label="t('Cancel')" @click="emit('update:visible', false)" />
        <Button v-if="step === 'count'" :label="t('Review Closing')" :loading="isSubmitting" @click="review" />
        <Button v-if="step === 'review'" severity="secondary" :label="t('Back')" :disabled="closing" @click="step = 'count'" />
        <Button
          v-if="step === 'review'"
          :severity="forceClose ? 'danger' : 'primary'"
          :label="t('Confirm Close')"
          :loading="closing"
          @click="submit"
        />
      </template>
    </Dialog>
  </div>
</template>
