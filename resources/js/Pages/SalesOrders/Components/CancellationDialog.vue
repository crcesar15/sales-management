<script setup lang="ts">
import { router } from "@inertiajs/vue3";
import { toTypedSchema } from "@vee-validate/yup";
import Decimal from "decimal.js";
import { Button, Checkbox, Dialog, InputText, Textarea } from "primevue";
import { useToast } from "primevue/usetoast";
import { useForm } from "vee-validate";
import { computed, nextTick, shallowRef, useTemplateRef, watch } from "vue";
import { useI18n } from "vue-i18n";
import { route } from "ziggy-js";
import { boolean, object, string } from "yup";
import { useCurrencyFormatter } from "@composables/useCurrencyFormatter";
import type { CancellationReturnContext } from "@/Types/sales-order-types";

const props = defineProps<{ saleId: number; context?: CancellationReturnContext | null }>();
const visible = defineModel<boolean>("visible", { required: true });
const { t, te } = useI18n();
const { currencyCode } = useCurrencyFormatter();
const toast = useToast();
const processing = shallowRef(false);
// Keep the reviewed amount and drawer pinned even if Inertia refreshes the page on an error.
const reviewed = shallowRef<CancellationReturnContext | null>(null);
const operationId = shallowRef("");
const serverError = shallowRef("");
const form = useTemplateRef<HTMLFormElement>("form");
const feedback = useTemplateRef<HTMLElement>("feedback");
const amountPattern = /^[0-9]{1,10}(?:\.[0-9]{1,6})?$/;
const amountFields = [
  { name: "cash", label: "Cash returned" },
  { name: "qr", label: "QR returned" },
] as const;

const schema = computed(() => {
  const amount = string().trim().transform((value: string) => value.replace(",", "."));
  const enteredAmount = amount.required().matches(amountPattern, t("Enter a non-negative amount with up to six decimal places."));

  return toTypedSchema(object({
    reason: string().trim().required().max(1000),
    cash: reviewed.value ? enteredAmount : amount,
    qr: reviewed.value ? enteredAmount : amount,
    confirmed: reviewed.value ? boolean().oneOf([true], t("Confirm that you returned the full amount.")).required() : boolean(),
  }));
});
const { defineField, errors, handleSubmit, resetForm, setErrors } = useForm({ validationSchema: schema });
const fieldConfig = { validateOnModelUpdate: false };
const [reason, reasonAttrs] = defineField("reason", fieldConfig);
const [cash, cashAttrs] = defineField("cash", fieldConfig);
const [qr, qrAttrs] = defineField("qr", fieldConfig);
const [confirmed, confirmedAttrs] = defineField("confirmed", fieldConfig);
const amounts = { cash, qr };
const attrs = { cash: cashAttrs, qr: qrAttrs };

watch(visible, (open) => {
  if (!open) return;
  reviewed.value = props.context ?? null;
  operationId.value = "";
  serverError.value = "";
  resetForm({ values: { reason: "", cash: reviewed.value && !reviewed.value.shift ? "0" : "", qr: "", confirmed: false } });
});

async function focusError(): Promise<void> {
  await nextTick();
  (form.value?.querySelector<HTMLElement>("[aria-invalid='true']") ?? feedback.value)?.focus();
}

function reportInvalidFields(fieldErrors: Record<string, string | undefined>): void {
  const count = Object.values(fieldErrors).filter(Boolean).length;
  if (!count) return;
  toast.add({ severity: "error", summary: t("{count} fields need attention", count), life: 3000 });
}

function close(): void {
  if (!processing.value) visible.value = false;
}

const submit = handleSubmit(({ reason, cash, qr, confirmed }) => {
  if (processing.value) return;
  serverError.value = "";
  let refund;
  const context = reviewed.value;
  if (context && cash !== undefined && qr !== undefined && confirmed) {
    const cashAmount = new Decimal(cash);
    if (!cashAmount.plus(qr).eq(context.amount)) {
      serverError.value = t("The returned cash and QR must equal the full amount received.");
      void focusError();
      return;
    }
    operationId.value ||= crypto.randomUUID();
    refund = {
      cash_amount: cash, qr_amount: qr, confirmed, operation_id: operationId.value,
      cash_register_shift_id: cashAmount.gt(0) ? context.shift?.id ?? null : null,
    };
  }

  processing.value = true;
  let rejected = false;
  router.patch(route("sales-orders.cancel", props.saleId), { reason, ...(refund ? { refund } : {}) }, {
    preserveScroll: true,
    onSuccess: () => {
      visible.value = false;
      toast.add({ severity: "success", summary: t("Success"), detail: t("Sales order cancelled successfully"), life: 3000 });
    },
    onError: (rejections) => {
      const localized = (message?: string) => message && te(message) ? t(message) : message;
      const fieldErrors = {
        reason: localized(rejections.reason),
        cash: localized(rejections["refund.cash_amount"]),
        qr: localized(rejections["refund.qr_amount"]),
        confirmed: localized(rejections["refund.confirmed"]),
      };
      setErrors(fieldErrors);
      reportInvalidFields(fieldErrors);
      serverError.value = localized(rejections.refund ?? rejections.cancellation ?? rejections["refund.cash_register_shift_id"] ?? rejections["refund.operation_id"]) ?? "";
      rejected = true;
    },
    onFinish: () => {
      processing.value = false;
      if (rejected) void focusError();
    },
  });
}, ({ errors }) => {
  reportInvalidFields(errors);
  void focusError();
});
</script>

