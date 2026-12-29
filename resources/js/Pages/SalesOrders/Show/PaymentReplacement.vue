<script setup lang="ts">
import { router } from "@inertiajs/vue3";
import { toTypedSchema } from "@vee-validate/yup";
import { Button, Dialog, InputText, Textarea, useToast } from "primevue";
import { useForm } from "vee-validate";
import { computed, nextTick, shallowRef, useId } from "vue";
import { useI18n } from "vue-i18n";
import { object, string } from "yup";
import { route } from "ziggy-js";
import { useCurrencyFormatter } from "@composables/useCurrencyFormatter";
import type { PaymentReplacementTarget } from "@app-types/sales-order-types";
import { collectionQuote } from "@/Utils/collectionQuote";
import { formatSaleAmount, saleDecimal } from "@/Utils/salesOrderTotals";

const props = defineProps<{
  saleId: number;
  target: PaymentReplacementTarget;
  collectionNumber?: number;
  received: string;
  applied: string;
  balance: string;
  stale: boolean;
}>();
const emit = defineEmits<{ closed: [saved: boolean] }>();
const { t, locale } = useI18n();
const { currencyCode } = useCurrencyFormatter();
const toast = useToast();
const prefix = useId();
const id = (name: string) => `${prefix}-${name}`;
const visible = shallowRef(true);
const processing = shallowRef(false);
const uncertain = shallowRef(false);
const unavailable = shallowRef(false);
const formError = shallowRef("");
let saved = false;
const requests = new Map<string, string>();
const precision = props.target.monetary_precision;
const separator = computed(() => new Intl.NumberFormat(locale.value, { minimumFractionDigits: 1 }).formatToParts(0)
  .find((part) => part.type === "decimal")?.value ?? ".");
const money = (value: string | null) => formatSaleAmount(value, currencyCode, precision).replace(".", separator.value);
const room = saleDecimal(props.balance).plus(props.applied);
const maxAmount = collectionQuote(room.toFixed(), precision);
const blocked = computed(() => unavailable.value || (props.stale && !uncertain.value));
const feedback = computed(() => formError.value || (props.stale ? t("The payment or shift has changed. Review it before replacing the amount.") : ""));
const fields = ["received_amount", "reason", "evidence"] as const;
type Field = typeof fields[number];

function exactAmount(value = "") {
  const normalized = value.trim().split(separator.value).join(".");
  if ((separator.value !== "." && value.includes(".")) || !/^\d{1,10}(?:\.\d{1,6})?$/.test(normalized)) return null;
  const amount = saleDecimal(normalized);
  return amount.gt(0) && amount.decimalPlaces() <= precision ? amount : null;
}

const { defineField, errors, handleSubmit, setErrors } = useForm({
  initialValues: { received_amount: "", reason: "", evidence: "" },
  validationSchema: toTypedSchema(object({
    received_amount: string().defined().test("amount", function (value) {
      const amount = exactAmount(value);
      const message = !amount ? t("Enter a positive amount with up to {precision} decimal places.", { precision })
        : amount.eq(props.received) ? t("Enter an amount different from the recorded amount.")
          : amount.gt(maxAmount) ? t("The replacement cannot create excess or a refund.") : null;
      return message === null || this.createError({ message });
    }),
    reason: string().trim().required(() => t("Enter a reason for correcting this payment.")).max(2000, () => t("Use at most 2000 characters.")),
    evidence: string().trim().required(() => t("Describe the evidence for the corrected amount.")).max(2000, () => t("Use at most 2000 characters.")),
  })),
});
const validation = { validateOnModelUpdate: false, validateOnBlur: true, validateOnChange: false, validateOnInput: false };
const [amount, amountAttrs] = defineField("received_amount", validation);
const [reason, reasonAttrs] = defineField("reason", validation);
const [evidence, evidenceAttrs] = defineField("evidence", validation);
const after = computed(() => {
  const received = exactAmount(amount.value);
  if (!received || received.gt(maxAmount) || received.eq(props.received)) return null;
  return { received: received.toFixed(), balance: received.gte(room) ? "0" : room.minus(received).toFixed() };
});

function focusField(field: Field) {
  const input = document.getElementById(id(field));
  input?.scrollIntoView({ block: "nearest" });
  input?.focus({ preventScroll: true });
}

function reportInvalid(fieldErrors: Partial<Record<Field, string>>) {
  const invalid = fields.filter((field) => fieldErrors[field]);
  const first = invalid[0];
  if (!first) return;
  toast.add({ severity: "error", summary: t("{count} fields need attention", invalid.length), life: 3000 });
  void nextTick(() => focusField(first));
}

function unknownOutcome() {
  uncertain.value = true;
  formError.value = t("The result is not confirmed. Try saving again without editing, or close and refresh the sale.");
  return false;
}

const submit = handleSubmit((values) => {
  if (processing.value || blocked.value) return;
  const received = exactAmount(values.received_amount);
  if (!received) return;
  const payload = {
    received_amount: received.toFixed(), reason: values.reason, evidence: values.evidence,
    expected_version: props.target.expected_version, mode: props.target.mode,
  };
  // A changed payload is a new operation; an exact replay keeps its original identity.
  const signature = JSON.stringify(payload);
  const operationId = requests.get(signature) ?? crypto.randomUUID();
  requests.set(signature, operationId);
  processing.value = true;
  formError.value = "";
  router.post(route("sales-orders.payments.replacement.store", [props.saleId, props.target.payment_id]), {
    ...payload, operation_id: operationId,
  }, {
    preserveScroll: true,
    onSuccess: () => { saved = true; visible.value = false; },
    onError: (response) => {
      processing.value = false;
      uncertain.value = false;
      const local = { received_amount: response.received_amount, reason: response.reason, evidence: response.evidence };
      setErrors(local);
      formError.value = response.replacement ?? response.expected_version ?? response.mode ?? response.operation_id ?? "";
      reportInvalid(local);
    },
    onHttpException: ({ status }) => {
      if (![401, 403, 404, 419].includes(status)) return unknownOutcome();
      unavailable.value = true;
      formError.value = t("This correction is no longer available. Close and refresh the sale.");
      return false;
    },
    onNetworkError: unknownOutcome,
    onFinish: () => { processing.value = false; },
  });
}, ({ errors: invalid }) => reportInvalid(invalid));
</script>

