<script setup lang="ts">
import { Button, Card, Dialog, InputText, Tag, Textarea, useToast } from "primevue";
import { useForm } from "vee-validate";
import { toTypedSchema } from "@vee-validate/yup";
import { object, string } from "yup";
import Decimal from "decimal.js";
import axios from "axios";
import { router } from "@inertiajs/vue3";
import { route } from "ziggy-js";
import { computed, nextTick, onBeforeUnmount, onMounted, ref, watch } from "vue";
import { useI18n } from "vue-i18n";
import { useCashRegisterClient } from "@composables/useCashRegisterClient";
import { useCurrencyFormatter } from "@composables/useCurrencyFormatter";
import { useDatetimeFormatter } from "@composables/useDatetimeFormatter";
import AdminPageHeader from "@layouts/Components/AdminPageHeader.vue";
import { useQrClosureReview } from "@composables/useQrClosureReview";
import QrClosureEvidence from "@pages/CashRegisterShifts/Components/QrClosureEvidence.vue";
import QrClosureReview from "@pages/CashRegisterShifts/Components/QrClosureReview.vue";
import ShiftAmount from "@pages/CashRegisterShifts/Components/ShiftAmount.vue";
import type { CloseShiftPayload, ReviewedShiftClosing, ShiftClosureResult } from "@/Types/cash-register-types";

const props = defineProps<{
  shift: {
    id: number;
    cash_register?: { name: string; store?: { name: string } | null } | null;
    user?: { full_name: string } | null;
    opened_at?: string | null;
  };
  forceClose?: boolean;
  canForceClose: boolean;
}>();
const emit = defineEmits<{ cancel: [] }>();
const toast = useToast();
const { t } = useI18n();
const { currencyCode } = useCurrencyFormatter();
const { formatDatetime, formatZonedDatetime, formatDateOnly } = useDatetimeFormatter();
const pageHeader = ref<{ focus: () => void } | null>(null);
const result = ref<ShiftClosureResult | null>(null);
const finishing = ref(false);
const exceptionalReview = ref(props.forceClose === true);
const title = computed(() => t(result.value ? "Shift closed" : exceptionalReview.value
  ? reviewed.value ? "Confirm exceptional close" : "Force Close Shift"
  : "Close Shift"));
const context = computed(() => [
  { label: "Shift", value: `#${props.shift.id}` },
  { label: "Store", value: props.shift.cash_register?.store?.name },
  { label: "Cash Register", value: props.shift.cash_register?.name },
  { label: "Cashier", value: props.shift.user?.full_name },
  { label: "Opening Time", value: props.shift.opened_at && formatDatetime(props.shift.opened_at) },
].filter(item => item.value));
const { reviewClosing, closeShift, discardClosingDrafts } = useCashRegisterClient();
const reviewed = ref<ReviewedShiftClosing | null>(null);
const discardableDraftIds = computed(() => reviewed.value?.discardable_draft_ids ?? []);
const draftDialogOpen = ref(false);
const discardingDrafts = ref(false);
let draftSelection: ReviewedShiftClosing | null = null;
const draftDiscardForm = useForm({
  validationSchema: toTypedSchema(object({
    reason: string().trim()
      .test("colleague-draft-discard-reason", t("A reason is required to discard another cashier’s drafts."),
        value => !draftSelection?.draft_discard_requires_reason || !!value)
      .max(1000, t("Enter no more than 1,000 characters.")),
  })),
  initialValues: { reason: "" },
});
const [draftDiscardReason, draftDiscardReasonAttrs] = draftDiscardForm.defineField("reason");
const {
  receipts: qrReceipts, attested: qrAttested, reasons: qrReasons, hasPending: hasPendingQr, ready: qrReady,
  payload: qrPayload, confirmedTotal: qrConfirmedTotal, totalError: qrTotalError, validateTotal: validateQrTotal,
  setTotalError: setQrTotalError, expectedQrTotal, qrTotalDifference, hasTotalDifference: hasQrTotalDifference,
} = useQrClosureReview(() => reviewed.value);
let reviewRequest = 0;
const reviewing = ref<"ordinary" | "exceptional" | null>(null);
const closing = ref(false);
const confirmationAttempted = ref(false);
const problem = ref("");
const formStep = ref<HTMLElement | null>(null);
const reviewHeading = ref<HTMLElement | null>(null);
const discarding = ref(false);
const steps = ["Count", "Review", "Result"] as const;
const currentStep = computed(() => result.value ? 2 : reviewed.value ? 1 : 0);
const schema = toTypedSchema(
  object({
    closing_balance: string().required(t("Closing balance is required"))
      .matches(/^(?:\d+(?:[.,]\d{1,6})?|[.,]\d{1,6})$/, { message: t("Enter a non-negative amount with up to six decimal places."), excludeEmptyString: true }),
    closing_notes: string().nullable().optional(),
    discrepancy_reason: string().nullable().test(
      "exceptional-close-reason",
      t("A reason is required for exceptional closure."),
      (value): boolean => !confirmationAttempted.value || !exceptionalReview.value || !!value?.trim(),
    ),
  }),
);
const { handleSubmit, errors, defineField, isSubmitting, setErrors, validateField, values } = useForm({
  validationSchema: schema,
  initialValues: { closing_balance: "", closing_notes: null, discrepancy_reason: null },
});
const [closingBalance, closingBalanceAttrs] = defineField("closing_balance");
const [closingNotes, closingNotesAttrs] = defineField("closing_notes");
const [discrepancyReason, discrepancyReasonAttrs] = defineField("discrepancy_reason");
const busy = computed(() => isSubmitting.value || reviewing.value !== null || closing.value || discardingDrafts.value);
const difference = computed(() => reviewed.value ? new Decimal(reviewed.value.exact.difference) : null);
const hasDiscrepancy = computed(() => difference.value !== null && !difference.value.isZero());
const timingBlocksOrdinary = computed(() => reviewed.value?.closure_timing === "unknown");
const requiresExceptionalReview = computed(() => hasDiscrepancy.value || timingBlocksOrdinary.value
  || hasPendingQr.value || hasQrTotalDifference.value);
