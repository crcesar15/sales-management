<script lang="ts">
import type { RoleListSettings } from "@app-types/role-types";

export const defaultRoleSettings: RoleListSettings = { order_by: "name", order_direction: "asc", per_page: 10 };
export const roleSheetStyle = {
  width: "100%", margin: "0", maxHeight: "calc(100dvh - 1rem)", borderBottomLeftRadius: "0", borderBottomRightRadius: "0",
};
</script>

<script setup lang="ts">
import { shallowRef, ref, watch } from "vue";
import { Button, Dialog, Select } from "primevue";
import { useI18n } from "vue-i18n";

const props = defineProps<{
  compact: boolean;
  applied: RoleListSettings;
  columns: ReadonlyArray<{ field: string; label: string }>;
  pageSizes: number[];
}>();
const emit = defineEmits<{ apply: [settings: RoleListSettings]; closed: [] }>();
const { t } = useI18n();
const open = shallowRef(false);
const draft = ref({ ...defaultRoleSettings });
watch(() => props.compact, compact => { if (!compact) open.value = false; });

function show() {
  draft.value = { ...props.applied };
  open.value = true;
}

function apply() {
  open.value = false;
  emit("apply", { ...draft.value });
}
</script>

<template>
  <Button
    v-if="compact" id="roles-settings-trigger" icon="fa fa-sliders" :aria-label="t('List settings')" aria-haspopup="dialog"
    :aria-controls="open ? 'roles-settings' : undefined" :aria-expanded="open" severity="secondary" outlined class="!size-11 shrink-0" @click="show" />
  <Dialog
    id="roles-settings" v-model:visible="open" :header="t('List settings')" position="bottom" modal :draggable="false" :style="roleSheetStyle"
    :close-button-props="{ severity: 'secondary', text: true, rounded: true, 'aria-label': t('Close'), class: '!size-11' }" @after-hide="emit('closed')">
    <div class="grid gap-4">
      <div>
        <label for="roles-sort" class="mb-1 block font-medium">{{ t('Sort by') }}</label>
        <Select
          v-model="draft.order_by" input-id="roles-sort" :aria-label="t('Sort by')" :options="columns.map(c => ({ value: c.field, label: t(c.label) }))"
          option-label="label" option-value="value" append-to="self" fluid />
      </div>
      <div>
        <label for="roles-direction" class="mb-1 block font-medium">{{ t('Direction') }}</label>
        <Select
          v-model="draft.order_direction" input-id="roles-direction" :aria-label="t('Direction')"
          :options="[{ value: 'asc', label: t('Ascending') }, { value: 'desc', label: t('Descending') }]" option-label="label" option-value="value" append-to="self" fluid />
      </div>
      <div>
        <label for="roles-size" class="mb-1 block font-medium">{{ t('Per page') }}</label>
        <Select v-model="draft.per_page" input-id="roles-size" :aria-label="t('Per page')" :options="pageSizes" append-to="self" fluid />
      </div>
      <div class="flex flex-wrap justify-end gap-2 border-t border-surface-300 pt-3 dark:border-surface-700">
        <Button :label="t('Reset')" severity="secondary" outlined @click="draft = { ...defaultRoleSettings }" />
        <Button :label="t('Apply')" @click="apply" />
      </div>
    </div>
  </Dialog>
</template>
