<script setup lang="ts">
import { Button } from "primevue";
import { useI18n } from "vue-i18n";

defineProps<{
  saving: boolean;
  loading: boolean;
  disabled: boolean;
}>();

const emit = defineEmits<{ save: [] }>();
const { t } = useI18n();
</script>

<template>
  <hr class="my-4 border-t border-surface-200 dark:border-surface-700" />
  <div class="@container flex justify-end">
    <Button icon="fa fa-save" :label="saving ? t('Saving…') : t('Save')" class="[--admin-control-min:3rem] w-full @xl:w-1/2 @4xl:w-1/3" :loading="loading" :disabled="disabled" @click="emit('save')" />
  </div>
</template>