const timingGuidance = computed(() => t("Explain why you are closing without evidence of the original business day."));
const discrepancyLabel = computed(() =>
  !hasDiscrepancy.value ? t("No discrepancy") : difference.value?.gt(0) ? t("Overage") : t("Shortage"),
);
const differenceSeverity = computed(() =>
  !hasDiscrepancy.value ? "secondary" : difference.value?.gt(0) ? "warn" : "danger",
);

function focusCount(): void {
  formStep.value?.querySelector<HTMLElement>("#closing_balance")?.focus({ preventScroll: true });
  formStep.value?.scrollIntoView({ block: "start" });
}

const hasDraft = computed(() => Boolean(values.closing_balance || values.closing_notes || values.discrepancy_reason));
function confirmLeaving(): boolean {
  if (finishing.value) return true;
  if (result.value) return window.confirm(t("Leave without finishing? The closure result will no longer be visible."));
  if (closing.value) return window.confirm(t("The shift is being closed. Leave without seeing the result?"));
  return !hasDraft.value || window.confirm(t("You have unsaved changes. Leave this page without saving?"));
}

function warnBeforeUnload(event: BeforeUnloadEvent): void {
  if (finishing.value || !(hasDraft.value || result.value || closing.value)) return;
  event.preventDefault();
  event.returnValue = true;
}

// Same-document Back/Forward traversals bypass Inertia's before event.
function guardTraversal(event: Event): void {
  const { navigationType, destination } = event as Event & { navigationType: string; destination: { sameDocument: boolean } };
  if (event.cancelable && navigationType === "traverse" && destination.sameDocument && !confirmLeaving()) {
    event.preventDefault();
  }
}

const navigation = typeof window !== "undefined" && "navigation" in window && window.navigation instanceof EventTarget ? window.navigation : null;
let removeBeforeListener: (() => void) | undefined;
onMounted(() => {
  focusCount();
  removeBeforeListener = router.on("before", (event) => {
    if (event.detail.visit.method === "get") return confirmLeaving();
  });
  window.addEventListener("beforeunload", warnBeforeUnload);
  navigation?.addEventListener("navigate", guardTraversal);
});
onBeforeUnmount(() => {
  reviewRequest++;
  removeBeforeListener?.();
  window.removeEventListener("beforeunload", warnBeforeUnload);
  navigation?.removeEventListener("navigate", guardTraversal);
});

function keepCounting(): void {
  discarding.value = false;
  void nextTick(() => {
    if (reviewed.value) reviewHeading.value?.focus();
    else focusCount();
  });
}

function requestCancel(): void {
  if (busy.value || result.value) return;
  if (discarding.value) {
    keepCounting();
  } else if (hasDraft.value) {
    discarding.value = true;
    void nextTick(() => formStep.value?.querySelector<HTMLButtonElement>("#keep-shift-count")?.focus());
  } else {
    emit("cancel");
  }
}

async function reportFieldErrors() {
  await nextTick();
  const controls = formStep.value?.querySelectorAll<HTMLElement>("[aria-invalid='true']");
  if (!controls?.length) return;
  const control = controls[0];
  control?.parentElement?.scrollIntoView({ block: "nearest" });
  control?.focus({ preventScroll: true });
  toast.add({ severity: "error", summary: t("{count} fields need attention", controls.length), life: 3000 });
}

watch(() => props.canForceClose, (allowed) => {
  if (!allowed && !result.value && (exceptionalReview.value || reviewing.value === "exceptional")) {
    exceptionalReview.value = false;
    recount();
  }
});

function recount(): void {
  reviewRequest++;
  confirmationAttempted.value = false;
  draftDialogOpen.value = false;
  reviewed.value = null;
  problem.value = "";
  setErrors({ discrepancy_reason: undefined });
  void nextTick(focusCount);
}

