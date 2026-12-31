<script setup lang="ts">
import { Badge, Button, Dialog, IconField, InputIcon, InputText, Popover, Select } from "primevue";
import { computed, nextTick, ref, shallowRef, useTemplateRef, watch } from "vue";
import { useI18n } from "vue-i18n";
import { defaults, type StoreListSettings } from "./useStoreListQuery";

const props = defineProps<{
  applied: StoreListSettings;
  search: string;
  compact: boolean;
  pageSizes: number[];
}>();
const emit = defineEmits<{
  search: [value: string | undefined];
  apply: [settings: Partial<StoreListSettings>];
}>();
const { t } = useI18n();
const open = shallowRef(false);
const draft = ref<StoreListSettings>({ ...defaults });
const overlay = useTemplateRef<InstanceType<typeof Popover>>("overlay");
const statuses = computed(() => [
  { value: "active", label: t("Active") },
  { value: "inactive", label: t("Inactive") },
  { value: "archived", label: t("Archived") },
]);
const sortOptions = computed(() => [
  { value: "name", label: t("Name") }, { value: "code", label: t("Code") },
  { value: "status", label: t("Status") }, { value: "created_at", label: t("Created At") },
  { value: "updated_at", label: t("Updated At") },
]);
const directions = computed(() => [
  { value: "asc", label: t("Ascending") }, { value: "desc", label: t("Descending") },
]);
const choices = computed(() => [...new Set([...props.pageSizes, draft.value.per_page])].sort((a, b) => a - b));
const filterCount = computed(() => Number(props.applied.status !== defaults.status));
const overlayProps = computed(() => props.compact ? {
  visible: open.value,
  header: t("Filter and sort"),
  position: "bottom" as const,
  modal: true,
  draggable: false,
  style: { width: "100%", margin: "0", maxHeight: "calc(100dvh - 1rem)", borderBottomLeftRadius: "0", borderBottomRightRadius: "0" },
} : { "aria-label": t("Filters"), style: { width: "min(19rem, calc(100vw - 2rem))" } });

function toggle(event: Event) {
  const { status, order_by, order_direction, per_page } = props.applied;
  if (!open.value) draft.value = { status, order_by, order_direction, per_page };
  if (props.compact) open.value = true;
  else overlay.value?.toggle(event);
}

function close() {
  if (props.compact) open.value = false;
  else overlay.value?.hide();
}

function afterHide() {
  open.value = false;
  void nextTick(() => {
    if (!document.activeElement || document.activeElement === document.body) document.getElementById("store-filters-trigger")?.focus();
  });
}

watch(() => props.compact, () => { if (open.value) afterHide(); });

function apply() {
  emit("apply", props.compact ? { ...draft.value } : { status: draft.value.status });
  close();
}

function onEscape(event: KeyboardEvent) {
  if ((event.currentTarget as HTMLElement).querySelector('[role="combobox"][aria-expanded="true"]')) return;
  event.stopPropagation();
  close();
}
</script>

<template>
  <div class="flex min-w-0 items-center justify-between gap-2" :class="compact ? 'mb-4' : 'py-3'">
    <IconField :class="compact ? 'min-w-0 flex-1' : 'w-72'">
      <InputIcon class="fa fa-search" aria-hidden="true" />
      <InputText
        id="store-search" :model-value="search" type="search" :aria-label="t('Search')" :placeholder="t('Search')"
        class="w-full min-w-0" @update:model-value="emit('search', $event)"
      />
    </IconField>
    <div class="flex shrink-0 items-center gap-2">
      <Button
        id="store-filters-trigger" :label="compact ? undefined : t('Filters')" :aria-label="compact ? t('Filter and sort') : t('Filters')"
        :icon="compact ? 'fa fa-sliders' : 'fa fa-filter'" :aria-expanded="open" aria-haspopup="dialog"
        :aria-controls="open ? 'store-filters' : undefined" :severity="filterCount ? 'primary' : 'secondary'"
        class="min-h-11 min-w-11" outlined @click="toggle"
      />
      <Badge v-if="filterCount" :value="filterCount" severity="primary" />
    </div>
  </div>
  <component
    :is="compact ? Dialog : Popover" id="store-filters" ref="overlay" v-bind="overlayProps"
    @update:visible="open = $event" @show="open = true" @hide="afterHide"
  >
    <div class="grid gap-3" @keydown.escape.capture="onEscape">
      <div>
        <label id="store-filter-status-label" for="store-filter-status" class="mb-1 block font-medium">{{ t('Status') }}</label>
        <Select
          v-model="draft.status" input-id="store-filter-status" aria-labelledby="store-filter-status-label"
          :options="statuses" option-label="label" option-value="value" append-to="self" fluid
        />
      </div>
      <template v-if="compact">
        <div>
          <label id="store-filter-sort-label" for="store-filter-sort" class="mb-1 block font-medium">{{ t('Sort by') }}</label>
          <Select
            v-model="draft.order_by" input-id="store-filter-sort" aria-labelledby="store-filter-sort-label"
            :options="sortOptions" option-label="label" option-value="value" append-to="self" fluid
          />
        </div>
        <div>
          <label id="store-filter-direction-label" for="store-filter-direction" class="mb-1 block font-medium">{{ t('Direction') }}</label>
          <Select
            v-model="draft.order_direction" input-id="store-filter-direction" aria-labelledby="store-filter-direction-label"
            :options="directions" option-label="label" option-value="value" append-to="self" fluid
          />
        </div>
        <div>
          <label id="store-filter-size-label" for="store-filter-size" class="mb-1 block font-medium">{{ t('Per page') }}</label>
          <Select v-model="draft.per_page" input-id="store-filter-size" aria-labelledby="store-filter-size-label" :options="choices" append-to="self" fluid />
        </div>
      </template>
      <div class="flex flex-wrap justify-end gap-2 border-t border-surface-200 pt-3 dark:border-surface-700">
        <Button
          :label="t(compact ? 'Reset' : 'Clear')" severity="secondary" outlined
          @click="compact ? draft = { ...defaults } : draft.status = defaults.status"
        />
        <Button :label="t('Apply')" @click="apply" />
      </div>
    </div>
  </component>
</template>
