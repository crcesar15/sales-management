<script setup lang="ts">
import { router } from "@inertiajs/vue3";
import { toTypedSchema } from "@vee-validate/yup";
import { Button, Checkbox, Dialog, Tag, Textarea, useToast } from "primevue";
import { useForm } from "vee-validate";
import { computed, nextTick, shallowRef, useId, useTemplateRef } from "vue";
import { useI18n } from "vue-i18n";
import { boolean, object, string } from "yup";
import { route } from "ziggy-js";
import { useCurrencyFormatter } from "@/Composables/useCurrencyFormatter";
import { useDatetimeFormatter } from "@/Composables/useDatetimeFormatter";
import type { PaymentAnnulmentOffer, SalesOrderPayment } from "@/Types/sales-order-types";
import { formatSaleAmount } from "@/Utils/salesOrderTotals";

const props = defineProps<{
  saleId: number;
  payment: SalesOrderPayment;
  offer: PaymentAnnulmentOffer;
  collectionNumber?: number;
  embedded?: boolean;
}>();
const { t } = useI18n();
const { currencyCode } = useCurrencyFormatter();
const { formatDatetimeWithOffset } = useDatetimeFormatter();
const toast = useToast();
const prefix = useId();
const id = (suffix: string) => `${prefix}-${suffix}`;
const heading = useTemplateRef<HTMLElement>("heading");
const title = computed(() => props.collectionNumber === undefined
  ? t('Annul payment #{id}', { id: props.payment.id })
  : t('Annul collection {number}', { number: props.collectionNumber }));
const paymentLabel = computed(() => props.collectionNumber === undefined
  ? t('Payment #{id}', { id: props.payment.id })
  : t('Collection {number}', { number: props.collectionNumber }));
const applied = computed(() => formatSaleAmount(props.payment.exact.amount, currencyCode, props.payment.exact.amount.split(".")[1]?.length ?? 0));
const visible = shallowRef(false);
const processing = shallowRef(false);
const uncertain = shallowRef(false);
const formError = shallowRef("");
const selection = shallowRef<{ mode: PaymentAnnulmentOffer["mode"]; version: number; operationId: string }>();
let opener: HTMLElement | null = null;
let resolveOpener: (() => HTMLElement | null) | undefined;

const { defineField, errors, resetForm, setErrors, handleSubmit, submitCount } = useForm({
  validationSchema: toTypedSchema(object({
    reason: string().trim().required(() => t("Enter a reason for annulling this payment.")).max(2000, () => t("Use at most 2000 characters.")),
    confirmed: boolean().required().oneOf([true], () => t("Confirm the annulment mode.")),
  })),
});
const [reason, reasonAttrs] = defineField("reason", { validateOnModelUpdate: false });
const [confirmed, confirmedAttrs] = defineField("confirmed", { validateOnModelUpdate: false });
const reasonError = computed(() => submitCount.value > 0 ? errors.value.reason : undefined);
const confirmationError = computed(() => submitCount.value > 0 ? errors.value.confirmed : undefined);

function open(trigger: HTMLElement | null, fallback?: () => HTMLElement | null) {
  opener = trigger;
  resolveOpener = fallback;
  resetForm({ values: { reason: "", confirmed: false } });
  selection.value = { mode: props.offer.mode, version: props.offer.version, operationId: crypto.randomUUID() };
  formError.value = "";
  uncertain.value = false;
  visible.value = true;
}

defineExpose({ open });

function openStandalone(event: MouseEvent) {
  open(event.currentTarget instanceof HTMLElement ? event.currentTarget : null);
}

function focusField(field: string) {
  const input = document.getElementById(id(field));
  input?.scrollIntoView({ block: "nearest" });
  input?.focus({ preventScroll: true });
}

async function afterHide() {
  resetForm();
  await nextTick();
  (opener?.getClientRects().length ? opener : resolveOpener?.() ?? heading.value)?.focus();
  opener = null;
  resolveOpener = undefined;
}

function reportInvalid(invalid: { reason?: string; confirmed?: string }) {
  const count = Object.values(invalid).filter(Boolean).length;
  if (!count) return;
  toast.add({ severity: "error", summary: t("{count} fields need attention", count), life: 3000 });
  void nextTick(() => focusField(invalid.reason ? "reason" : "confirmed"));
}

function unknownOutcome() {
  uncertain.value = true;
  formError.value = t("The result is not confirmed. Try saving again without editing, or close and refresh the sale.");
  return false;
}

