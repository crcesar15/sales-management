<script setup lang="ts">
import { Button, Dialog, InputText, Tag, Textarea, useConfirm, useToast } from "primevue";
import { useForm } from "vee-validate";
import { toTypedSchema } from "@vee-validate/yup";
import { object, string } from "yup";
import Decimal from "decimal.js";
import { computed, nextTick, onBeforeUnmount, ref, useId, watch } from "vue";
import { useI18n } from "vue-i18n";
import { useCurrencyFormatter } from "@/Composables/useCurrencyFormatter";
import { useDatetimeFormatter } from "@/Composables/useDatetimeFormatter";
import { getPosRequestError, usePosClient } from "@/Composables/usePosClient";
import { useQrClosureReview } from "@composables/useQrClosureReview";
import QrClosureEvidence from "@pages/CashRegisterShifts/Components/QrClosureEvidence.vue";
import QrClosureReview from "@pages/CashRegisterShifts/Components/QrClosureReview.vue";
import ShiftAmount from "@pages/CashRegisterShifts/Components/ShiftAmount.vue";
import type { PosCloseShiftResponse } from "@/Types/pos";
import type { QrClosureAttestation, ReviewedShiftClosing } from "@app-types/cash-register-types";

const props = defineProps<{
  shiftId: number;
  registerName: string;
  storeName: string;
  cashierName?: string | null;
  openedAt: string | null;
  exceptional: boolean;
  allowed: boolean;
  canReviewExceptional: boolean;
}>();

const emit = defineEmits<{ completed: []; "after-hide": [] }>();

const visible = defineModel<boolean>("visible", { default: false });
const { t } = useI18n();
const confirm = useConfirm();
const toast = useToast();
const { currencyCode } = useCurrencyFormatter();
const { formatDatetime, formatZonedDatetime, formatDateOnly } = useDatetimeFormatter();
const titleId = useId();
const formId = useId();
const exceptionalReview = ref(false);
const title = computed(() => t(exceptionalReview.value ? "Confirm exceptional close"
  : props.exceptional ? "Force Close Shift" : "Close Shift"));
const steps = ["count", "review", "complete"] as const;
const stepLabels = { count: "Count", review: "Review", complete: "Result" } as const;
const step = ref<(typeof steps)[number]>("count");
const posClient = usePosClient();
const summary = ref<ReviewedShiftClosing | null>(null);
const { receipts: qrReceipts, attested: qrAttested, reasons: qrReasons, hasPending: hasPendingQr, ready: qrReady, payload: qrPayload }
  = useQrClosureReview(() => summary.value);
let ordinaryReview: ReviewedShiftClosing | null = null;
let reviewRequest = 0;
const reviewing = ref<"ordinary" | "exceptional" | null>(null);
const closedShift = ref<PosCloseShiftResponse["shift"] | null>(null);
const committedQrReview = ref<QrClosureAttestation>();
const discardingDrafts = ref(false);
const closing = ref(false);
const problem = ref("");
const formStep = ref<HTMLElement | null>(null);
const reviewHeading = ref<HTMLElement | null>(null);
const finishedStep = ref<HTMLElement | null>(null);
const footerActions = ref<HTMLElement | null>(null);
const askingToDiscard = ref(false);
const confirmationAttempted = ref(false);

