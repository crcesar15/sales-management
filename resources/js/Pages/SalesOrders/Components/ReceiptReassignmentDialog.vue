<script setup lang="ts">
import { router } from "@inertiajs/vue3";
import { Button, Dialog, Select, Textarea, useToast } from "primevue";
import { computed, nextTick, shallowRef } from "vue";
import { useI18n } from "vue-i18n";
import { useForm } from "vee-validate";
import { toTypedSchema } from "@vee-validate/yup";
import { number, object, string } from "yup";
import { route } from "ziggy-js";
import { useAuth } from "@composables/useAuth";
import { useCurrencyFormatter } from "@composables/useCurrencyFormatter";
import { formatSaleAmount, salePrecision } from "@/Utils/salesOrderTotals";
import type { ReceiptReassignmentTarget } from "@app-types/sales-order-types";

const props = defineProps<{
  saleId: number;
  receiptId: number;
  labelPaymentApplication?: boolean;
  appliedAmount: string;
  targets: ReceiptReassignmentTarget[];
}>();
const emit = defineEmits<{ hide: [] }>();
const { t } = useI18n();
const toast = useToast();
const { getSetting } = useAuth();
const { currencyCode } = useCurrencyFormatter();
const money = (value: string) => formatSaleAmount(value, currencyCode, salePrecision(getSetting("finance", "decimal_precision")));
const options = computed(() => props.targets.map((target) => ({
  value: target.id,
  label: t("Sale #{id} · Balance: {balance}", { id: target.id, balance: money(target.exact_outstanding_balance) }),
})));
const visible = shallowRef(true);
const busy = shallowRef(false);
const problem = shallowRef("");

const { defineField, errors, handleSubmit, setErrors } = useForm({
  validationSchema: toTypedSchema(object({
    target_sales_order_id: number().nullable().required(t("Select a destination sale."))
      .test("eligible-target", t("The target sale cannot receive this application."), (id) => props.targets.some((target) => target.id === id)),
    reason: string().trim().required(t("Reason is required")).max(1000, t("Use at most 1,000 characters.")),
  })),
  initialValues: { reason: "" },
});
const [targetId, targetAttrs] = defineField("target_sales_order_id", { validateOnModelUpdate: false });
const [reason, reasonAttrs] = defineField("reason", { validateOnModelUpdate: false });

async function reportFieldErrors() {
  await nextTick();
  const controls = document.querySelectorAll<HTMLElement>("#receipt-reassignment-form [aria-invalid='true']");
  if (!controls.length) return;
  toast.add({ severity: "error", summary: t("{count} fields need attention", controls.length), life: 3000 });
  controls[0].scrollIntoView({ block: "nearest" });
  controls[0].focus({ preventScroll: true });
}

const submit = handleSubmit((values) => {
  if (busy.value) return;
  problem.value = "";
  busy.value = true;
  router.post(route("sales-orders.receipts.reassign", { salesOrder: props.saleId, receipt: props.receiptId }), values, {
    preserveScroll: true,
    onSuccess: () => {
      visible.value = false;
      toast.add({ severity: "success", summary: t("Sales receipt reassigned."), life: 3000 });
    },
    onError: (response) => {
      setErrors({
        target_sales_order_id: response.target_sales_order_id ? t(response.target_sales_order_id) : undefined,
        reason: response.reason ? t(response.reason) : undefined,
      });
      if (response.receipt) problem.value = t(response.receipt);
      void reportFieldErrors();
    },
    onHttpException: (response) => {
      problem.value = response.status === 403 ? t("You no longer have access to this reassignment.") : t("Could not confirm the reassignment. Check the sale before trying again.");
      return false;
    },
    onNetworkError: () => {
      problem.value = t("Could not confirm the reassignment. Check the sale before trying again.");
      return false;
    },
    onFinish: () => { busy.value = false; },
  });
}, reportFieldErrors);
</script>

<template>
  <Dialog
    v-model:visible="visible" modal :header="t(labelPaymentApplication ? 'Reassign payment application #{id}' : 'Reassign receipt #{id}', { id: receiptId })"
    :style="{ width: 'min(30rem, 95vw)' }" :closable="!busy" :close-on-escape="!busy" @after-hide="emit('hide')">
    <form id="receipt-reassignment-form" class="flex flex-col gap-4" novalidate @submit="submit">
      <div>
        <p class="mb-2 font-semibold tabular-nums">{{ t("Sale #{id}", { id: saleId }) }} · {{ money(appliedAmount) }}</p>
        <p class="m-0">{{ t("This annuls the original application and applies the same receipt to another sale. It does not collect or refund money.") }}</p>
      </div>
      <p class="m-0 text-sm text-surface-600 dark:text-surface-300">{{ t("Fields marked * are required.") }}</p>
      <div class="flex flex-col gap-1">
        <label id="receipt-reassignment-target-label" for="receipt-reassignment-target" class="font-medium">
          {{ t("Destination sale") }} <span aria-hidden="true">*</span>
        </label>
        <Select
          v-model="targetId" v-bind="targetAttrs" input-id="receipt-reassignment-target" aria-labelledby="receipt-reassignment-target-label"
          :options="options" option-label="label" option-value="value" :placeholder="t('Select a destination sale.')"
          :invalid="!!errors.target_sales_order_id" :disabled="busy"
          :pt="{ label: { autofocus: true, 'aria-required': 'true', 'aria-describedby': errors.target_sales_order_id ? 'receipt-target-error' : undefined } }" />
        <p v-if="errors.target_sales_order_id" id="receipt-target-error" class="m-0 text-sm text-red-700 dark:text-red-300">
          <i class="fa fa-circle-exclamation" aria-hidden="true"></i> {{ errors.target_sales_order_id }}
        </p>
      </div>
      <div class="flex flex-col gap-1">
        <label for="receipt-reassignment-reason" class="font-medium">{{ t("Reason") }} <span aria-hidden="true">*</span></label>
        <Textarea
          id="receipt-reassignment-reason" v-model="reason" v-bind="reasonAttrs" rows="3" required :disabled="busy"
          :invalid="!!errors.reason" :aria-invalid="!!errors.reason" :aria-describedby="errors.reason ? 'receipt-reason-error' : undefined" />
        <p v-if="errors.reason" id="receipt-reason-error" class="m-0 text-sm text-red-700 dark:text-red-300">
          <i class="fa fa-circle-exclamation" aria-hidden="true"></i> {{ errors.reason }}
        </p>
      </div>
      <p v-if="!options.length" class="m-0" role="status">{{ t("No eligible destination sales remain for this receipt.") }}</p>
      <p v-if="problem" class="m-0 text-red-700 dark:text-red-300" role="alert">{{ problem }}</p>
      <div class="flex flex-wrap justify-end gap-2">
        <Button type="button" :label="t('Cancel')" severity="secondary" outlined :disabled="busy" @click="visible = false" />
        <Button type="submit" :label="t(labelPaymentApplication ? 'Reassign payment application' : 'Reassign receipt')" :loading="busy" :disabled="busy || !options.length" />
      </div>
    </form>
  </Dialog>
</template>