function focusReview(): void {
  reviewHeading.value?.focus({ preventScroll: true });
  formStep.value?.scrollIntoView({ block: "start" });
}

function backToReview(): void {
  if (busy.value || props.forceClose) return;
  const count = reviewed.value?.exact.closing_balance;
  if (count !== undefined) {
    void requestReview(count, false);
  } else {
    exceptionalReview.value = false;
    recount();
  }
}

async function requestReview(count: string, exceptional: boolean): Promise<void> {
  if (reviewing.value || (exceptional && !props.canForceClose)) return;
  const request = ++reviewRequest;
  problem.value = "";
  reviewing.value = exceptional ? "exceptional" : "ordinary";
  try {
    const summary = await reviewClosing(props.shift.id, { closing_balance: count, exceptional });
    if (request !== reviewRequest || (exceptional && !props.canForceClose)) return;
    confirmationAttempted.value = false;
    setErrors({ discrepancy_reason: undefined });
    reviewed.value = summary;
    exceptionalReview.value = exceptional;
    await nextTick();
    focusReview();
  } catch (error) {
    if (request !== reviewRequest) return;
    const response = closureError(error);
    const countError = response?.errors?.closing_balance?.[0];
    if (countError) {
      recount();
      setErrors({ closing_balance: t(countError) });
      void reportFieldErrors();
    } else {
      problem.value = t(response?.message || "Unable to review shift closure");
    }
  } finally {
    reviewing.value = null;
  }
}

function closureError(error: unknown) {
  return axios.isAxiosError<{ message?: string; errors?: Record<string, string[]> }>(error) ? error.response?.data : undefined;
}

const review = handleSubmit(({ closing_balance }) => requestReview(closing_balance.replace(",", "."), exceptionalReview.value), reportFieldErrors);

function openDraftDiscard(): void {
  if (busy.value || !reviewed.value || !discardableDraftIds.value.length) return;
  draftSelection = reviewed.value;
  draftDiscardForm.resetForm();
  draftDialogOpen.value = true;
}

function restoreDraftDiscardFocus(): void {
  if (reviewed.value === draftSelection || reviewing.value) return;
  if (reviewed.value) focusReview();
  else focusCount();
}

function focusDiscardReason(): void {
  void nextTick(() => document.getElementById("shift-draft-discard-reason")?.focus());
  toast.add({ severity: "error", summary: t("{count} fields need attention", 1), life: 3000 });
}

const confirmDraftDiscard = draftDiscardForm.handleSubmit(async ({ reason }) => {
  const selection = draftSelection;
  if (!draftDialogOpen.value || !selection || selection !== reviewed.value || busy.value) return;
  const saleIds = [...(selection.discardable_draft_ids ?? [])];
  if (!saleIds.length) return;
  const exceptional = exceptionalReview.value;
  const request = reviewRequest;
  discardingDrafts.value = true;
  let failure = "";

  try {
    const { discarded_count: discardedCount } = await discardClosingDrafts(
      props.shift.id, saleIds, selection.draft_discard_requires_reason ? reason : undefined,
    );
    toast.add({
      severity: "success",
      summary: t("Drafts discarded"),
      detail: t("{count} drafts were discarded", { count: discardedCount }),
      life: 3000,
    });
  } catch (error) {
    if (request !== reviewRequest) return;
    const response = closureError(error);
    const reasonError = response?.errors?.reason?.[0];
    if (reasonError) {
      draftDiscardForm.setFieldError("reason", t(reasonError));
      focusDiscardReason();
      return;
    }
    failure = t(response?.message || "Unable to discard drafts");
  } finally {
    discardingDrafts.value = false;
  }

  if (request !== reviewRequest) return;
  draftDialogOpen.value = false;
  reviewed.value = null;
  await requestReview(selection.exact.closing_balance, exceptional);
  if (failure && request + 1 === reviewRequest) problem.value = [failure, problem.value].filter(Boolean).join(" ");
}, focusDiscardReason);

function reviewExceptional(): void {
  const summary = reviewed.value;
  if (busy.value || !summary || summary.open_drafts_count > 0 || exceptionalReview.value || !requiresExceptionalReview.value) return;
  void requestReview(summary.exact.closing_balance, true);
}