<template>
  <Dialog
    v-model:visible="visible" modal
    :header="collectionNumber === undefined ? t('Correct amount for payment #{id}', { id: target.active_payment_id }) : t('Correct amount for collection {number}', { number: collectionNumber })"
    :draggable="false" :closable="!processing" :close-on-escape="!processing"
    :close-button-props="{ severity: 'secondary', text: true, rounded: true, class: 'min-h-11 min-w-11' }"
    class="max-h-[calc(100dvh_-_2rem)] w-[calc(100%_-_2rem)] max-w-xl" @after-hide="emit('closed', saved)"
  >
    <form :id="id('form')" novalidate class="flex flex-col gap-4" @submit.prevent="submit">
      <div class="grid gap-2 text-sm">
        <p class="m-0">{{ t('The corrected amount replaces the current payment. This does not collect or refund money.') }}</p>
        <p class="m-0">{{ t(target.mode === 'open'
          ? 'The receiving shift will count only the corrected amount.'
          : 'The recorded close stays unchanged. The correction is linked to the receiving shift and adds no money to the current shift.') }}</p>
      </div>
      <p v-if="feedback" role="alert" class="m-0 text-sm text-red-700 dark:text-red-300">{{ feedback }}</p>
      <p class="m-0 text-sm text-surface-600 dark:text-surface-300">{{ t('* Required fields') }}</p>
      <fieldset :disabled="processing || blocked || uncertain" class="m-0 flex min-w-0 flex-col gap-4 border-0 p-0">
        <div class="flex flex-col gap-1">
          <label :for="id('received_amount')" class="font-medium">{{ t('Corrected amount received ({currency})', { currency: currencyCode }) }} <span aria-hidden="true">*</span></label>
          <InputText
            :id="id('received_amount')" v-model="amount" v-bind="amountAttrs" required autofocus inputmode="decimal" class="min-h-11 w-full"
            :invalid="!!errors.received_amount" :aria-invalid="!!errors.received_amount"
            :aria-describedby="errors.received_amount ? `${id('amount-help')} ${id('received_amount-error')}` : id('amount-help')"
          />
          <small :id="id('amount-help')" class="text-surface-600 dark:text-surface-300">
            {{ precision === 0 ? t('Enter a whole amount without grouping separators.')
              : t('Use {separator} for decimals (up to {precision} places). Do not use grouping separators.', { separator, precision }) }}
          </small>
          <small v-if="errors.received_amount" :id="id('received_amount-error')" class="text-red-700 dark:text-red-300">
            <i class="fa fa-circle-exclamation" aria-hidden="true" /> {{ errors.received_amount }}
          </small>
        </div>
        <div v-for="field in ['reason', 'evidence'] as const" :key="field" class="flex flex-col gap-1">
          <label :for="id(field)" class="font-medium">{{ t(field === 'reason' ? 'Reason' : 'Correction evidence') }} <span aria-hidden="true">*</span></label>
          <Textarea
            v-if="field === 'reason'" :id="id(field)" v-model="reason" v-bind="reasonAttrs" required maxlength="2000" :rows="2" class="w-full"
            :invalid="!!errors[field]" :aria-invalid="!!errors[field]" :aria-describedby="errors[field] ? id(`${field}-error`) : undefined"
          />
          <Textarea
            v-else :id="id(field)" v-model="evidence" v-bind="evidenceAttrs" required maxlength="2000" :rows="2" class="w-full"
            :invalid="!!errors[field]" :aria-invalid="!!errors[field]" :aria-describedby="errors[field] ? id(`${field}-error`) : undefined"
          />
          <small v-if="errors[field]" :id="id(`${field}-error`)" class="text-red-700 dark:text-red-300">
            <i class="fa fa-circle-exclamation" aria-hidden="true" /> {{ errors[field] }}
          </small>
        </div>
      </fieldset>
      <dl class="m-0 grid grid-cols-[minmax(0,1fr)_auto] gap-2 border-t border-surface-200 pt-3 text-sm wrap-anywhere dark:border-surface-700 [&>dd]:m-0 [&>dd]:text-end [&>dd]:font-semibold [&>dd]:tabular-nums">
        <dt>{{ t('Amount received before correction') }}</dt><dd>{{ money(received) }}</dd>
        <dt>{{ t('Amount received after correction') }}</dt><dd>{{ money(after?.received ?? null) }}</dd>
        <dt>{{ t('Sale balance before correction') }}</dt><dd>{{ money(balance) }}</dd>
        <dt>{{ t('Sale balance after correction') }}</dt><dd>{{ money(after?.balance ?? null) }}</dd>
      </dl>
    </form>
    <template #footer>
      <div class="flex w-full flex-col gap-2 sm:w-auto sm:flex-row">
        <Button type="button" :label="t('Cancel')" severity="secondary" outlined :disabled="processing" class="min-h-11" @click="visible = false" />
        <Button type="submit" :form="id('form')" :label="t(processing ? 'Saving…' : 'Save correction')" :loading="processing" :disabled="processing || blocked" class="min-h-11" />
      </div>
    </template>
  </Dialog>
</template>