const decimalInput = /^(?:\d+(?:[.,]\d{1,6})?|[.,]\d{1,6})$/;
const schema = toTypedSchema(
  object({
    closing_balance: string().required(t("Closing balance is required")).matches(decimalInput, {
      message: t("Enter a non-negative amount with up to six decimal places."),
      excludeEmptyString: true,
    }),
    closing_notes: string().nullable().optional(),
    discrepancy_reason: string().nullable().test(
      "exceptional-close-reason",
      t("A reason is required for exceptional closure."),
      (value): boolean => !confirmationAttempted.value || !exceptionalReview.value || !!value?.trim(),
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
const timingBlocksOrdinary = computed(() => !!summary.value && summary.value.closure_timing !== "on_time");
const requiresExceptionalReview = computed(() => hasDiscrepancy.value || timingBlocksOrdinary.value || hasPendingQr.value);
const timingGuidance = computed(() => t(summary.value?.closure_timing === "late"
  ? "The business day ended at midnight. Explain the delay even if the cash matches."
  : "Explain why you are closing without evidence of the original business day."));
const discrepancyLabel = computed(() =>
  !hasDiscrepancy.value ? t("No discrepancy") : difference.value?.gt(0) ? t("Overage") : t("Shortage"),
);
const differenceSeverity = computed(() =>
  !hasDiscrepancy.value ? "secondary" : difference.value?.gt(0) ? "warn" : "danger",
);
const busy = computed(() => isSubmitting.value || reviewing.value !== null || closing.value || discardingDrafts.value);
const canConfirmClose = computed(() => props.allowed && !busy.value && qrReady.value && summary.value?.open_drafts_count === 0
  && (exceptionalReview.value ? props.canReviewExceptional : !requiresExceptionalReview.value));

watch([visible, () => props.shiftId, () => props.exceptional, () => props.allowed], ([isVisible]) => {
  reviewRequest++;
  confirmationAttempted.value = false;
  exceptionalReview.value = false;
  ordinaryReview = null;
  summary.value = null;
  if (!isVisible) return;
  step.value = "count";
  askingToDiscard.value = false;
  closedShift.value = null;
  committedQrReview.value = undefined;
  problem.value = "";
  resetForm({ values: { closing_balance: "", closing_notes: null, discrepancy_reason: null } });
});

onBeforeUnmount(() => { reviewRequest++; });

watch(() => props.canReviewExceptional, (allowed) => {
  if (!allowed && step.value !== "complete" && (exceptionalReview.value || reviewing.value === "exceptional")) recount();
});

function focusCount(): void {
  formStep.value?.querySelector<HTMLElement>("#pos-closing-balance")?.focus();
}

function keepCounting(): void {
  askingToDiscard.value = false;
  void nextTick(() => {
    if (step.value === "review") reviewHeading.value?.focus();
    else focusCount();
  });
}

function requestCancel(): void {
  if (busy.value || step.value === "complete" || askingToDiscard.value) return;
  if (!values.closing_balance && !values.closing_notes && !values.discrepancy_reason) {
    visible.value = false;
    return;
  }

  askingToDiscard.value = true;
  void nextTick(() => footerActions.value?.querySelector<HTMLElement>("#pos-keep-counting")?.focus());
}

function handleEscape(event: KeyboardEvent): void {
  if (event.key !== "Escape" || event.isComposing || event.defaultPrevented) return;
  event.preventDefault();
  event.stopPropagation();
  if (askingToDiscard.value) keepCounting();
  else requestCancel();
}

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
  reviewRequest++;
  confirmationAttempted.value = false;
  exceptionalReview.value = false;
  ordinaryReview = null;
  summary.value = null;
  step.value = "count";
  problem.value = "";
  setErrors({ discrepancy_reason: undefined });
  void nextTick(focusCount);
}

function backToReview(): void {
  if (busy.value || !ordinaryReview) return;
  confirmationAttempted.value = false;
  exceptionalReview.value = false;
  summary.value = ordinaryReview;
  ordinaryReview = null;
  problem.value = "";
  setErrors({ discrepancy_reason: undefined });
  void nextTick(() => reviewHeading.value?.focus());
}

async function requestReview(count: string, exceptional: boolean): Promise<void> {
  if (!visible.value || !props.allowed || askingToDiscard.value || reviewing.value
    || (exceptional && !props.canReviewExceptional)) return;
  const request = ++reviewRequest;
  problem.value = "";
  reviewing.value = exceptional ? "exceptional" : "ordinary";

  try {
    const closingSummary = await posClient.reviewClosing({ shift_id: props.shiftId, closing_balance: count, exceptional });
    if (request !== reviewRequest || !props.allowed || (exceptional && !props.canReviewExceptional)) return;
    if (exceptional) ordinaryReview = summary.value;
    summary.value = closingSummary;
    exceptionalReview.value = exceptional;
    step.value = "review";
    await nextTick();
    reviewHeading.value?.focus();
  } catch (error) {
    if (request !== reviewRequest) return;
    const { fields } = getPosRequestError(error);
    if (fields.closing_balance) {
      recount();
      setErrors({ closing_balance: t(fields.closing_balance) });
      void reportFieldErrors();
    } else {
      problem.value = messageFor(error, t("Unable to review shift closure"));
    }
  } finally {
    reviewing.value = null;
  }
}

const review = handleSubmit(({ closing_balance }) => {
  if (step.value === "count") return requestReview(closing_balance.replace(",", "."), props.exceptional);
}, reportFieldErrors);

function reviewExceptional(): void {
  const reviewed = summary.value;
  if (busy.value || !reviewed || reviewed.open_drafts_count > 0 || exceptionalReview.value || !requiresExceptionalReview.value) return;
  void requestReview(reviewed.exact.closing_balance, true);
}

async function confirmClose(): Promise<void> {
  const reviewed = summary.value;
  const exceptional = exceptionalReview.value;
  if (!visible.value || step.value !== "review" || askingToDiscard.value || !canConfirmClose.value || !reviewed) return;

  confirmationAttempted.value = true;
  const reason = exceptional ? values.discrepancy_reason?.trim() : null;
  if (exceptional && !reason) {
    void validateField("discrepancy_reason").then(reportFieldErrors);
    return;
  }

  const request = reviewRequest;
  closing.value = true;
  problem.value = "";
  try {
    const result = await posClient.closeShift({
      closing_balance: reviewed.exact.closing_balance,
      exceptional,
      closing_notes: values.closing_notes,
      discrepancy_reason: reason,
      review_token: reviewed.review_token,
      ...(qrPayload.value ? { qr_review: qrPayload.value } : {}),
    });
    if (request !== reviewRequest) return;
    closedShift.value = result.shift;
    committedQrReview.value = result.summary.qr_review;
    problem.value = "";
    step.value = "complete";
    await nextTick();
    finishedStep.value?.focus();
  } catch (error) {
    if (request !== reviewRequest) return;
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
    defaultFocus: "reject",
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
    :draggable="false"
    :closable="false"
    :close-on-escape="false"
    :dismissable-mask="false"
    :style="{ width: '100vw', maxWidth: '100vw', height: '100dvh', maxHeight: '100dvh', margin: '0' }"
    :pt="{
      root: { 'aria-labelledby': titleId, onKeydown: handleEscape, class: 'rounded-none! border-0! shadow-none!' },
      header: { class: 'border-b border-surface-200 py-2! dark:border-surface-700' },
      content: { class: 'min-h-0 flex-1 overflow-y-auto p-0! bg-surface-50 dark:bg-surface-950' },
      footer: { class: 'shrink-0 border-t border-surface-200 p-0! dark:border-surface-700' },
      transition: { css: false },
    }"
    @after-hide="emit('after-hide')"
  >
    <template #header>
      <div class="mx-auto flex w-full max-w-[60rem] items-center justify-between gap-3">
        <div class="flex min-w-0 items-center gap-3 text-sm sm:text-base">
          <span class="bg-primary text-primary-contrast grid size-9 shrink-0 place-items-center rounded-md">
            <i class="fa fa-cash-register" aria-hidden="true" />
          </span>
          <span class="font-semibold">{{ t("Point of Sale") }}</span>
          <span class="hidden min-w-0 border-l border-surface-200 pl-3 text-surface-700 sm:block dark:border-surface-700 dark:text-surface-300">
            {{ storeName }}
          </span>
        </div>
        <Button
          v-if="step === 'review' && !askingToDiscard"
          type="button" icon="fa fa-xmark" severity="secondary" text class="size-12 shrink-0"
          :aria-label="t('Cancel')" :disabled="busy" @click="requestCancel"
        />
      </div>
    </template>

    <div class="mx-auto w-full max-w-[60rem] px-4 py-5 sm:px-6 sm:py-6">
      <p class="mb-1 mt-0 break-words text-sm text-surface-700 dark:text-surface-300">
        {{ t("Shift") }} #{{ closedShift?.id ?? shiftId }} · {{ closedShift?.cash_register?.name ?? registerName }}
        <span class="sm:hidden"> · {{ storeName }}</span>
      </p>
      <h2 :id="titleId" class="m-0 text-2xl font-bold sm:text-[1.75rem]">{{ title }}</h2>
      <ol role="list" :aria-label="t('Shift closure progress')" class="my-5 flex list-none items-center gap-2 p-0 sm:gap-4">
        <li
          v-for="(item, index) in steps"
          :key="item"
          :aria-current="item === step ? 'step' : undefined"
          class="flex items-center gap-1.5 text-sm font-semibold sm:gap-2 [&:not(:last-child)]:flex-1 [&:not(:last-child)]:after:ml-1 [&:not(:last-child)]:after:h-px [&:not(:last-child)]:after:flex-1 [&:not(:last-child)]:after:bg-surface-300 dark:[&:not(:last-child)]:after:bg-surface-700"
          :class="index <= steps.indexOf(step) ? 'text-primary' : 'text-surface-700 dark:text-surface-300'"
        >
          <span
            aria-hidden="true"
            class="grid size-7 shrink-0 place-items-center rounded-full border max-[360px]:hidden"
            :class="index <= steps.indexOf(step) ? 'bg-primary text-primary-contrast border-transparent' : 'border-surface-400 dark:border-surface-500'"
          >
            <i v-if="index < steps.indexOf(step)" class="fa fa-check text-xs" />
            <template v-else>{{ index + 1 }}</template>
          </span>
          {{ t(stepLabels[item]) }}
        </li>
      </ol>

      <section v-if="askingToDiscard" aria-labelledby="pos-leave-close-title" class="mx-auto max-w-xl border-t border-surface-200 py-5 dark:border-surface-700">
        <h3 id="pos-leave-close-title" class="m-0 text-xl font-semibold">{{ t("Leave shift closure?") }}</h3>
        <p class="mb-0 mt-2 text-surface-700 dark:text-surface-300">{{ t("Leaving discards the count and notes without closing the shift.") }}</p>
      </section>

      <div v-show="!askingToDiscard">
        <p v-if="problem" role="alert" class="mb-4 mt-0 text-sm text-red-700 dark:text-red-300">{{ problem }}</p>
        <div v-if="step === 'count'" class="grid min-w-0 gap-6 md:grid-cols-[minmax(0,1.3fr)_minmax(0,1fr)]">
          <section>
            <h3 class="m-0 text-xl font-semibold">{{ t("Cash count") }}</h3>
            <p class="mb-0 mt-1 text-surface-700 dark:text-surface-300">
              {{ t("Count the cash in the register before reviewing the expected total.") }}
            </p>
            <form :id="formId" ref="formStep" class="mt-5 flex min-w-0 flex-col gap-4" novalidate @submit.prevent="review">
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
                  enterkeyhint="next"
                  autocomplete="off"
                  autofocus
                  :readonly="isSubmitting"
                  class="min-h-16 w-full min-w-0 text-right text-3xl! font-bold! tabular-nums"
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
                  id="pos-closing-notes" v-model="closingNotes" v-bind="closingNotesAttrs" rows="2"
                  class="w-full resize-y" :readonly="isSubmitting"
                  :invalid="!!errors.closing_notes"
                  :aria-describedby="errors.closing_notes ? 'pos-closing-notes-error' : undefined"
                />
                <small v-if="errors.closing_notes" id="pos-closing-notes-error" class="text-red-700 dark:text-red-300">
                  <i class="fa fa-circle-exclamation mr-1" aria-hidden="true" /> {{ errors.closing_notes }}
                </small>
              </div>
            </form>
          </section>

          <aside class="min-w-0 border-t border-surface-200 pt-4 md:border-l md:border-t-0 md:pl-6 md:pt-0 dark:border-surface-700">
            <h3 class="m-0 text-lg font-semibold">{{ t("Shift Details") }}</h3>
            <dl class="my-3 grid grid-cols-[auto_minmax(0,1fr)] gap-x-4 gap-y-2 text-sm">
              <dt>{{ t("Store") }}</dt>
              <dd class="break-words text-right font-medium">{{ storeName }}</dd>
              <dt>{{ t("Cash Register") }}</dt>
              <dd class="break-words text-right font-medium">{{ registerName }}</dd>
              <template v-if="cashierName">
                <dt>{{ t("Cashier") }}</dt>
                <dd class="break-words text-right font-medium">{{ cashierName }}</dd>
              </template>
              <template v-if="openedAt">
                <dt>{{ t("Opening Time") }}</dt>
                <dd class="text-right font-medium">{{ formatDatetime(openedAt) }}</dd>
              </template>
            </dl>
            <p class="m-0 flex items-start gap-2 border-t border-surface-200 pt-3 text-sm text-surface-700 dark:border-surface-700 dark:text-surface-300">
              <i class="fa fa-lock mt-1 text-primary" aria-hidden="true" />
              {{ t("The expected total is shown after counting. Reviewing does not close the shift.") }}
            </p>
          </aside>
        </div>

        <div
          v-else-if="step === 'review' && summary"
          ref="formStep"
          class="grid min-w-0 gap-6 md:grid-cols-[minmax(0,1.3fr)_minmax(0,1fr)]"
        >
          <section>
            <h3 ref="reviewHeading" tabindex="-1" class="m-0 text-xl font-semibold">{{ t("Cash") }}</h3>
            <dl class="my-3 grid grid-cols-[minmax(0,1fr)_auto] gap-x-4 gap-y-2 border-y border-surface-200 py-3 tabular-nums dark:border-surface-700">
              <dt>{{ t("Counted Cash") }}</dt>
              <dd class="text-right font-semibold"><ShiftAmount :amount="summary.exact.closing_balance" /></dd>
              <dt>{{ t("Expected Closing") }}</dt>
              <dd class="text-right font-semibold"><ShiftAmount :amount="summary.exact.expected_closing" /></dd>
            </dl>
            <div class="flex flex-wrap items-center justify-between gap-2 rounded-md bg-surface-100 px-3 py-2 dark:bg-surface-800">
              <span class="font-medium">{{ t("Difference") }}</span>
              <Tag :severity="differenceSeverity" class="tabular-nums">
                {{ discrepancyLabel }}: <ShiftAmount :amount="summary.exact.difference" />
              </Tag>
            </div>
            <details class="mt-2">
              <summary class="min-h-12 cursor-pointer py-3 font-semibold text-primary focus-visible:outline-2 focus-visible:outline-primary">
                {{ t("View cash calculation") }}
              </summary>
              <dl class="m-0 grid grid-cols-[minmax(0,1fr)_auto] gap-x-4 gap-y-2 border-t border-surface-200 py-3 text-sm tabular-nums dark:border-surface-700">
                <dt>{{ t("Opening Balance") }}</dt>
                <dd class="text-right font-medium"><ShiftAmount :amount="summary.exact.opening_balance" /></dd>
                <dt>{{ t("Cash Receipts") }} ({{ summary.cash_sales_count }})</dt>
                <dd class="text-right font-medium"><ShiftAmount :amount="summary.exact.cash_sales" /></dd>
                <dt>{{ t("Cash In") }}</dt>
                <dd class="text-right font-medium"><ShiftAmount :amount="summary.exact.cash_in" /></dd>
                <dt>{{ t("Cash Out") }}</dt>
                <dd class="text-right font-medium">−<ShiftAmount :amount="summary.exact.cash_out" /></dd>
              </dl>
            </details>
            <p v-if="summary.has_missing_receipt_evidence" class="m-0 text-sm text-surface-700 dark:text-surface-300">
              {{ t("Some historical cash payments have no receipt evidence. Their applied amounts are included in the cash calculation.") }}
            </p>
          </section>

          <section class="flex min-w-0 flex-col gap-3 border-t border-surface-200 pt-4 md:border-l md:border-t-0 md:pl-6 md:pt-0 dark:border-surface-700">
            <h3 class="m-0 text-lg font-semibold">
              {{ t(summary.open_drafts_count > 0 ? "Drafts must be resolved before closing"
                : exceptionalReview ? "Closure decision"
                : !requiresExceptionalReview ? "Closure confirmation"
                : canReviewExceptional ? "Ordinary closure unavailable" : "You need help to close") }}
            </h3>
            <QrClosureReview
              v-if="qrReceipts.length" v-model:attested="qrAttested" v-model:reasons="qrReasons"
              :receipts="qrReceipts" :disabled="busy"
            />
            <p v-if="hasPendingQr" role="status" class="m-0 font-medium">
              {{ t("Unresolved QR receipts require exceptional closure.") }}
            </p>
            <template v-if="timingBlocksOrdinary">
              <p class="m-0 font-semibold">
                {{ t(summary.closure_timing === "late" ? "Closure after the business day" : "The original business day is unknown") }}
              </p>
              <dl v-if="summary.business_date" class="m-0 flex flex-wrap items-baseline justify-between gap-x-3 gap-y-1 tabular-nums">
                <dt>{{ t("Business day") }}</dt>
                <dd class="m-0 font-semibold"><time :datetime="summary.business_date">{{ formatDateOnly(summary.business_date) }}</time></dd>
              </dl>
              <p v-if="summary.open_drafts_count === 0 && canReviewExceptional && !exceptionalReview" class="m-0 text-surface-700 dark:text-surface-300">
                {{ timingGuidance }}
              </p>
            </template>
            <div
              v-if="summary.open_drafts_count > 0"
              class="flex flex-col gap-3 rounded-md border border-orange-200 bg-orange-50 p-4 dark:border-orange-700 dark:bg-orange-950"
            >
              <div class="flex items-start gap-3">
                <i class="fa fa-triangle-exclamation mt-0.5 text-orange-600 dark:text-orange-300" aria-hidden="true" />
                <div>
                  <p class="m-0 text-sm text-orange-800 dark:text-orange-200">
                    {{ t("{count} saved drafts are still open for this shift", { count: summary.open_drafts_count }) }}
                  </p>
                </div>
              </div>
              <Button
                :label="t('Discard all drafts')"
                icon="fa fa-trash-can"
                severity="danger"
                outlined
                class="min-h-12"
                :disabled="!allowed || closing"
                :loading="discardingDrafts"
                @click="discardAllDrafts"
              />
            </div>
            <template v-else-if="!exceptionalReview && requiresExceptionalReview">
              <p v-if="!canReviewExceptional || hasDiscrepancy" class="m-0 text-surface-700 dark:text-surface-300">
                {{ t(canReviewExceptional
                  ? "Review the receipts and movements before deciding. Closing does not adjust the cash."
                  : timingBlocksOrdinary || hasPendingQr ? "Ask an authorized person for help today. The shift remains open."
                  : "If the difference persists, ask an authorized person for help today. The shift remains open.") }}
              </p>
            </template>
            <template v-else>
              <div v-if="exceptionalReview" class="flex flex-col gap-2">
                <p class="m-0 text-sm text-surface-600 dark:text-surface-300">{{ t("* Required fields") }}</p>
                <div class="flex items-baseline gap-1">
                  <label for="pos-discrepancy-reason" class="font-medium">{{ t("Exceptional closure reason") }}</label>
                  <span aria-hidden="true" class="text-red-700 dark:text-red-300">*</span>
                </div>
                <p id="pos-discrepancy-reason-hint" class="m-0 text-sm text-surface-600 dark:text-surface-300">
                  {{ t("Explain what you reviewed and why you are closing the shift.") }}
                  <span v-if="timingBlocksOrdinary" class="block">{{ timingGuidance }}</span>
                </p>
                <Textarea
                  id="pos-discrepancy-reason"
                  v-model="discrepancyReason"
                  v-bind="discrepancyReasonAttrs"
                  rows="2"
                  class="w-full resize-y" :readonly="closing"
                  aria-required="true"
                  :invalid="!!errors.discrepancy_reason"
                  :aria-describedby="errors.discrepancy_reason ? 'pos-discrepancy-reason-hint pos-discrepancy-reason-error' : 'pos-discrepancy-reason-hint'"
                />
                <small v-if="errors.discrepancy_reason" id="pos-discrepancy-reason-error" class="text-red-700 dark:text-red-300">
                  <i class="fa fa-circle-exclamation mr-1" aria-hidden="true" /> {{ errors.discrepancy_reason }}
                </small>
              </div>
              <p id="pos-shift-close-consequence" class="m-0 text-surface-700 dark:text-surface-300">{{ t("Confirming will close the shift.") }}</p>
            </template>
          </section>
        </div>

        <section v-else-if="closedShift" class="mx-auto flex max-w-xl flex-col gap-4">
          <div class="flex items-center gap-3">
            <span class="grid size-12 shrink-0 place-items-center rounded-full bg-green-100 text-xl text-green-800 dark:bg-green-950 dark:text-green-300">
              <i class="fa fa-check" aria-hidden="true" />
            </span>
            <div>
              <h3 ref="finishedStep" tabindex="-1" class="m-0 text-xl font-semibold">
                {{ t(closedShift.status === "forced_close" ? "Shift force closed successfully" : "Shift closed successfully") }}
              </h3>
              <p class="m-0 text-surface-700 dark:text-surface-300">{{ t("Final close summary") }}</p>
            </div>
          </div>
          <dl class="m-0 grid grid-cols-2 gap-x-4 gap-y-3 border-y border-surface-200 py-4 tabular-nums dark:border-surface-700">
            <template v-if="closedShift.user">
              <dt>{{ t("Cashier") }}</dt>
              <dd class="break-words text-right font-medium">{{ closedShift.user.full_name }}</dd>
            </template>
            <template v-if="closedShift.closed_by">
              <dt>{{ t("Closed by") }}</dt>
              <dd class="break-words text-right font-medium">{{ closedShift.closed_by.full_name }}</dd>
            </template>
            <template v-if="closedShift.business_date !== undefined || closedShift.closure_timing !== undefined">
              <dt>{{ t("Business day") }}</dt>
              <dd class="text-right font-medium">
                <time v-if="closedShift.business_date" :datetime="closedShift.business_date">{{ formatDateOnly(closedShift.business_date) }}</time>
                <template v-else>{{ t("Unknown") }}</template>
              </dd>
            </template>
            <template v-if="closedShift.closed_at">
              <dt>{{ t("Closing Time") }}</dt>
              <dd class="text-right font-medium"><time :datetime="closedShift.closed_at">{{ formatZonedDatetime(closedShift.closed_at, closedShift.business_timezone) }}</time></dd>
            </template>
            <dt>{{ t("Expected Closing") }}</dt>
            <dd class="text-right font-semibold"><ShiftAmount :amount="closedShift.exact.expected_closing" /></dd>
            <dt>{{ t("Counted Cash") }}</dt>
            <dd class="text-right font-semibold"><ShiftAmount :amount="closedShift.exact.closing_balance" /></dd>
            <dt>{{ t("Difference") }}</dt>
            <dd class="text-right font-semibold"><ShiftAmount :amount="closedShift.exact.difference" /></dd>
          </dl>
          <QrClosureEvidence v-if="committedQrReview" :review="committedQrReview" />
          <p v-if="closedShift.closure_timing === 'late' || (closedShift.closure_timing === 'unknown' && closedShift.business_date)" class="m-0 font-semibold">
            {{ t(closedShift.closure_timing === "late" ? "Closure after the business day" : "The original business day is unknown") }}
          </p>
          <p v-if="closedShift.closing_notes" class="m-0 whitespace-pre-wrap break-words">
            <strong>{{ t("Closing Notes") }}:</strong> {{ closedShift.closing_notes }}
          </p>
        </section>
      </div>
    </div>

    <template #footer>
      <div ref="footerActions" class="mx-auto flex w-full max-w-[60rem] flex-wrap justify-end gap-2 px-4 pt-3 pb-[max(0.75rem,env(safe-area-inset-bottom))] sm:gap-3 sm:px-6">
        <template v-if="askingToDiscard">
          <Button type="button" severity="secondary" outlined :label="t('Discard count')" class="min-h-12 flex-1 sm:flex-none" @click="visible = false" />
          <Button
            id="pos-keep-counting" type="button" :label="t('Keep counting')"
            class="min-h-12 flex-1 sm:flex-none" @click="keepCounting"
          />
        </template>
        <template v-else-if="step === 'count'">
          <Button type="button" severity="secondary" outlined :label="t('Cancel')" :disabled="busy" class="min-h-12 flex-1 sm:flex-none" @click="requestCancel" />
          <Button
            v-if="allowed" type="submit" :form="formId" :label="t('Review Closing')" icon="fa fa-arrow-right" icon-pos="right"
            :loading="isSubmitting" class="min-h-12 flex-1 sm:flex-none"
          />
        </template>
        <template v-else-if="step === 'review'">
          <Button
            v-if="exceptionalReview && ordinaryReview" type="button" severity="secondary" outlined :label="t('Back to review')"
            :disabled="busy" class="min-h-12 flex-1 sm:flex-none" @click="backToReview"
          />
          <Button
            v-else type="button" severity="secondary" outlined :label="t('Recount cash')"
            :disabled="busy" class="min-h-12 flex-1 sm:flex-none" @click="recount"
          />
          <template v-if="summary?.open_drafts_count === 0">
            <Button
              v-if="exceptionalReview || !requiresExceptionalReview"
              type="button" :severity="exceptionalReview ? 'danger' : undefined" :label="t(exceptionalReview ? 'Confirm exceptional close' : 'Confirm Close')"
              aria-describedby="pos-shift-close-consequence" :disabled="!canConfirmClose" :loading="closing" class="min-h-12 flex-1 sm:flex-none" @click="confirmClose"
            />
            <Button
              v-else-if="canReviewExceptional" type="button" :label="t('Review exceptional close')"
              :disabled="busy" :loading="reviewing === 'exceptional'" class="min-h-12 flex-1 sm:flex-none" @click="reviewExceptional"
            />
            <Button
              v-else type="button" severity="secondary" text :label="t('Leave without closing')"
              :disabled="busy" class="min-h-12 flex-1 sm:flex-none" @click="requestCancel"
            />
          </template>
        </template>
        <Button v-else type="button" :label="t('Finish')" class="min-h-12 w-full sm:w-auto" @click="emit('completed')" />
      </div>
    </template>
  </Dialog>
</template>