async function submit(): Promise<void> {
  const summary = reviewed.value;
  const exceptional = exceptionalReview.value;
  if (busy.value || result.value || !summary || !qrReady.value || summary.open_drafts_count > 0
    || (exceptional ? !props.canForceClose : requiresExceptionalReview.value)) return;

  confirmationAttempted.value = true;
  const reason = exceptional ? values.discrepancy_reason?.trim() : null;
  if (exceptional && !reason) {
    void validateField("discrepancy_reason").then(reportFieldErrors);
    return;
  }

  const request = reviewRequest;
  closing.value = true;
  problem.value = "";
  const payload: CloseShiftPayload = {
    closing_balance: summary.exact.closing_balance,
    closing_notes: values.closing_notes,
    discrepancy_reason: reason,
    review_token: summary.review_token,
    ...(qrPayload.value ? { qr_review: qrPayload.value } : {}),
  };
  try {
    const committed = await closeShift(props.shift.id, payload, exceptional);
    if (request !== reviewRequest) return;
    if (!committed) {
      recount();
      problem.value = t("Unable to close shift");
      return;
    }

    result.value = committed;
    await nextTick();
    pageHeader.value?.focus();
  } catch (error) {
    if (request !== reviewRequest) return;
    const response = closureError(error);
    const fields = response?.errors ?? {};
    const qrError = fields["qr_review.confirmed_total"]?.[0];
    if (qrError) {
      setQrTotalError(t(qrError));
      void reportFieldErrors();
      return;
    }
    if (!fields.discrepancy_reason || fields.closing_balance || fields.closing_notes || fields.review_token) recount();
    setErrors(Object.fromEntries(Object.entries(fields).flatMap(([field, [message]]) => message ? [[field, t(message)]] : [])));
    problem.value = fields.discrepancy_reason && !fields.review_token ? ""
      : t(fields.review_token?.[0] ?? response?.message ?? "Unable to close shift");
    void reportFieldErrors();
  } finally {
    closing.value = false;
  }
}

function finish(): void {
  if (!result.value || finishing.value) return;
  finishing.value = true;
  router.visit(route(result.value.can_view_history ? "shifts" : "home"), {
    replace: true,
    onFinish: () => { finishing.value = false; },
  });
}
</script>

