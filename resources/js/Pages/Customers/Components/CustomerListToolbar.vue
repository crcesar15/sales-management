<script setup lang="ts">
import { Badge, Button, Dialog, IconField, InputIcon, InputText, Popover, Select } from "primevue";
import { computed, nextTick, ref, shallowRef, useId, useTemplateRef, watch } from "vue";
import { useI18n } from "vue-i18n";

interface Settings { status: string; order_by: string; order_direction: string; per_page: number }
const props = defineProps<{
  search: string;
  archived?: boolean;
  disabled?: boolean;
  compact: boolean;
  applied: Settings;
  pageSizes: number[];
  sortColumns: readonly { field: string; label: string }[];
}>();
const emit = defineEmits<{ search: [value: string]; submitSearch: []; apply: [settings: Partial<Settings>] }>();
const { t } = useI18n();
const triggerId = useId();
const searchId = useId();
const focusTrigger = () => document.getElementById(triggerId)?.focus();
const popover = useTemplateRef<InstanceType<typeof Popover>>("popover");
const open = shallowRef(false);
const defaults: Settings = { status: "active", order_by: "tax_id_name", order_direction: "asc", per_page: 20 };
const draft = ref<Settings>({ ...defaults });
const count = computed(() => props.archived || props.applied.status === "all" ? 0 : 1);
const searchLabel = computed(() => t(props.archived ? "Search archived customers" : "Search customers"));
const settingsLabel = computed(() => t(props.archived ? "Sort by" : props.compact ? "Filter and sort" : "Filters"));
const statusOptions = computed(() => [
  { label: t("All"), value: "all" },
  { label: t("Active"), value: "active" },
  { label: t("Inactive"), value: "inactive" },
]);
const sortOptions = computed(() => props.sortColumns.map(({ field, label }) => ({ label: t(label), value: field })));
const directions = computed(() => [
  { label: t("Ascending"), value: "asc" },
  { label: t("Descending"), value: "desc" },
]);
const sheetStyle = { width: "100%", maxHeight: "calc(100dvh - 1rem)", margin: "0", borderBottomLeftRadius: "0", borderBottomRightRadius: "0" };
const closeButtonProps = computed(() => ({ severity: "secondary", text: true, rounded: true, class: "min-h-11 min-w-11", "aria-label": t("Close") }));

function toggle(event: Event) {
  if (props.disabled) return;
  if (open.value) return close();
  const { status, order_by, order_direction, per_page } = props.applied;
  draft.value = { status, order_by, order_direction, per_page };
  if (props.compact) open.value = true;
  else popover.value?.show(event);
}

function close() {
  if (props.compact) open.value = false;
  else popover.value?.hide();
}

function returnFocus() {
  nextTick(() => {
    const overlay = document.getElementById("customer-list-filters");
    if (document.activeElement === document.body || overlay?.contains(document.activeElement)) {
      focusTrigger();
    }
  });
}

function onHide() {
  open.value = false;
  if (!props.compact) returnFocus();
}

watch(() => props.archived, () => { if (open.value) close(); });

watch(() => props.compact, () => {
  if (!open.value) return;
  open.value = false;
  returnFocus();
});

function onEscape(event: KeyboardEvent) {
  const content = event.currentTarget as HTMLElement;
  if (content.querySelector('[role="combobox"][aria-expanded="true"]')) return;
  event.preventDefault();
  event.stopPropagation();
  close();
  focusTrigger();
}

function apply() {
  if (props.disabled) return;
  close();
  if (props.archived) {
    const { order_by, order_direction, per_page } = draft.value;
    emit("apply", { order_by, order_direction, per_page });
  } else {
    emit("apply", props.compact ? { ...draft.value } : { status: draft.value.status });
  }
}

function resetDraft() {
  draft.value = { ...defaults, status: props.archived ? "archived" : defaults.status };
}

defineExpose({ focusSearch: () => document.getElementById(searchId)?.focus() });
</script>

