<script setup lang="ts">
import { Dialog } from "primevue";
import { useI18n } from "vue-i18n";

defineProps<{ processing: boolean }>();
const emit = defineEmits<{ show: []; afterHide: [] }>();
const visible = defineModel<boolean>("visible", { required: true });
const { t } = useI18n();
</script>

<template>
  <Dialog
    v-model:visible="visible" modal :header="t('Record Payment')" :draggable="false"
    :closable="!processing" :close-on-escape="!processing"
    :close-button-props="{ severity: 'secondary', text: true, rounded: true, class: 'min-h-11 min-w-11' }"
    class="max-h-[calc(100dvh_-_2rem)] w-[calc(100%_-_2rem)] max-w-xl"
    @show="emit('show')" @after-hide="emit('afterHide')"
  >
    <slot />
    <template #footer><slot name="footer" /></template>
  </Dialog>
</template>
