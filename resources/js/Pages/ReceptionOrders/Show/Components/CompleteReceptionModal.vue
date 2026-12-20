<script setup lang="ts">
import { Dialog, Button, useToast } from "primevue";
import { router } from "@inertiajs/vue3";
import { useI18n } from "vue-i18n";
import { route } from "ziggy-js";
import { ref, watch } from "vue";

const props = defineProps<{
  visible: boolean;
  receptionOrderId: number;
}>();

const emit = defineEmits<{
  (e: "update:visible", value: boolean): void;
}>();

const { t } = useI18n();
const toast = useToast();
const error = ref("");
const processing = ref(false);
watch(() => props.visible, (visible) => { if (visible) error.value = ""; });

function confirmComplete() {
  if (processing.value) return;
  error.value = "";
  router.patch(
    route("reception-orders.complete", { receptionOrder: props.receptionOrderId }),
    {},
    {
      preserveScroll: true,
      onSuccess: () => {
        toast.add({ severity: "success", summary: t("Success"), detail: t("Reception order completed successfully"), life: 3000 });
        emit("update:visible", false);
      },
      onError: (errors) => {
        error.value = Object.values(errors).join(" ");
        toast.add({ severity: "error", summary: t("Error"), detail: t("Could not complete reception order"), life: 3000 });
      },
      onStart: () => { processing.value = true; },
      onFinish: () => { processing.value = false; },
    },
  );
}
</script>

<template>
  <Dialog
    :visible="visible"
    modal
    :header="t('Complete reception #{order}', { order: receptionOrderId })"
    :draggable="false"
    :closable="false"
    :close-on-escape="!processing"
    class="w-[min(28rem,calc(100vw-2rem))]"
    aria-describedby="complete-consequence"
    @update:visible="emit('update:visible', $event)"
  >
    <div class="flex flex-col gap-3">
      <p v-if="error" role="alert">{{ error }}</p>
      <div class="p-3 bg-orange-50 dark:bg-orange-900/30 rounded-border border border-orange-200 dark:border-orange-800">
        <div class="flex items-start gap-2">
          <i class="fa fa-triangle-exclamation mt-0.5 text-orange-700 dark:text-orange-300" aria-hidden="true" />
          <p id="complete-consequence" class="text-orange-700 dark:text-orange-300">
            {{ t("Completing this reception order will update stock and create batches. This action cannot be undone.") }}
          </p>
        </div>
      </div>
    </div>
    <template #footer>
      <div class="grid w-full gap-2 sm:flex sm:justify-end">
        <Button :label="t('Cancel')" autofocus severity="secondary" outlined class="min-h-11" :disabled="processing" @click="emit('update:visible', false)" />
        <Button :label="t('Complete reception')" severity="warning" class="min-h-11" :loading="processing" :disabled="processing" @click="confirmComplete" />
      </div>
    </template>
  </Dialog>
</template>