<template>
  <section
    id="shift-close-page"
    aria-labelledby="shift-close-title"
    class="mx-auto flex w-full max-w-6xl min-w-0 flex-1 flex-col gap-4 md:gap-6"
    @keydown.esc.stop.prevent="requestCancel"
  >
    <AdminPageHeader ref="pageHeader" :title="title" :compact-title="title" title-id="shift-close-title">
      <template v-if="!result" #actions>
        <Button
          type="button" class="compact-return min-h-11 min-w-11 md:hidden!" icon="fa fa-arrow-left"
          :aria-label="t('Go back')" severity="secondary" text
          :disabled="busy || discarding" @click="requestCancel"
        />
      </template>
    </AdminPageHeader>

    <div ref="formStep" class="@container min-w-0 scroll-mt-20 gap-4 md:gap-6" :class="result || discarding ? 'grid' : 'flex flex-1 flex-col'">
      <Card v-if="discarding" class="mx-auto w-full max-w-xl">
        <template #content>
          <div class="grid gap-4">
            <h2 class="m-0 text-xl font-semibold">{{ t("Leave shift closure?") }}</h2>
            <p class="m-0 text-surface-600 dark:text-surface-300">
              {{ t("Leaving discards the count and notes without closing the shift.") }}
            </p>
            <div class="flex flex-col gap-2 border-t border-surface-300 pt-4 sm:flex-row sm:justify-end dark:border-surface-700">
              <Button type="button" severity="secondary" outlined class="min-h-11" :label="t('Discard count')" @click="emit('cancel')" />
              <Button id="keep-shift-count" type="button" class="min-h-11" :label="t('Keep counting')" @click="keepCounting" />
            </div>
          </div>
        </template>
      </Card>
      <template v-else>
        <ol role="list" :aria-label="t('Shift closure progress')" class="m-0 flex list-none items-center gap-2 p-0 text-sm font-semibold sm:gap-3">
          <li
            v-for="(step, index) in steps"
            :key="step"
            :aria-current="index === currentStep ? 'step' : undefined"
            class="flex min-w-0 items-center gap-1.5 sm:gap-2 [&:not(:last-child)]:flex-1 [&:not(:last-child)]:after:h-px [&:not(:last-child)]:after:flex-1 [&:not(:last-child)]:after:bg-surface-300 dark:[&:not(:last-child)]:after:bg-surface-700"
            :class="index <= currentStep ? 'text-primary' : 'text-surface-600 dark:text-surface-300'"
          >
            <span
              aria-hidden="true"
              class="grid size-7 shrink-0 place-items-center rounded-full border max-[360px]:hidden"
              :class="index <= currentStep ? 'border-primary bg-primary text-primary-contrast' : 'border-surface-400 dark:border-surface-500'"
            >
              <i v-if="index < currentStep" class="fa fa-check text-xs" />
              <template v-else>{{ index + 1 }}</template>
            </span>
            {{ t(step) }}
          </li>
        </ol>
        <p v-if="problem" role="alert" class="m-0 text-sm text-red-700 dark:text-red-300">{{ problem }}</p>

        <Card v-if="result" class="mx-auto w-full max-w-xl">
          <template #content>
            <div class="grid gap-4">
              <div class="flex flex-wrap items-center gap-3">
                <span class="font-medium tabular-nums">{{ t("Shift") }} #{{ result.id }}</span>
                <Tag :severity="result.status === 'forced_close' ? 'warn' : 'success'" :value="t(result.status === 'forced_close' ? 'Exceptional closure' : 'Ordinary closure')" />
              </div>
              <dl class="m-0 grid grid-cols-[minmax(0,1fr)_minmax(0,1fr)] gap-x-3 gap-y-2 border-y border-surface-300 py-4 wrap-anywhere tabular-nums dark:border-surface-700 [&>dd]:m-0 [&>dd]:text-end [&>dd]:font-semibold">
                <dt>{{ t("Cashier") }}</dt>
                <dd>{{ result.user?.full_name ?? t("Unknown") }}</dd>
                <dt>{{ t("Closed by") }}</dt>
                <dd>{{ result.closed_by?.full_name ?? t("Unknown") }}</dd>
                <template v-if="result.business_date !== undefined || result.closure_timing !== undefined">
                  <dt>{{ t("Business day") }}</dt>
                  <dd>
                    <time v-if="result.business_date" :datetime="result.business_date">{{ formatDateOnly(result.business_date) }}</time>
                    <template v-else>{{ t("Unknown") }}</template>
                  </dd>
                </template>
                <dt>{{ t("Closing Time") }}</dt>
                <dd><time :datetime="result.closed_at">{{ formatZonedDatetime(result.closed_at, result.business_timezone) }}</time></dd>
                <dt>{{ t("Expected Closing") }}</dt>
                <dd><ShiftAmount :amount="result.exact.expected_closing" /></dd>
                <dt>{{ t("Counted Cash") }}</dt>
                <dd><ShiftAmount :amount="result.exact.closing_balance" /></dd>
                <dt>{{ t("Difference") }}</dt>
                <dd><ShiftAmount :amount="result.exact.difference" /></dd>
              </dl>
              <QrClosureEvidence v-if="result.qr_review" :review="result.qr_review" />
              <p v-if="result.closure_timing === 'late' || result.closure_timing === 'unknown'" class="m-0 font-semibold">
                {{ t(result.closure_timing === "late" ? "Closure after the business day" : "The original business day is unknown") }}
              </p>
              <div class="flex flex-col sm:flex-row sm:justify-end">
                <Button type="button" class="min-h-11" :label="t('Finish')" :loading="finishing" @click="finish" />
              </div>
            </div>
          </template>
        </Card>

        <div v-else-if="!reviewed" class="grid min-w-0 flex-1 grid-rows-[auto_auto_minmax(min-content,1fr)] items-start gap-4 @min-[46rem]:grid-cols-[minmax(0,2fr)_minmax(0,1fr)] @min-[46rem]:grid-rows-[auto_minmax(min-content,1fr)] @min-[46rem]:gap-6">
          <Card class="min-w-0">
            <template #content>
              <form id="web-shift-count" novalidate class="grid min-w-0 gap-4" @submit.prevent="review">
                <div class="grid gap-2">
                  <h2 class="m-0 text-xl font-semibold">{{ t("Cash count") }}</h2>
                  <p class="m-0 text-surface-600 dark:text-surface-300">
                    {{ t("Count the cash in the register before reviewing the expected total.") }}
                  </p>
                  <p class="m-0 text-sm text-surface-600 dark:text-surface-300">{{ t("* Required fields") }}</p>
                </div>
                <div class="grid min-w-0 gap-2">
                  <label for="closing_balance" class="font-semibold">
                    {{ t("Counted Cash") }} ({{ currencyCode }})
                    <span aria-hidden="true" class="text-red-700 dark:text-red-300">*</span>
                  </label>
                  <InputText
                    id="closing_balance"
                    v-model="closingBalance"
                    v-bind="closingBalanceAttrs"
                    class="min-h-14 w-full min-w-0 text-end text-[2rem]! leading-tight font-bold! tabular-nums"
                    inputmode="decimal"
                    autocomplete="off"
                    :readonly="isSubmitting"
                    aria-required="true"
                    :invalid="!!errors.closing_balance"
                    :aria-describedby="errors.closing_balance ? 'closing_balance-error' : undefined"
                  />
                  <small v-if="errors.closing_balance" id="closing_balance-error" class="text-red-700 dark:text-red-300">
                    <i class="fa fa-circle-exclamation mr-1" aria-hidden="true" /> {{ errors.closing_balance }}
                  </small>
                </div>
                <div class="grid min-w-0 gap-2">
                  <label for="closing_notes" class="font-semibold">{{ t("Closing Notes") }} ({{ t("Optional") }})</label>
                  <Textarea
                    id="closing_notes" v-model="closingNotes" v-bind="closingNotesAttrs" rows="3" class="w-full"
                    :invalid="!!errors.closing_notes"
                    :aria-describedby="errors.closing_notes ? 'closing_notes-error' : undefined"
                  />
                  <small v-if="errors.closing_notes" id="closing_notes-error" class="text-red-700 dark:text-red-300">
                    <i class="fa fa-circle-exclamation mr-1" aria-hidden="true" /> {{ errors.closing_notes }}
                  </small>
                </div>
              </form>
            </template>
          </Card>
          <Card class="min-w-0">
            <template #content>
              <h2 class="m-0 text-xl font-semibold">{{ t("Shift Info") }}</h2>
              <dl class="m-0 divide-y divide-surface-300 wrap-anywhere dark:divide-surface-700">
                <div v-for="item in context" :key="item.label" class="flex flex-wrap items-baseline justify-between gap-x-3 gap-y-1 py-2">
                  <dt class="text-surface-600 dark:text-surface-300">{{ t(item.label) }}</dt>
                  <dd class="m-0 ms-auto text-end font-semibold tabular-nums">{{ item.value }}</dd>
                </div>
              </dl>
              <p class="m-0 flex items-start gap-2 border-t border-surface-300 pt-3 text-sm text-surface-600 dark:border-surface-700 dark:text-surface-300">
                <i class="fa fa-lock mt-1" aria-hidden="true" />
                {{ t("The expected total is shown after counting. Reviewing does not close the shift.") }}
              </p>
            </template>
          </Card>
          <div class="shift-close-actions mt-auto flex flex-col gap-2 border-t border-surface-300 pt-4 @min-[32rem]:flex-row @min-[32rem]:flex-wrap @min-[32rem]:justify-end @min-[46rem]:col-span-2 dark:border-surface-700">
            <Button type="button" severity="contrast" outlined class="min-h-11" :label="t('Cancel')" :disabled="busy" @click="requestCancel" />
            <Button
              v-if="exceptionalReview && !forceClose" type="button" severity="contrast" outlined :label="t('Return to ordinary close')"
              :disabled="busy" class="min-h-11" @click="backToReview"
            />
            <Button type="submit" form="web-shift-count" class="min-h-11" :label="t('Review Closing')" :loading="isSubmitting" :disabled="busy" />
          </div>
        </div>

        <div v-else class="grid min-w-0 flex-1 grid-rows-[auto_auto_minmax(min-content,1fr)] items-start gap-4 @min-[46rem]:grid-cols-[minmax(0,2fr)_minmax(0,1fr)] @min-[46rem]:grid-rows-[auto_minmax(min-content,1fr)] @min-[46rem]:gap-6">
          <Card class="min-w-0">
            <template #content>
              <div class="grid gap-4">
                <h2 ref="reviewHeading" tabindex="-1" class="m-0 scroll-mt-20 text-xl font-semibold">{{ t("Cash") }}</h2>
                <dl class="m-0 grid grid-cols-[minmax(0,1fr)_minmax(0,1fr)] items-baseline gap-3 wrap-anywhere tabular-nums [&>dd]:m-0 [&>dd]:text-end [&>dd]:font-semibold">
                  <dt>{{ t("Counted Cash") }}</dt>
                  <dd><ShiftAmount :amount="reviewed.exact.closing_balance" /></dd>
                  <dt class="border-t border-surface-300 pt-3 dark:border-surface-700">{{ t("Expected Closing") }}</dt>
                  <dd class="border-t border-surface-300 pt-3 dark:border-surface-700"><ShiftAmount :amount="reviewed.exact.expected_closing" /></dd>
                </dl>
                <div class="flex flex-wrap items-center justify-between gap-2 rounded-md bg-surface-100 p-3 dark:bg-surface-800">
                  <span class="font-medium">{{ t("Difference") }}</span>
                  <Tag :severity="differenceSeverity">
                    {{ discrepancyLabel }}: <ShiftAmount :amount="reviewed.exact.difference" />
                  </Tag>
                </div>
                <details>
                  <summary class="min-h-11 cursor-pointer py-3 font-semibold text-primary focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary">
                    {{ t("View cash calculation") }}
                  </summary>
                  <dl class="m-0 grid grid-cols-[minmax(0,1fr)_minmax(0,1fr)] items-baseline gap-3 border-t border-surface-300 py-3 wrap-anywhere tabular-nums dark:border-surface-700 [&>dd]:m-0 [&>dd]:text-end [&>dd]:font-semibold">
                    <dt>{{ t("Opening Balance") }}</dt>
                    <dd><ShiftAmount :amount="reviewed.exact.opening_balance" /></dd>
                    <dt>{{ t("Cash Receipts") }} ({{ reviewed.cash_sales_count }})</dt>
                    <dd><ShiftAmount :amount="reviewed.exact.cash_sales" /></dd>
                    <dt>{{ t("Cash In") }}</dt>
                    <dd><ShiftAmount :amount="reviewed.exact.cash_in" /></dd>
                    <dt>{{ t("Cash Out") }}</dt>
                    <dd>−<ShiftAmount :amount="reviewed.exact.cash_out" /></dd>
                  </dl>
                </details>
                <p v-if="reviewed.has_missing_receipt_evidence" class="m-0 text-sm text-surface-600 dark:text-surface-300">
                  {{ t("Some historical cash payments have no receipt evidence. Their applied amounts are included in the cash calculation.") }}
                </p>
              </div>
            </template>
          </Card>

          <Card class="min-w-0">
            <template #content>
              <div class="grid min-w-0 gap-4">
                <h2 class="m-0 text-xl font-semibold">
                  {{ t(reviewed.open_drafts_count > 0 ? "Drafts must be resolved before closing"
                    : exceptionalReview ? "Closure decision"
                    : !requiresExceptionalReview ? "Closure confirmation"
                    : canForceClose ? "Ordinary closure unavailable" : "You need help to close") }}
                </h2>
                <QrClosureReview
                  v-if="qrReceipts.length" v-model:attested="qrAttested" v-model:reasons="qrReasons"
                  v-model:confirmed-total="qrConfirmedTotal" :receipts="qrReceipts" :disabled="busy"
                  :expected-total="expectedQrTotal" :total-difference="qrTotalDifference" :total-error="qrTotalError"
                  @total-blur="validateQrTotal"
                />
                <p v-if="hasPendingQr" role="status" class="m-0 font-medium">
                  {{ t("Unresolved QR receipts require exceptional closure.") }}
                </p>
                <p v-if="hasQrTotalDifference" role="status" class="m-0 font-medium">
                  {{ t("An unresolved QR total difference requires exceptional closure.") }}
                </p>
                <template v-if="reviewed.closure_timing !== 'on_time'">
                  <p class="m-0 font-semibold">
                    {{ t(reviewed.closure_timing === "late" ? "Closure after the business day" : "The original business day is unknown") }}
                  </p>
                  <dl v-if="reviewed.business_date" class="m-0 flex flex-wrap items-baseline justify-between gap-x-3 gap-y-1 tabular-nums">
                    <dt>{{ t("Business day") }}</dt>
                    <dd class="m-0 font-semibold"><time :datetime="reviewed.business_date">{{ formatDateOnly(reviewed.business_date) }}</time></dd>
                  </dl>
                  <p v-if="timingBlocksOrdinary && reviewed.open_drafts_count === 0 && canForceClose && !exceptionalReview" class="m-0 text-surface-600 dark:text-surface-300">
                    {{ timingGuidance }}
                  </p>
                </template>
                <div v-if="reviewed.open_drafts_count > 0" class="grid gap-3">
                  <p role="status" class="m-0 text-surface-600 dark:text-surface-300">
                    {{ t("{count} saved drafts are still open for this shift", { count: reviewed.open_drafts_count }) }}
                  </p>
                  <template v-if="discardableDraftIds.length">
                    <h3 class="m-0 font-semibold">{{ t("Drafts eligible for discard") }}</h3>
                    <ul role="list" class="m-0 grid list-none divide-y divide-surface-200 p-0 dark:divide-surface-700">
                      <li v-for="id in discardableDraftIds" :key="id" class="py-2 tabular-nums">{{ t("Sale #{id}", { id }) }}</li>
                    </ul>
                    <Button
                      type="button" :label="t('Review draft discard')" severity="danger" outlined class="min-h-11 justify-self-start"
                      :disabled="busy" @click="openDraftDiscard"
                    />
                  </template>
                  <p v-if="reviewed.open_drafts_count > discardableDraftIds.length" class="m-0 text-surface-600 dark:text-surface-300">
                    {{ t("{count} drafts cannot be discarded here and still block closure.", { count: reviewed.open_drafts_count - discardableDraftIds.length }) }}
                  </p>
                </div>
                <template v-else-if="!exceptionalReview && requiresExceptionalReview">
                  <p v-if="!canForceClose || hasDiscrepancy" class="m-0 text-surface-600 dark:text-surface-300">
                    {{ t(canForceClose
                      ? "Review the receipts and movements before deciding. Closing does not adjust the cash."
                      : timingBlocksOrdinary || hasPendingQr || hasQrTotalDifference ? "Ask an authorized person for help today. The shift remains open."
                      : "If the difference persists, ask an authorized person for help today. The shift remains open.") }}
                  </p>
                </template>
                <template v-else>
                  <div v-if="exceptionalReview" class="grid min-w-0 gap-2">
                    <p class="m-0 text-sm text-surface-600 dark:text-surface-300">{{ t("* Required fields") }}</p>
                    <div class="flex items-baseline gap-1">
                      <label for="discrepancy_reason" class="font-semibold">{{ t("Exceptional closure reason") }}</label>
                      <span aria-hidden="true" class="text-red-700 dark:text-red-300">*</span>
                    </div>
                    <p id="discrepancy_reason-hint" class="m-0 text-sm text-surface-600 dark:text-surface-300">
                      {{ t("Explain what you reviewed and why you are closing the shift.") }}
                      <span v-if="timingBlocksOrdinary" class="block">{{ timingGuidance }}</span>
                    </p>
                    <Textarea
                      id="discrepancy_reason"
                      v-model="discrepancyReason"
                      v-bind="discrepancyReasonAttrs"
                      rows="3"
                      class="w-full"
                      aria-required="true"
                      :invalid="!!errors.discrepancy_reason"
                      :readonly="closing"
                      :aria-describedby="errors.discrepancy_reason ? 'discrepancy_reason-hint discrepancy_reason-error' : 'discrepancy_reason-hint'"
                    />
                    <small v-if="errors.discrepancy_reason" id="discrepancy_reason-error" class="text-red-700 dark:text-red-300">
                      <i class="fa fa-circle-exclamation mr-1" aria-hidden="true" /> {{ errors.discrepancy_reason }}
                    </small>
                  </div>
                  <p id="shift-close-consequence" class="m-0 text-surface-600 dark:text-surface-300">
                    {{ t("Confirming will close the shift.") }}
                  </p>
                </template>
              </div>
            </template>
          </Card>
          <div class="shift-close-actions mt-auto flex flex-col gap-2 border-t border-surface-300 pt-4 @min-[32rem]:flex-row @min-[32rem]:flex-wrap @min-[32rem]:justify-end @min-[46rem]:col-span-2 dark:border-surface-700">
            <Button
              type="button" severity="contrast" outlined class="min-h-11"
              :label="t(!exceptionalReview && requiresExceptionalReview && !canForceClose && reviewed.open_drafts_count === 0 ? 'Leave without closing' : 'Cancel')"
              :disabled="busy" @click="requestCancel"
            />
            <Button
              v-if="exceptionalReview && !forceClose"
              type="button" severity="contrast" outlined class="min-h-11" :label="t('Back to review')"
              :disabled="busy" :loading="reviewing === 'ordinary'" @click="backToReview"
            />
            <Button
              type="button" severity="contrast" outlined class="min-h-11" :label="t('Recount cash')"
              :disabled="busy" @click="recount"
            />
            <template v-if="reviewed.open_drafts_count === 0">
              <Button
                v-if="exceptionalReview || !requiresExceptionalReview"
                type="button" class="min-h-11" :severity="exceptionalReview ? 'danger' : 'primary'"
                :label="t(exceptionalReview ? 'Confirm exceptional close' : 'Confirm Close')"
                aria-describedby="shift-close-consequence" :disabled="busy || !qrReady" :loading="closing" @click="submit"
              />
              <Button
                v-else-if="canForceClose" type="button" class="min-h-11" :label="t('Review exceptional close')"
                :disabled="busy" :loading="reviewing === 'exceptional'" @click="reviewExceptional"
              />
            </template>
          </div>
        </div>
      </template>
    </div>
    <Dialog
      v-model:visible="draftDialogOpen"
      modal
      :header="t('Discard reviewed drafts')"
      :closable="false"
      :close-on-escape="!discardingDrafts"
      :draggable="false"
      class="w-[calc(100%_-_2rem)] max-w-lg"
      @after-hide="restoreDraftDiscardFocus"
    >
      <form id="shift-draft-discard" class="grid gap-3" novalidate @submit.prevent="confirmDraftDiscard">
        <p class="m-0">
          {{ t("Discard the {count} reviewed drafts? This does not close the shift.", { count: discardableDraftIds.length }) }}
        </p>
        <div v-if="reviewed?.draft_discard_requires_reason" class="grid gap-2">
          <label for="shift-draft-discard-reason" class="font-semibold">{{ t("Draft discard reason") }}</label>
          <p id="shift-draft-discard-hint" class="m-0 text-sm text-surface-600 dark:text-surface-300">
            {{ t("A reason is required to discard another cashier’s drafts.") }}
          </p>
          <Textarea
            id="shift-draft-discard-reason"
            v-model="draftDiscardReason" v-bind="draftDiscardReasonAttrs" rows="3" maxlength="1000"
            aria-required="true" :invalid="!!draftDiscardForm.errors.value.reason" :readonly="discardingDrafts"
            :aria-describedby="draftDiscardForm.errors.value.reason ? 'shift-draft-discard-hint shift-draft-discard-error' : 'shift-draft-discard-hint'"
          />
          <small v-if="draftDiscardForm.errors.value.reason" id="shift-draft-discard-error" class="text-red-700 dark:text-red-300">
            <i class="fa fa-circle-exclamation mr-1" aria-hidden="true" /> {{ draftDiscardForm.errors.value.reason }}
          </small>
        </div>
      </form>
      <template #footer>
        <div class="flex w-full flex-col gap-2 sm:flex-row sm:flex-wrap sm:justify-end">
          <Button
            type="button" autofocus severity="secondary" outlined class="min-h-11"
            :label="t('Discard none (recommended)')" :disabled="discardingDrafts" @click="draftDialogOpen = false"
          />
          <Button
            type="submit" form="shift-draft-discard" severity="danger" class="min-h-11"
            :label="t('Discard reviewed drafts')" :loading="discardingDrafts" :disabled="discardingDrafts"
          />
        </div>
      </template>
    </Dialog>
  </section>
</template>
