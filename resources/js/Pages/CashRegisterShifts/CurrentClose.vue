<script setup lang="ts">
import { computed, ref, watch } from "vue";
import { router } from "@inertiajs/vue3";
import { Button } from "primevue";
import { useI18n } from "vue-i18n";
import { route } from "ziggy-js";
import AppLayout from "@layouts/admin.vue";
import AdminPageHeader from "@layouts/Components/AdminPageHeader.vue";
import CloseShiftDialog from "@pages/CashRegisterShifts/Show/Components/CloseShiftDialog.vue";
import { useAuth } from "@composables/useAuth";

defineOptions({ layout: AppLayout });
defineProps<{ shift: { id: number } }>();

const { t } = useI18n();
const { can } = useAuth();
const visible = ref(false);
const forceClose = ref(false);
const canCloseSelectedPath = computed(() => can(forceClose.value ? "shift.manage" : "shift.close"));

watch(canCloseSelectedPath, (allowed) => {
  if (!allowed) visible.value = false;
});

function openCloseDialog(exceptional: boolean): void {
  if (!can(exceptional ? "shift.manage" : "shift.close")) return;
  forceClose.value = exceptional;
  visible.value = true;
}
</script>

<template>
  <main class="grid min-w-0 gap-4">
    <AdminPageHeader :title="t('Close current shift')" :compact-title="t('Close current shift')">
      <template #actions>
        <Button
          class="compact-return min-h-11 min-w-11" icon="fa fa-arrow-left" :label="t('Go back')" :aria-label="t('Go back')"
          severity="secondary" text :pt="{ label: { class: 'hidden md:inline' } }" @click="router.visit(route('home'))"
        />
      </template>
    </AdminPageHeader>

    <section :aria-label="t('Current Shift')" class="grid gap-4 rounded-lg border border-surface-200 bg-surface-0 p-4 dark:border-surface-700 dark:bg-surface-900">
      <p class="m-0 font-medium">{{ t("Shift") }} #{{ shift.id }}</p>
      <div class="flex flex-col gap-2 md:flex-row">
        <Button
          v-if="can('shift.close')" :label="t('Close Shift')" icon="fa fa-lock"
          class="min-h-11" @click="openCloseDialog(false)"
        />
        <Button
          v-if="can('shift.manage')" :label="t('Force Close Shift')" icon="fa fa-triangle-exclamation"
          severity="danger" outlined class="min-h-11" @click="openCloseDialog(true)"
        />
      </div>
    </section>

    <CloseShiftDialog v-model:visible="visible" :shift="shift" :force-close="forceClose" />
  </main>
</template>
