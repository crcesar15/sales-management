<script setup lang="ts">
import { Button, Dialog, Select, Textarea, useToast } from "primevue";
import { router } from "@inertiajs/vue3";
import { useForm } from "vee-validate";
import { toTypedSchema } from "@vee-validate/yup";
import { object, string } from "yup";
import { useI18n } from "vue-i18n";
import { computed, shallowRef, watch } from "vue";
import { route } from "ziggy-js";
import type { CancellationCashierStatus } from "@/Types/sales-order-types";

const props = defineProps<{ saleId: number }>();
const visible = defineModel<boolean>("visible", { required: true });
const { t } = useI18n();
const toast = useToast();
const processing = shallowRef(false);
const serverError = shallowRef("");
const options = computed(() => [
  { value: "ausente", label: t("Absent") },
  { value: "bloqueado", label: t("Blocked") },
]);
const { defineField, errors, handleSubmit, resetForm, setErrors } = useForm({
  validationSchema: toTypedSchema(object({
    cashier_status: string<CancellationCashierStatus>().oneOf(["ausente", "bloqueado"]).required(),
    reason: string().trim().required().max(1000),
  })),
});
const [cashierStatus] = defineField("cashier_status");
const [reason] = defineField("reason");
const canSubmit = computed(() => !!cashierStatus.value && !!reason.value?.trim() && reason.value.trim().length <= 1000);

watch(visible, (open) => {
  if (open) {
    resetForm();
    serverError.value = "";
  }
});

const cancelDraft = handleSubmit((data) => {
  if (!canSubmit.value || processing.value) return;

  processing.value = true;
  serverError.value = "";
  router.patch(route("sales-orders.exceptional-cancel", props.saleId), data, {
    preserveScroll: true,
    onSuccess: () => {
      visible.value = false;
      toast.add({ severity: "success", summary: t("Success"), detail: t("Sales order cancelled successfully"), life: 3000 });
    },
    onError: errors => {
      setErrors({ cashier_status: errors.cashier_status, reason: errors.reason });
      serverError.value = errors.cancellation ?? (!errors.cashier_status && !errors.reason
        ? Object.values(errors)[0] ?? t("Please review the errors in the form")
        : "");
      toast.add({
        severity: "error", summary: t("Error"),
        detail: serverError.value || errors.cashier_status || errors.reason,
        life: 3000,
      });
    },
    onFinish: () => (processing.value = false),
  });
});
</script>

<template>
  <Dialog
    v-model:visible="visible" modal :header="t('Cancel POS draft')" class="w-full max-w-lg"
    :closable="!processing" :close-on-escape="!processing"
  >
    <form id="exceptional-cancellation" class="flex flex-col gap-4" @submit.prevent="cancelDraft">
      <p class="m-0">{{ t("This cancels the draft without closing the shift.") }}</p>
      <div class="flex flex-col gap-2">
        <label for="cashier-status">{{ t("Cashier status") }}</label>
        <Select
          v-model="cashierStatus" input-id="cashier-status" :aria-label="t('Cashier status')"
          :options="options" option-label="label" option-value="value" :disabled="processing"
          :invalid="!!errors.cashier_status" :pt="{ label: { 'aria-required': true, 'aria-describedby': errors.cashier_status ? 'cashier-status-error' : undefined } }"
        />
        <small v-if="errors.cashier_status" id="cashier-status-error" role="alert" class="text-red-600 dark:text-red-400">{{ errors.cashier_status }}</small>
      </div>
      <div class="flex flex-col gap-2">
        <label for="exceptional-cancellation-reason">{{ t("Cancellation Reason") }}</label>
        <Textarea
          id="exceptional-cancellation-reason" v-model="reason" rows="4" required maxlength="1000"
          :disabled="processing" :invalid="!!errors.reason" :aria-describedby="errors.reason ? 'cancellation-reason-error' : undefined"
        />
        <small v-if="errors.reason" id="cancellation-reason-error" role="alert" class="text-red-600 dark:text-red-400">{{ errors.reason }}</small>
      </div>
      <p v-if="serverError" role="alert" class="m-0 text-red-600 dark:text-red-400">{{ serverError }}</p>
    </form>
    <template #footer>
      <Button :label="t('Close')" severity="secondary" :disabled="processing" @click="visible = false" />
      <Button
        type="submit" form="exceptional-cancellation" severity="danger" :label="t('Cancel Order')"
        :loading="processing" :disabled="!canSubmit"
      />
    </template>
  </Dialog>
</template>