const submit = handleSubmit(({ reason }) => {
  if (processing.value || !selection.value) return;
  const { version, operationId, mode } = selection.value;
  processing.value = true;
  formError.value = "";
  router.post(route("sales-orders.payments.annulment.store", [props.saleId, props.payment.id]), {
    reason, mode, expected_version: version, operation_id: operationId,
  }, {
    preserveScroll: true,
    onSuccess: () => { visible.value = false; },
    onError: (serverErrors) => {
      uncertain.value = false;
      const local = { reason: serverErrors.reason };
      setErrors(local);
      formError.value = serverErrors.annulment ?? serverErrors.mode ?? serverErrors.expected_version ?? serverErrors.operation_id ?? "";
      reportInvalid(local);
    },
    onHttpException: ({ status }) => {
      if (status !== 401 && status !== 403 && status !== 404) return unknownOutcome();
      formError.value = t("This annulment is no longer available. Close and refresh the sale.");
      return false;
    },
    onNetworkError: unknownOutcome,
    onFinish: () => { processing.value = false; },
  });
}, ({ errors: invalid }) => reportInvalid(invalid));
</script>

<template>
  <section
    :aria-labelledby="embedded ? undefined : id('heading')"
    :class="embedded
      ? (offer.annulment ? 'mt-2 flex min-w-0 flex-col gap-2' : undefined)
      : 'mt-4 flex min-w-0 flex-col gap-2 border-t border-surface-200 pt-4 dark:border-surface-700'"
  >
    <div v-if="!embedded" class="flex flex-wrap items-center justify-between gap-2">
      <h3 :id="id('heading')" ref="heading" tabindex="-1" class="m-0 text-base font-semibold">
        {{ paymentLabel }} · {{ applied }}
      </h3>
      <Tag v-if="offer.annulment" severity="warn" :value="t('Payment annulled')" />
      <Button v-else-if="offer.can_annul" type="button" severity="danger" outlined :label="title" class="min-h-11 w-full max-w-full sm:w-auto" @click="openStandalone" />
    </div>
    <template v-if="offer.annulment">
      <p class="m-0 text-sm whitespace-pre-wrap wrap-anywhere"><strong>{{ t("Reason") }}:</strong> {{ offer.annulment.reason }}</p>
      <p class="m-0 text-sm text-surface-600 dark:text-surface-300">
        {{ t("Corrected by") }}: {{ t("User #{id}", { id: offer.annulment.actor_id }) }} ·
        <time :datetime="offer.annulment.registered_at">{{ formatDatetimeWithOffset(offer.annulment.registered_at) }}</time>
      </p>
    </template>
    <Dialog
      v-model:visible="visible" modal :header="title" :draggable="false" :closable="!processing" :close-on-escape="!processing"
      :close-button-props="{ severity: 'secondary', text: true, rounded: true, class: 'min-h-11 min-w-11' }"
      class="max-h-[calc(100dvh_-_2rem)] w-[calc(100%_-_2rem)] max-w-xl" @after-hide="afterHide"
    >
      <form :id="id('form')" novalidate class="flex flex-col gap-4" @submit.prevent="submit">
        <p class="m-0">{{ t("This removes {amount} from the sale's applied payments. It does not refund money or change delivery.", { amount: applied }) }}</p>
        <p class="m-0 text-sm">
          {{ t(selection?.mode === 'historical' ? 'The receiving shift is closed. Its saved close will not change.'
            : 'The receiving shift is open. Only a nonexistent cash payment is removed from expected cash.') }}
        </p>
        <p v-if="formError" role="alert" class="m-0 text-sm text-red-700 dark:text-red-300">{{ formError }}</p>
        <fieldset :disabled="processing || uncertain" class="m-0 flex min-w-0 flex-col gap-4 border-0 p-0">
          <div class="flex flex-col gap-1">
            <label :for="id('reason')" class="font-medium">{{ t("Reason") }} <span aria-hidden="true">*</span></label>
            <Textarea
              :id="id('reason')" v-model="reason" v-bind="reasonAttrs" required autofocus maxlength="2000" :rows="3" class="w-full"
              :invalid="!!reasonError" :aria-describedby="reasonError ? id('reason-error') : undefined"
            />
            <small v-if="reasonError" :id="id('reason-error')" class="text-red-700 dark:text-red-300">{{ reasonError }}</small>
          </div>
          <div>
            <label :for="id('confirmed')" class="flex min-h-11 items-center gap-3">
              <Checkbox
                :input-id="id('confirmed')" v-model="confirmed" v-bind="confirmedAttrs" binary required :invalid="!!confirmationError"
                :pt="{ input: { 'aria-describedby': confirmationError ? id('confirmed-error') : undefined } }"
              />
              {{ t(selection?.mode === 'historical' ? 'Confirm historical annulment without replacement' : 'Confirm open-shift annulment without replacement') }} *
            </label>
            <small v-if="confirmationError" :id="id('confirmed-error')" class="text-red-700 dark:text-red-300">{{ confirmationError }}</small>
          </div>
        </fieldset>
      </form>
      <template #footer>
        <div class="flex w-full flex-col-reverse gap-2 sm:w-auto sm:flex-row">
          <Button type="button" :label="t('Cancel')" severity="secondary" outlined :disabled="processing" class="min-h-11 w-full sm:w-auto" @click="visible = false" />
          <Button type="submit" :form="id('form')" :label="t('Annul payment')" severity="danger" :loading="processing" class="min-h-11 w-full sm:w-auto" />
        </div>
      </template>
    </Dialog>
  </section>
</template>
