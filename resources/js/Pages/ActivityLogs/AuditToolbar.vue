<script setup lang="ts">
import { computed, nextTick, ref, shallowRef, useTemplateRef, watch } from "vue";
import { useI18n } from "vue-i18n";
import { Badge, Button, Dialog, IconField, InputIcon, InputText, Popover, Select } from "primevue";
import type { ActivityLogFilters } from "@app-types/activity-log-types";

type Settings = Omit<ActivityLogFilters, "filter">;
const props = defineProps<{
  modelValue: string;
  filters: ActivityLogFilters;
  compact: boolean;
  pageSizes: number[];
}>();
const emit = defineEmits<{
  "update:modelValue": [value: string];
  apply: [settings: Settings];
}>();
const { t } = useI18n();
const defaults: Settings = { event: null, order_by: "created_at", order_direction: "desc", per_page: 15 };
const draft = ref({ ...defaults });
const overlay = useTemplateRef<InstanceType<typeof Popover> | InstanceType<typeof Dialog>>("overlay");
const filtersOpen = shallowRef(false);
const sortOptions = computed(() => [
  { label: t("Date"), value: "created_at" },
  { label: t("Event"), value: "event" },
  { label: t("Log name"), value: "log_name" },
]);
const directions = computed(() => [
  { label: t("Ascending"), value: "asc" },
  { label: t("Descending"), value: "desc" },
]);
const eventOptions = computed(() => [
  { label: t("All Events"), value: "all" },
  { label: t("Created"), value: "created" },
  { label: t("Updated"), value: "updated" },
  { label: t("Deleted"), value: "deleted" },
  { label: t("Restored"), value: "restored" },
]);

const sheetStyle = {
  width: "100%",
  maxHeight: "calc(100dvh - 1rem)",
  margin: "0",
  borderBottomLeftRadius: "0",
  borderBottomRightRadius: "0",
};
const filterOverlayProps = computed(() => props.compact ? {
  visible: filtersOpen.value,
  header: t("Filter and sort"),
  position: "bottom",
  modal: true,
  draggable: false,
  style: sheetStyle,
} : {
  "aria-label": t("Filters"),
  style: { width: "min(19rem, calc(100vw - 2rem))" },
});

function toggleFilters(event: Event) {
  const { event: selectedEvent, order_by, order_direction, per_page } = props.filters;
  draft.value = { event: selectedEvent, order_by, order_direction, per_page };
  if (props.compact) filtersOpen.value = true;
  else (overlay.value as InstanceType<typeof Popover>)?.toggle(event);
}

function focusFilters() {
  document.getElementById("activity-filters-button")?.focus();
}

function closeFilters() {
  if (props.compact) filtersOpen.value = false;
  else (overlay.value as InstanceType<typeof Popover>)?.hide();
}

function onFiltersHide() {
  filtersOpen.value = false;
  const panel = document.getElementById("activity-filters");
  nextTick(() => {
    if (document.activeElement === document.body || panel?.contains(document.activeElement)) focusFilters();
  });
}

watch(() => props.compact, () => {
  if (!filtersOpen.value) return;
  filtersOpen.value = false;
  nextTick(focusFilters);
});

function dismissFiltersOnEscape(event: KeyboardEvent) {
  if ((event.currentTarget as HTMLElement).querySelector('[role="combobox"][aria-expanded="true"]')) return;
  event.preventDefault();
  event.stopPropagation();
  closeFilters();
}

function applySettings() {
  closeFilters();
  emit("apply", { ...draft.value });
}
</script>

<template>
  <div class="flex items-center justify-between gap-2">
    <IconField :class="compact ? 'min-w-0 flex-1' : 'w-72'">
      <InputIcon class="fa fa-search" aria-hidden="true" />
      <InputText id="activity-search" :model-value="modelValue" :placeholder="t('Search')" :aria-label="t('Search activity logs')" maxlength="255" type="search" class="w-full" @update:model-value="emit('update:modelValue', $event ?? '')" />
    </IconField>
    <div class="flex shrink-0 items-center gap-2">
      <Button
        id="activity-filters-button"
        :label="compact ? undefined : t('Filters')"
        :aria-label="compact ? t('Filter and sort') : t('Filters')"
        :icon="compact ? 'fa fa-sliders' : 'fa fa-filter'"
        :severity="filters.event ? 'primary' : 'secondary'"
        aria-haspopup="dialog"
        :aria-expanded="filtersOpen"
        :aria-controls="filtersOpen ? 'activity-filters' : undefined"
        class="min-h-11 min-w-11 shrink-0"
        outlined
        @click="toggleFilters"
      />
      <Badge v-if="filters.event" value="1" severity="primary" />
    </div>
  </div>
  <component
    :is="compact ? Dialog : Popover"
    id="activity-filters"
    ref="overlay"
    v-bind="filterOverlayProps"
    @update:visible="filtersOpen = $event"
    @show="filtersOpen = true"
    @hide="onFiltersHide"
  >
    <div class="flex flex-col gap-3" @keydown.escape.capture="dismissFiltersOnEscape">
      <div>
        <label id="activity-event-label" for="activity-event" class="mb-1 block text-sm font-medium">{{ t("Event") }}</label>
        <Select
          :model-value="draft.event ?? 'all'"
          @update:model-value="draft.event = $event === 'all' ? null : $event"
          input-id="activity-event"
          aria-labelledby="activity-event-label"
          :options="eventOptions"
          option-label="label"
          option-value="value"
          append-to="self"
          :pt="{ label: { autofocus: true } }"
          fluid
        />
      </div>
      <template v-if="compact">
        <div>
          <label id="activity-sort-label" for="activity-sort" class="mb-1 block text-sm font-medium">{{ t("Sort by") }}</label>
          <Select
            v-model="draft.order_by" input-id="activity-sort" aria-labelledby="activity-sort-label"
            :options="sortOptions" label-class="whitespace-normal!" option-label="label" option-value="value" append-to="self" fluid
          />
        </div>
        <div>
          <label id="activity-direction-label" for="activity-direction" class="mb-1 block text-sm font-medium">{{ t("Direction") }}</label>
          <Select
            v-model="draft.order_direction" input-id="activity-direction" aria-labelledby="activity-direction-label"
            :options="directions" option-label="label" option-value="value" append-to="self" fluid
          />
        </div>
        <div>
          <label id="activity-size-label" for="activity-size" class="mb-1 block text-sm font-medium">{{ t("Per page") }}</label>
          <Select
            v-model="draft.per_page" input-id="activity-size" aria-labelledby="activity-size-label"
            :options="pageSizes" append-to="self" fluid
          />
        </div>
      </template>
      <div class="flex flex-wrap justify-end gap-2 border-t border-surface-300 pt-3 dark:border-surface-700">
        <Button v-if="compact" :label="t('Reset')" severity="secondary" outlined @click="draft = { ...defaults }" />
        <Button v-else :label="t('Clear')" severity="secondary" outlined :disabled="!draft.event" @click="draft.event = null" />
        <Button :label="t('Apply')" @click="applySettings" />
      </div>
    </div>
  </component>
</template>
