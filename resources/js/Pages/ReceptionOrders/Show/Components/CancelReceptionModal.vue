<script setup lang="ts">
import { Dialog, Button, Textarea, useToast } from "primevue";
import { router } from "@inertiajs/vue3";
import { useI18n } from "vue-i18n";
import { route } from "ziggy-js";
import { ref, watch } from "vue";
import { useForm } from "vee-validate";
import { toTypedSchema } from "@vee-validate/yup";
import { object, string } from "yup";

const props = defineProps<{
  visible: boolean;
  receptionOrderId: number;
}>();

const emit = defineEmits<{
  (e: "update:visible", value: boolean): void;
}>();

const { t } = useI18n();
const toast = useToast();
const processing = ref(false);
const statusError = ref("");
const { defineField, handleSubmit, errors, setErrors, resetForm } = useForm({
  validationSchema: toTypedSchema(object({ reason: string().nullable().max(500) })),
  initialValues: { reason: "" },
});
const [reason, reasonAttrs] = defineField("reason");
watch(() => props.visible, (visible) => {
  if (visible) {
    resetForm();
    statusError.value = "";
  }
});

const confirmCancel = handleSubmit((values) => {
  if (processing.value) return;
  router.patch(
    route("reception-orders.cancel", { receptionOrder: props.receptionOrderId }),
    {
      reason: values.reason || null,
    },
    {
      preserveScroll: true,
      onSuccess: () => {
        toast.add({ severity: "success", summary: t("Success"), detail: t("Reception order cancelled"), life: 3000 });
        emit("update:visible", false);
        resetForm();
      },
      onError: (errs) => {
        setErrors(errs);
        statusError.value = errs.status ?? "";
        toast.add({ severity: "error", summary: t("Error"), detail: t("Could not cancel reception order"), life: 3000 });
      },
      onStart: () => { processing.value = true; },
      onFinish: () => { processing.value = false; },
    },
  );
});
</script>

<template>
  <Dialog
    :visible="visible"
    modal
    :header="t('Cancel Reception Order')"
    :draggable="false"
    :closable="false"
    :close-on-escape="!processing"
    class="w-[min(28rem,calc(100vw-2rem))]"
    aria-describedby="cancel-consequence"
    @update:visible="emit('update:visible', $event)"
  >
    <p id="cancel-consequence">{{ t("Cancelling reception #{order} releases its reserved quantities without receiving stock.", { order: receptionOrderId }) }}</p>
    <p v-if="statusError" role="alert">{{ statusError }}</p>
    <div class="flex flex-col gap-2 mt-3">
      <label for="cancel-reason">{{ t("Cancellation Reason") }}</label>
      <Textarea
        id="cancel-reason" v-model="reason" v-bind="reasonAttrs" rows="3" autofocus :disabled="processing" :placeholder="t('Optional reason for cancellation')"
        :invalid="!!errors.reason" :aria-describedby="errors.reason ? 'cancel-reason-error' : undefined" />
      <small v-if="errors.reason" id="cancel-reason-error" role="alert" class="text-red-700 dark:text-red-300"><i class="fa fa-circle-exclamation mr-1" aria-hidden="true" /> {{ errors.reason }}</small>
    </div>
    <template #footer>
      <div class="grid w-full gap-2 sm:flex sm:justify-end">
        <Button :label="t('Keep reception pending')" severity="secondary" outlined class="min-h-11" :disabled="processing" @click="emit('update:visible', false)" />
        <Button :label="t('Cancel reception')" severity="danger" class="min-h-11" :loading="processing" :disabled="processing" @click="confirmCancel" />
      </div>
    </template>
  </Dialog>
</template>
