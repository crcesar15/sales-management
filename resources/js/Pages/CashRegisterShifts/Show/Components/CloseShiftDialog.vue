<script setup lang="ts">
import { Button, ConfirmDialog, Dialog, InputText, Tag, Textarea, useConfirm, useToast } from "primevue";
import { useForm } from "vee-validate";
import { toTypedSchema } from "@vee-validate/yup";
import { object, string } from "yup";
import Decimal from "decimal.js";
import axios from "axios";
import { router } from "@inertiajs/vue3";
import { route } from "ziggy-js";
import { computed, nextTick, ref, watch } from "vue";
import { useI18n } from "vue-i18n";
import { useCashRegisterClient } from "@composables/useCashRegisterClient";
import { useCurrencyFormatter } from "@composables/useCurrencyFormatter";
import ShiftAmount from "@pages/CashRegisterShifts/Components/ShiftAmount.vue";
import type { CloseShiftPayload, ReviewedShiftClosing } from "@/Types/cash-register-types";

const props = defineProps<{
  visible: boolean;
  shift: { id: number };
  forceClose?: boolean;
}>();
const emit = defineEmits<{ (e: "update:visible", value: boolean): void; (e: "shift-closed"): void }>();
const toast = useToast();
const confirm = useConfirm();
const { t } = useI18n();
const { currencyCode } = useCurrencyFormatter();
const { reviewClosing } = useCashRegisterClient();
const reviewed = ref<ReviewedShiftClosing | null>(null);
let reviewRequest = 0;
const closing = ref(false);
const problem = ref("");
const formStep = ref<HTMLElement | null>(null);
const schema = toTypedSchema(
  object({
    closing_balance: string().required(t("Closing balance is required"))
      .matches(/^(?:\d+(?:[.,]\d{1,6})?|[.,]\d{1,6})$/, { message: t("Enter a non-negative amount with up to six decimal places."), excludeEmptyString: true }),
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
const difference = computed(() => reviewed.value ? new Decimal(reviewed.value.exact.difference) : null);
const hasDiscrepancy = computed(() => difference.value !== null && !difference.value.isZero());
const discrepancyLabel = computed(() =>
  !hasDiscrepancy.value ? t("No discrepancy") : difference.value?.gt(0) ? t("Overage") : t("Shortage"),
);
const differenceSeverity = computed(() =>
  !hasDiscrepancy.value ? "secondary" : difference.value?.gt(0) ? "warn" : "danger",
);

watch(
  [() => props.visible, () => props.shift.id, () => props.forceClose],
  ([visible]) => {
    reviewRequest++;
    reviewed.value = null;
    if (!visible) return;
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

function recount(): void {
  reviewed.value = null;
  problem.value = "";
  void nextTick(() => formStep.value?.querySelector<HTMLElement>("#closing_balance")?.focus());
}

const review = handleSubmit(async ({ closing_balance }) => {
  if (!props.visible) return;
  const request = ++reviewRequest;
  problem.value = "";
  try {
    const summary = await reviewClosing(props.shift.id, {
      closing_balance: closing_balance.replace(",", "."),
      exceptional: props.forceClose === true,
    });
    if (request !== reviewRequest) return;
    reviewed.value = summary;
    await nextTick();
    formStep.value?.focus({ preventScroll: true });
  } catch (error) {
    if (request !== reviewRequest) return;
    const response = axios.isAxiosError<{ message?: string; errors?: Record<string, string[]> }>(error) ? error.response?.data : undefined;
    const countError = response?.errors?.closing_balance?.[0];
    if (countError) {
      setErrors({ closing_balance: t(countError) });
      void reportFieldErrors();
    } else {
      problem.value = t(response?.message || "Unable to review shift closure");
    }
  }
}, reportFieldErrors);

function submit(): void {
  if (!reviewed.value || reviewed.value.open_drafts_count > 0 || closing.value) return;
  if (hasDiscrepancy.value && !values.discrepancy_reason?.trim()) {
    void validateField("discrepancy_reason").then(reportFieldErrors);
    return;
  }

  if (props.forceClose) {
    const summary = reviewed.value;
    confirm.require({
      message: t("Are you sure you want to force close this shift?"),
      header: t("Confirm"),
      icon: "fa fa-exclamation-triangle",
      rejectLabel: t("Cancel"),
      rejectClass: "p-button-text",
      acceptLabel: t("Confirm exceptional close"),
      acceptClass: "p-button-danger",
      accept: () => { if (reviewed.value === summary) doClose(); },
    });
    return;
  }

  doClose();
}

function doClose(): void {
  const summary = reviewed.value;
  if (!summary || summary.open_drafts_count > 0 || closing.value || !props.visible) return;
  closing.value = true;
  problem.value = "";
  const routeName = props.forceClose ? "shifts.force-close" : "shifts.close";
  const payload: CloseShiftPayload = {
    closing_balance: summary.exact.closing_balance,
    closing_notes: values.closing_notes,
    discrepancy_reason: values.discrepancy_reason,
    review_token: summary.review_token,
  };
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
      const rejection = shift ?? tokenError;
      if (rejection || fields.closing_balance || fields.closing_notes) recount();
      if (rejection) problem.value = t(rejection);
      void reportFieldErrors();
    },
    onHttpException: () => {
      recount();
      problem.value = t("Unable to close shift");
      return false;
    },
    onNetworkError: () => {
      recount();
      problem.value = t("Unable to close shift");
      return false;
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
      :closable="!closing && !isSubmitting" :close-on-escape="!closing && !isSubmitting"
      @update:visible="emit('update:visible', $event)"
    >
      <p v-if="problem" role="alert" class="mb-4 mt-0 text-sm text-red-700 dark:text-red-300">{{ problem }}</p>
      <div v-if="!reviewed" ref="formStep" class="flex flex-col gap-4">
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
            autofocus
            :readonly="isSubmitting"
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
      <div v-else ref="formStep" tabindex="-1" class="flex flex-col gap-4">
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
          <strong><ShiftAmount :amount="reviewed.exact.closing_balance" /></strong>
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
        <p v-if="reviewed.open_drafts_count > 0" role="status" class="m-0 text-sm text-surface-600 dark:text-surface-300">
          {{ t("Complete or discard the active POS sale before closing this shift.") }}
        </p>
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
        <Button v-if="!reviewed" severity="secondary" :label="t('Cancel')" :disabled="isSubmitting || closing" @click="emit('update:visible', false)" />
        <Button v-if="!reviewed" :label="t('Review Closing')" :loading="isSubmitting" :disabled="closing" @click="review" />
        <Button v-if="reviewed" severity="secondary" :label="t('Back')" :disabled="closing" @click="recount" />
        <Button
          v-if="reviewed"
          :severity="forceClose ? 'danger' : 'primary'"
          :label="t(forceClose ? 'Confirm exceptional close' : 'Confirm Close')"
          :disabled="reviewed.open_drafts_count > 0"
          :loading="closing"
          @click="submit"
        />
      </template>
    </Dialog>
  </div>
</template>
