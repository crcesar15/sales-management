<script setup lang="ts">
import { Button, Dialog, InputText, Select, Textarea, useToast } from "primevue";
import { router } from "@inertiajs/vue3";
import { computed, nextTick, shallowRef } from "vue";
import { useI18n } from "vue-i18n";
import { useForm } from "vee-validate";
import { toTypedSchema } from "@vee-validate/yup";
import { object, string } from "yup";
import { route } from "ziggy-js";
import Decimal from "decimal.js";
import { cashAmountText, cashDecimalPlaces, useCashPrecision } from "@composables/useCashPrecision";
import ShiftAmount from "@pages/CashRegisterShifts/Components/ShiftAmount.vue";
import type { CashMovementType, CashRegisterShiftResponse, ShiftCorrection, ShiftReconciliation } from "@app-types/cash-register-types";

const props = defineProps<{
  shift: CashRegisterShiftResponse;
  reconciliation: ShiftReconciliation;
  movementId: number | null;
  latest?: ShiftCorrection;
}>();
const emit = defineEmits<{ hide: [] }>();
const { t } = useI18n();
// Vue removes line breaks between elements; keep adjacent text from running together.
const textSeparator = " ";
const toast = useToast();
const { cashError, precisionMessage } = useCashPrecision();
const isMovement = props.movementId !== null;
const currentTarget = computed(() => {
  const movement = props.shift.movements?.find(item => item.id === props.movementId);
  const latest = props.latest;
  const { opening_balance, cash_sales, cash_in, cash_out } = props.reconciliation.exact;
  return {
    previousId: latest?.id ?? null,
    mode: props.shift.status === "open" ? "open" as const : "historical" as const,
    expected: props.shift.status === "open"
      ? new Decimal(opening_balance).plus(cash_sales).plus(cash_in).minus(cash_out)
      : null,
    amount: latest ? latest.amount : movement?.amount ?? props.shift.exact.opening_balance,
    type: latest ? latest.type : movement?.type ?? null,
    precision: movement ? movement.monetary_precision ?? latest?.original_precision ?? null : props.shift.opening_precision ?? latest?.original_precision ?? null,
    evidence: latest?.precision_evidence ?? null,
  };
});
// Pin the predecessor and mode the operator saw, even if Inertia refreshes props.
const target = shallowRef(currentTarget.value);
const visible = shallowRef(true);
const busy = shallowRef(false);
const needsReview = shallowRef(false);
const problem = shallowRef("");
const requestIds = new Map<string, string>();
const types = computed(() => [
  { label: t("Cash In"), value: "cash_in" },
  { label: t("Cash Out"), value: "cash_out" },
]);
const actions = computed(() => [
  { label: t(target.value.amount === null ? "Record linked rectification" : "Annul and replace"), value: "replace" },
  ...(target.value.amount !== null ? [{ label: t("Annul without replacement"), value: "annul" }] : []),
]);

const schema = toTypedSchema(object({
  action: string<"replace" | "annul">().oneOf(["replace", "annul"]).required(t("Choose a correction action.")),
  amount: string().defined().test("cash-amount", (value, context) => {
    if (context.parent.action === "annul") return true;
    if (!value) return context.createError({ message: t("Amount is required") });
    const places = cashDecimalPlaces(value);
    const precision = target.value.precision ?? (isPrecision(context.parent.original_precision) ? Number(context.parent.original_precision) : 6);
    if (places === null || places > precision) return context.createError({ message: precisionMessage(precision) });
    const amount = new Decimal(cashAmountText(value));
    if (isMovement && amount.lt("0.01")) return context.createError({ message: t("Amount must be at least 0.01") });
    return amount.lte("9999999999.999999") || context.createError({ message: t("The amount is outside the supported monetary range.") });
  }),
  type: string<CashMovementType>().oneOf(["cash_in", "cash_out"]).when("action", {
    is: (action: string) => isMovement && action === "replace",
    then: rule => rule.required(t("Movement type is required")),
  }),
  reason: string().trim().required(t("Reason is required")).max(16000, t("Use at most 16,000 characters.")),
  original_precision: string().defined().test("precision", (value, context) => {
    if (target.value.precision !== null) return true;
    if (!value && !precisionDetailRequired(context.parent.action, context.parent.amount, context.parent.precision_evidence?.trim())) return true;
    return isPrecision(value) || context.createError({ message: t("Enter the documented original precision from 0 to 6.") });
  }),
  precision_evidence: string().trim().defined().max(16000, t("Use at most 16,000 characters.")).test("evidence", (value, context) => {
    return target.value.precision !== null || !precisionDetailRequired(context.parent.action, context.parent.amount, context.parent.original_precision) || !!value
      || context.createError({ message: t("Enter a documentary evidence reference.") });
  }),
}));
const { defineField, errors, handleSubmit, setErrors } = useForm({
  validationSchema: schema,
  initialValues: {
    action: "replace", amount: "", type: target.value.type ?? undefined, reason: "", original_precision: "", precision_evidence: "",
  },
});
const [action] = defineField("action");
const [amount] = defineField("amount");
const [type] = defineField("type");
const [reason] = defineField("reason");
const [originalPrecision] = defineField("original_precision");
const [precisionEvidence] = defineField("precision_evidence");
const originalPrecisionRequired = computed(() => precisionDetailRequired(action.value, amount.value, precisionEvidence.value?.trim()));
const precisionEvidenceRequired = computed(() => precisionDetailRequired(action.value, amount.value, originalPrecision.value));