<template>
  <div class="flex items-center justify-between gap-2">
    <form role="search" :class="compact ? 'min-w-0 flex-1' : 'w-72'" @submit.prevent="emit('submitSearch')">
      <IconField>
        <InputIcon class="fa fa-search" aria-hidden="true" />
        <InputText
          :id="searchId" :model-value="search" :aria-label="searchLabel" :placeholder="searchLabel" :disabled="disabled"
          type="search" class="min-h-11 w-full" @update:model-value="emit('search', $event ?? '')"
        />
      </IconField>
    </form>
    <div v-if="!archived || compact" class="flex shrink-0 items-center gap-2">
      <Button
        :id="triggerId" :label="compact ? undefined : settingsLabel" :aria-label="settingsLabel" :disabled="disabled"
        :icon="compact ? 'fa fa-sliders' : 'fa fa-filter'" :severity="count ? 'primary' : 'secondary'"
        :aria-describedby="count ? 'customer-list-filter-count' : undefined" :aria-expanded="open"
        :aria-controls="open ? 'customer-list-filters' : undefined" aria-haspopup="dialog" outlined class="min-h-11 min-w-11"
        @click="toggle"
      />
      <Badge v-if="count" :value="count" severity="primary" aria-hidden="true" />
      <span v-if="count" id="customer-list-filter-count" class="sr-only">{{ t('1 filter applied') }}</span>
    </div>
  </div>
  <component
    :is="compact ? Dialog : Popover" id="customer-list-filters" ref="popover"
    :close-on-escape="false"
    v-bind="compact ? {
      visible: open, header: settingsLabel, modal: true, position: 'bottom', draggable: false,
      style: sheetStyle, closeButtonProps,
    } : { 'aria-label': t('Filters'), style: { width: 'min(19rem, calc(100vw - 2rem))' } }"
    @update:visible="open = $event" @show="open = true" @hide="onHide" @after-hide="returnFocus"
    @keydown.escape.capture="onEscape"
  >
    <form class="flex flex-col gap-3" @submit.prevent="apply">
      <div v-if="!archived">
        <label id="customer-list-status-label" for="customer-list-status" class="mb-1 block text-sm font-medium">{{ t('Status') }}</label>
        <Select
          v-model="draft.status" input-id="customer-list-status" aria-labelledby="customer-list-status-label"
          :options="statusOptions" option-label="label" option-value="value" append-to="self" :pt="{ label: { autofocus: true } }" fluid class="min-h-11"
        />
      </div>
      <template v-if="compact">
        <div>
          <label id="customer-list-sort-label" for="customer-list-sort" class="mb-1 block text-sm font-medium">{{ t('Sort by') }}</label>
          <Select
            v-model="draft.order_by" input-id="customer-list-sort" aria-labelledby="customer-list-sort-label"
            :options="sortOptions" option-label="label" option-value="value" append-to="self" :pt="{ label: { autofocus: archived } }" fluid class="min-h-11"
          />
        </div>
        <div>
          <label id="customer-list-direction-label" for="customer-list-direction" class="mb-1 block text-sm font-medium">{{ t('Direction') }}</label>
          <Select
            v-model="draft.order_direction" input-id="customer-list-direction" aria-labelledby="customer-list-direction-label"
            :options="directions" option-label="label" option-value="value" append-to="self" fluid class="min-h-11"
          />
        </div>
        <div>
          <label id="customer-list-size-label" for="customer-list-size" class="mb-1 block text-sm font-medium">{{ t('Per page') }}</label>
          <Select
            v-model="draft.per_page" input-id="customer-list-size" aria-labelledby="customer-list-size-label"
            :options="pageSizes" append-to="self" fluid class="min-h-11"
          />
        </div>
      </template>
      <div class="flex flex-wrap justify-end gap-2 border-t border-surface-300 pt-3 dark:border-surface-700">
        <Button v-if="compact" :label="t('Reset')" severity="secondary" outlined class="min-h-11" @click="resetDraft" />
        <Button v-else :label="t('Clear')" :disabled="draft.status === 'all'" severity="secondary" outlined class="min-h-11" @click="draft.status = 'all'" />
        <Button :label="t('Apply')" type="submit" class="min-h-11" :disabled="disabled" />
      </div>
    </form>
  </component>
</template>
