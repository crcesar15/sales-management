<script setup lang="ts">
import { Button, Message } from "primevue";
import { useI18n } from "vue-i18n";

defineProps<{ saving: boolean; error: string }>();
const { t } = useI18n();
</script>

<template>
  <div class="mt-auto">
    <Message v-if="error" severity="error" icon="fa fa-circle-exclamation">{{ error }}</Message>
    <hr class="my-4 border-t border-surface-200 dark:border-surface-700" />
    <div class="@container flex justify-end">
      <Button
        type="submit"
        icon="fa fa-save"
        :label="saving ? t('Saving…') : t('Save')"
        class="[--admin-control-min:3rem] min-h-12! w-full @xl:w-1/2 @4xl:w-1/3"
        :loading="saving"
        :disabled="saving"
      />
    </div>
  </div>
</template>