function precisionDetailRequired(action?: string, amount?: string, pairedValue?: string): boolean {
  return !!pairedValue || (action === "replace" && !!cashDecimalPlaces(amount ?? ""));
}

function isPrecision(value: string): boolean {
  return /^[0-6]$/.test(value);
}

function cashEffect(value: string | null, direction: CashMovementType | null | undefined): Decimal {
  const amount = new Decimal(value ?? "0");
  return direction === "cash_out" ? amount.negated() : amount;
}

const expectedAfter = computed(() => {
  if (target.value.expected === null || !action.value || (isMovement && action.value === "replace" && !type.value)) return null;
  const places = cashDecimalPlaces(amount.value ?? "");
  const precision = target.value.precision ?? (isPrecision(originalPrecision.value ?? "") ? Number(originalPrecision.value) : 0);
  if (action.value === "replace" && (places === null || places > precision)) return null;
  const replacement = action.value === "replace" ? cashEffect(cashAmountText(amount.value ?? ""), isMovement ? type.value : null) : new Decimal(0);
  if (action.value === "replace" && isMovement && replacement.abs().lt("0.01")) return null;
  return target.value.expected.minus(cashEffect(target.value.amount, target.value.type)).plus(replacement).toFixed();
});
const title = computed(() => t(isMovement ? "Correct movement" : "Correct opening"));

const hasNewTarget = computed(() => currentTarget.value.mode !== target.value.mode || currentTarget.value.previousId !== target.value.previousId);

function reviewLatest() {
  if (!hasNewTarget.value) {
    router.reload({ only: ["shift", "reconciliation", "corrections", "comparison", "canCorrectOpening", "canCorrectMovements"],
      onSuccess: async () => { await nextTick(); if (hasNewTarget.value) adoptLatestTarget(); },
    });
    return;
  }
  adoptLatestTarget();
}

function adoptLatestTarget() {
  target.value = currentTarget.value;
  // An annulled movement can only receive a linked replacement; do not silently change the draft action.
  if (target.value.amount === null && action.value === "annul") action.value = undefined;
  needsReview.value = false;
  problem.value = "";
  setErrors({ action: undefined, amount: undefined, original_precision: undefined, precision_evidence: undefined });
  void nextTick(() => document.getElementById(isMovement ? "correction-action" : "correction-amount")?.focus());
}

async function reportFieldErrors() {
  await nextTick();
  const controls = document.querySelectorAll<HTMLElement>("#shift-correction-form [aria-invalid='true']");
  if (!controls.length) return;
  toast.add({ severity: "error", summary: t("{count} fields need attention", controls.length), life: 3000 });
  const control = controls[0];
  const errorId = control?.getAttribute("aria-describedby")?.split(" ")[0];
  const field = errorId ? document.getElementById(errorId)?.parentElement : null;
  (field ?? control)?.scrollIntoView({ block: "nearest" });
  control?.focus({ preventScroll: true });
}

const submit = handleSubmit((values) => {
  if (busy.value || needsReview.value) return;
  const replace = values.action === "replace";
  const intent = {
    mode: target.value.mode,
    movement_id: props.movementId,
    previous_id: target.value.previousId,
    action: values.action,
    amount: replace ? cashAmountText(values.amount) : null,
    type: replace && isMovement ? values.type ?? null : null,
    reason: values.reason,
    original_precision: target.value.precision === null && values.original_precision ? Number(values.original_precision) : null,
    precision_evidence: target.value.precision === null ? values.precision_evidence || null : null,
  };
  const signature = JSON.stringify(intent);
  const requestId = requestIds.get(signature) ?? crypto.randomUUID();
  requestIds.set(signature, requestId);
  problem.value = "";
  busy.value = true;
  router.post(route("shifts.corrections.store", { shift: props.shift.id }), { request_id: requestId, ...intent }, {
    preserveScroll: true,
    onSuccess: () => { visible.value = false; },
    onError: async (serverErrors) => {
      const { correction, request_id: requestId, previous_id: predecessor, movement_id: movement, mode, ...fields } = serverErrors;
      setErrors(Object.fromEntries(Object.entries(fields).map(([key, message]) => [key, cashError(message)])));
      const conflict = correction || requestId || predecessor || movement || mode;
      if (conflict) problem.value = cashError(conflict);
      // A rejected Inertia POST returns a fresh detail page. Do not adopt its mode/predecessor until the operator reviews it.
      await nextTick();
      needsReview.value = hasNewTarget.value
        || correction === "The evidence has changed. Review the latest correction before confirming again."
        || correction === "The shift has closed. Review and confirm again as a historical clarification; it will not change the close.";
      if (needsReview.value) {
        if (!problem.value) problem.value = t("The evidence has changed. Review the latest correction before confirming again.");
        void nextTick(() => document.getElementById("correction-review-latest")?.focus());
      } else if (Object.keys(fields).length > 0) {
        void reportFieldErrors();
      }
    },
    onFinish: () => { busy.value = false; },
  });
}, reportFieldErrors);