<template>
  <Dialog
    :visible="visible"
    modal
    :header="`${t('Cancel Sales Order')} #${saleId}`"
    :draggable="false"
    :close-on-escape="!processing"
    :close-button-props="{
      severity: 'secondary', text: true, rounded: true, class: 'min-h-11 min-w-11',
      'aria-label': t('Close'), disabled: processing,
    }"
    class="max-h-[calc(100dvh_-_2rem)] w-[calc(100%_-_2rem)] max-w-lg"
    content-class="min-h-0 overscroll-contain"
    @update:visible="close"
  >
    <form id="sales-order-cancellation" ref="form" novalidate :aria-busy="processing" class="flex flex-col gap-4" @submit.prevent="submit">
      <p class="m-0 text-sm text-surface-600 dark:text-surface-300">{{ t("Fields marked * are required.") }}</p>
      <div class="flex flex-col gap-2">
        <label for="cancellation-reason">* {{ t("Cancellation Reason") }}</label>
        <Textarea
          id="cancellation-reason" v-model="reason" v-bind="reasonAttrs" autofocus rows="3" required maxlength="1000"
          :readonly="processing" :invalid="!!errors.reason" :aria-invalid="!!errors.reason"
          :aria-describedby="errors.reason ? 'cancellation-reason-error' : undefined"
        />
        <p v-if="errors.reason" id="cancellation-reason-error" class="m-0 text-sm text-red-700 dark:text-red-300">
          <i class="fa fa-circle-exclamation" aria-hidden="true" /> {{ errors.reason }}
        </p>
      </div>
      <template v-if="reviewed">
        <div class="rounded-lg border border-surface-300 p-3 dark:border-surface-700">
          <p class="m-0 font-semibold tabular-nums">{{ t("Full amount to return: {amount}", { amount: `${currencyCode} ${reviewed.amount}` }) }}</p>
          <p class="mb-0 mt-1 text-sm">{{ t("This records money already returned. It does not send a payment.") }}</p>
          <p v-if="reviewed.shift" class="mb-0 mt-1 text-sm">
            {{ t("Cash shift: {register} (#{id})", reviewed.shift) }}
          </p>
          <p v-else class="mb-0 mt-1 text-sm">{{ t("You have no eligible cash shift at this store. You can only record a QR return.") }}</p>
        </div>
        <p id="refund-amount-help" class="m-0 text-sm text-surface-600 dark:text-surface-300">
          {{ t("Enter 0 for a method not used.") }}
        </p>
        <div v-for="field in amountFields" :key="field.name" class="flex flex-col gap-2">
          <label :for="`refund-${field.name}`">* {{ t(field.label) }} ({{ currencyCode }})</label>
          <InputText
            :id="`refund-${field.name}`" v-model="amounts[field.name].value" v-bind="attrs[field.name].value"
            inputmode="decimal" required autocomplete="off" class="min-h-11 tabular-nums"
            :readonly="processing || (field.name === 'cash' && !reviewed.shift)"
            :invalid="!!errors[field.name]" :aria-invalid="!!errors[field.name]"
            :aria-describedby="errors[field.name] ? `refund-amount-help refund-${field.name}-error` : 'refund-amount-help'"
          />
          <p v-if="errors[field.name]" :id="`refund-${field.name}-error`" class="m-0 text-sm text-red-700 dark:text-red-300">
            <i class="fa fa-circle-exclamation" aria-hidden="true" /> {{ errors[field.name] }}
          </p>
        </div>
        <div>
          <div class="flex min-h-11 items-center gap-2">
            <Checkbox
              v-model="confirmed" v-bind="confirmedAttrs" input-id="refund-confirmed" binary :disabled="processing"
              :invalid="!!errors.confirmed" :pt="{ input: {
                'aria-required': 'true', 'aria-invalid': !!errors.confirmed,
                'aria-describedby': errors.confirmed ? 'refund-confirmed-error' : undefined,
              } }"
            />
            <label for="refund-confirmed">* {{ t("I confirm that I returned the full amount to the customer.") }}</label>
          </div>
          <p v-if="errors.confirmed" id="refund-confirmed-error" class="m-0 text-sm text-red-700 dark:text-red-300">
            <i class="fa fa-circle-exclamation" aria-hidden="true" /> {{ errors.confirmed }}
          </p>
        </div>
      </template>
      <p v-if="serverError" ref="feedback" role="alert" tabindex="-1" class="m-0 text-sm text-red-700 dark:text-red-300">
        <i class="fa fa-circle-exclamation" aria-hidden="true" /> {{ serverError }}
      </p>
    </form>
    <template #footer>
      <div class="flex w-full flex-col gap-2 sm:flex-row sm:justify-end">
        <Button type="button" :label="t('Close')" severity="secondary" outlined class="min-h-11" :disabled="processing" @click="close" />
        <Button
          type="submit" form="sales-order-cancellation" :label="t(reviewed ? 'Record return and cancel sale' : 'Cancel Order')"
          severity="danger" class="min-h-11" :loading="processing" :disabled="processing"
        />
      </div>
    </template>
  </Dialog>
</template>