function dismissFromCollapsedSelect(event: KeyboardEvent) {
  // PrimeVue Select consumes Escape even when its options are closed.
  if (busy.value || !(event.target instanceof HTMLElement) || !event.target.matches('[role="combobox"][aria-expanded="false"]')) return;
  event.preventDefault();
  event.stopPropagation();
  visible.value = false;
}
</script>

<template>
  <Dialog
    v-model:visible="visible" :header="title" modal :closable="!busy" :close-on-escape="!busy"
    :style="{ width: '560px', maxHeight: 'calc(100dvh - 1rem)' }" :breakpoints="{ '768px': '95vw' }" @after-hide="emit('hide')"
  >
    <form id="shift-correction-form" novalidate class="grid gap-4" @submit.prevent="submit" @keydown.esc.capture="dismissFromCollapsedSelect">
      <p class="m-0 text-sm text-surface-700 dark:text-surface-300">
        {{ t(target.mode === 'open' ? 'This changes expected cash, not the physical cash in the drawer.' : 'This is a historical clarification. It will not change the recorded close or the cash in the drawer.') }}
      </p>
      <dl class="m-0 grid grid-cols-[minmax(0,1fr)_minmax(0,1fr)] items-baseline gap-2 border-y border-surface-200 py-3 text-sm wrap-anywhere dark:border-surface-700">
        <template v-if="isMovement">
          <dt>{{ t('Movement') }}</dt><dd class="m-0 text-end">#{{ movementId }}</dd>
        </template>
        <dt>{{ t('Current evidence') }}</dt>{{ textSeparator }}
        <dd class="m-0 text-end font-medium">
          <span v-if="target.amount === null">{{ t('Annulled') }}</span>
          <template v-else><span v-if="target.type">{{ t(target.type === 'cash_in' ? 'Cash In' : 'Cash Out') }} · </span><ShiftAmount :amount="target.amount" /></template>
        </dd>{{ textSeparator }}
        <template v-if="target.previousId !== null">
          <dt>{{ t('Previous correction') }}</dt><dd class="m-0 text-end">#{{ target.previousId }}</dd>
        </template>
        <dt>{{ t('Original precision') }}</dt>
        <dd class="m-0 text-end">{{ target.precision ?? t('Not documented') }}</dd>
        <template v-if="target.evidence">
          <dt>{{ t('Documentary evidence') }}</dt><dd class="m-0 whitespace-pre-line text-end">{{ target.evidence }}</dd>
        </template>
      </dl>
      <div v-if="problem" role="alert" class="text-sm text-red-700 dark:text-red-300">{{ problem }}</div>
      <Button v-if="needsReview" id="correction-review-latest" type="button" outlined :label="t('Review latest evidence')" @click="reviewLatest" />
      <p class="m-0 text-sm text-surface-600 dark:text-surface-300">{{ t("* Required fields") }}</p>
      <div v-if="isMovement" class="grid gap-1">
        <div class="flex items-baseline gap-1">
          <label id="correction-action-label" for="correction-action">{{ t('Action') }}</label>
          <span aria-hidden="true" class="text-red-700 dark:text-red-300">*</span>
        </div>
        <Select
          v-model="action" input-id="correction-action" aria-labelledby="correction-action-label" :options="actions" option-label="label" option-value="value"
          :invalid="!!errors.action" :pt="{ label: { autofocus: true, 'aria-required': true, 'aria-describedby': errors.action ? 'correction-action-error' : undefined } }"
        />
        <small v-if="errors.action" id="correction-action-error" class="text-red-700 dark:text-red-300">
          <i class="fa fa-circle-exclamation mr-1" aria-hidden="true" /> {{ errors.action }}
        </small>
      </div>
      <template v-if="action === 'replace'">
        <div v-if="isMovement" class="grid gap-1">
          <div class="flex items-baseline gap-1">
            <label id="correction-type-label" for="correction-type">{{ t('Movement Type') }}</label>
            <span aria-hidden="true" class="text-red-700 dark:text-red-300">*</span>
          </div>
          <Select
            v-model="type" input-id="correction-type" aria-labelledby="correction-type-label" :options="types" option-label="label" option-value="value"
            :invalid="!!errors.type" :pt="{ label: { 'aria-required': true, 'aria-describedby': errors.type ? 'correction-type-error' : undefined } }"
          />
          <small v-if="errors.type" id="correction-type-error" class="text-red-700 dark:text-red-300">
            <i class="fa fa-circle-exclamation mr-1" aria-hidden="true" /> {{ errors.type }}
          </small>
        </div>
        <div class="grid gap-1">
          <div class="flex items-baseline gap-1">
            <label for="correction-amount">{{ t(isMovement ? 'Replacement amount' : 'New opening balance') }}</label>
            <span aria-hidden="true" class="text-red-700 dark:text-red-300">*</span>
          </div>
          <InputText
            id="correction-amount" v-model="amount" inputmode="decimal" :autofocus="!isMovement"
            aria-required="true" :invalid="!!errors.amount" :aria-describedby="errors.amount ? 'correction-amount-error' : undefined"
          />
          <small v-if="errors.amount" id="correction-amount-error" class="text-red-700 dark:text-red-300">
            <i class="fa fa-circle-exclamation mr-1" aria-hidden="true" /> {{ errors.amount }}
          </small>
        </div>
      </template>
      <div v-if="target.precision === null" class="grid gap-2" aria-describedby="correction-precision-help">
        <p id="correction-precision-help" class="m-0 text-sm text-surface-700 dark:text-surface-300">{{ t('For a fractional amount, enter the original precision and a verifiable document reference. Do not use current settings as evidence.') }}</p>
        <div class="grid gap-1">
          <div class="flex items-baseline gap-1">
            <label for="correction-precision">{{ t('Original precision') }}</label>
            <span v-if="originalPrecisionRequired" aria-hidden="true" class="text-red-700 dark:text-red-300">*</span>
          </div>
          <InputText
            id="correction-precision" v-model="originalPrecision" inputmode="numeric" :invalid="!!errors.original_precision"
            :aria-required="originalPrecisionRequired"
            :aria-describedby="errors.original_precision ? 'correction-precision-error correction-precision-help' : 'correction-precision-help'"
          />
          <small v-if="errors.original_precision" id="correction-precision-error" class="text-red-700 dark:text-red-300">
            <i class="fa fa-circle-exclamation mr-1" aria-hidden="true" /> {{ errors.original_precision }}
          </small>
        </div>
        <div class="grid gap-1">
          <div class="flex items-baseline gap-1">
            <label for="correction-evidence">{{ t('Documentary evidence') }}</label>
            <span v-if="precisionEvidenceRequired" aria-hidden="true" class="text-red-700 dark:text-red-300">*</span>
          </div>
          <InputText
            id="correction-evidence" v-model="precisionEvidence" :invalid="!!errors.precision_evidence"
            :aria-required="precisionEvidenceRequired"
            :aria-describedby="errors.precision_evidence ? 'correction-evidence-error correction-precision-help' : 'correction-precision-help'"
          />
          <small v-if="errors.precision_evidence" id="correction-evidence-error" class="text-red-700 dark:text-red-300">
            <i class="fa fa-circle-exclamation mr-1" aria-hidden="true" /> {{ errors.precision_evidence }}
          </small>
        </div>
      </div>
      <div class="grid gap-1">
        <div class="flex items-baseline gap-1">
          <label for="correction-reason">{{ t('Reason') }}</label>
          <span aria-hidden="true" class="text-red-700 dark:text-red-300">*</span>
        </div>
        <Textarea id="correction-reason" v-model="reason" rows="3" aria-required="true" :invalid="!!errors.reason" :aria-describedby="errors.reason ? 'correction-reason-error' : undefined" />
        <small v-if="errors.reason" id="correction-reason-error" class="text-red-700 dark:text-red-300">
          <i class="fa fa-circle-exclamation mr-1" aria-hidden="true" /> {{ errors.reason }}
        </small>
      </div>
      <p v-if="expectedAfter !== null && !needsReview" class="m-0 font-medium tabular-nums">
        {{ t('Expected cash after correction') }}: <ShiftAmount :amount="expectedAfter" />
      </p>{{ textSeparator }}
    </form>
    <template #footer>
      <Button type="button" severity="secondary" :label="t('Cancel')" :disabled="busy" @click="visible = false" />
      <Button
        type="submit" form="shift-correction-form" :label="t(target.mode === 'open' ? 'Confirm correction' : 'Confirm historical clarification')"
        :loading="busy" :disabled="needsReview"
      />
    </template>
  </Dialog>
</template>
