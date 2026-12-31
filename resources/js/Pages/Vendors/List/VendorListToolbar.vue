<script setup lang="ts">
import { Badge, Button, Dialog, IconField, InputIcon, InputText, Popover, Select } from "primevue";
import { computed, nextTick, ref, shallowRef, useId, useTemplateRef, watch } from "vue";
import { useI18n } from "vue-i18n";
import { vendorDefaults, vendorListMessages, vendorSortOptions, type VendorSettings } from "./settings";

const props = defineProps<{
  applied: VendorSettings;
  compact: boolean;
  locked: boolean;
  pageSizes: number[];
}>();
const emit = defineEmits<{ submitSearch: []; apply: [settings: Partial<VendorSettings>] }>();
const search = defineModel<string>("search", { required: true });
const { t } = useI18n({ useScope: "local", messages: vendorListMessages });
const popover = useTemplateRef<InstanceType<typeof Popover>>("popover");
const open = shallowRef(false);
const draft = ref<VendorSettings>({ ...vendorDefaults });
const activeFilter = computed(() => props.applied.status !== vendorDefaults.status);
const settingsLabel = computed(() => t(props.compact ? "Filter and sort" : "Filters"));
const searchId = useId();
const triggerId = useId();
const overlayId = useId();
const countId = useId();
const statusLabelId = useId();
const sortLabelId = useId();
const directionLabelId = useId();
const sizeLabelId = useId();
const statusOptions = computed(() => [
  { label: t("All"), value: "all" },
  { label: t("Active"), value: "active" },
  { label: t("Inactive"), value: "inactive" },
  { label: t("Archived"), value: "archived" },
]);
const sortOptions = computed(() => vendorSortOptions
  .filter(({ field }) => field === props.applied.order_by || (field !== "created_at" && field !== "updated_at"))
  .map(({ label, field }) => ({ label: t(label), value: field })));
const directions = computed(() => [
  { label: t("Ascending"), value: "asc" },
  { label: t("Descending"), value: "desc" },
]);

function toggle(event: Event) {
  if (open.value) return close();
  draft.value = { ...props.applied };
  if (props.compact) open.value = true;
  else popover.value?.show(event);
}

function close() {
  if (!props.compact) popover.value?.hide();
  open.value = false;
}

function returnFocus() {
  if (document.activeElement === document.body || document.getElementById(overlayId)?.contains(document.activeElement)) {
    document.getElementById(triggerId)?.focus();
  }
}

watch(() => props.compact, async () => {
  if (!open.value) return;
  open.value = false;
  await nextTick();
  returnFocus();
});

function onEscape(event: KeyboardEvent) {
  const overlay = event.currentTarget as HTMLElement;
  if (event.key !== "Escape" || event.isComposing || overlay.querySelector('[role="combobox"][aria-expanded="true"]')) return;
  event.stopPropagation();
  event.preventDefault();
  close();
}

function apply() {
  if (props.locked) return;
  close();
  emit("apply", props.compact ? { ...draft.value } : { status: draft.value.status });
}

function resetDraft() {
  if (props.compact) draft.value = { ...vendorDefaults };
  else draft.value.status = vendorDefaults.status;
}

defineExpose({ focusSearch: () => document.getElementById(searchId)?.focus() });
</script>

<template>
  <div class="flex items-center justify-between gap-2">
    <form role="search" :class="compact ? 'min-w-0 flex-1' : 'w-80'" @submit.prevent="emit('submitSearch')">
      <label :for="searchId" class="sr-only">{{ t('searchVendors') }}</label>
      <IconField>
        <InputIcon class="fa fa-search" aria-hidden="true" />
        <InputText
          :id="searchId" v-model="search" type="search" :placeholder="t('searchVendors')"
          :disabled="locked" class="min-h-11 w-full"
        />
      </IconField>
    </form>
    <div class="flex shrink-0 items-center gap-2">
      <Button
        :id="triggerId" :label="compact ? undefined : settingsLabel" :aria-label="settingsLabel"
        :aria-expanded="open" :aria-controls="open ? overlayId : undefined" aria-haspopup="dialog"
        :aria-describedby="activeFilter ? countId : undefined" :disabled="locked"
        :icon="compact ? 'fa fa-sliders' : 'fa fa-filter'" :severity="activeFilter ? 'primary' : 'secondary'"
        outlined class="min-h-11 min-w-11" @click="toggle"
      />
      <Badge v-if="activeFilter" :value="1" severity="primary" aria-hidden="true" />
      <span v-if="activeFilter" :id="countId" class="sr-only">{{ t('1 filter applied') }}</span>
    </div>
  </div>
  <component
    :is="compact ? Dialog : Popover" :id="overlayId" ref="popover" :close-on-escape="false"
    v-bind="compact ? {
      visible: open, header: settingsLabel, modal: true, position: 'bottom', draggable: false,
      style: { width: '100%', maxHeight: 'calc(100dvh - 1rem)', margin: '0', borderBottomLeftRadius: '0', borderBottomRightRadius: '0', paddingBottom: 'env(safe-area-inset-bottom)' },
      closeButtonProps: { severity: 'secondary', text: true, rounded: true, class: 'min-h-11 min-w-11', 'aria-label': t('Close') },
      pt: { root: { onKeydownCapture: onEscape } },
    } : {
      pt: { root: { id: overlayId, 'aria-label': settingsLabel, onKeydownCapture: onEscape }, transition: { onAfterLeave: returnFocus } },
      style: { width: 'min(19rem, calc(100vw - 2rem))' },
    }"
    @update:visible="open = $event" @show="open = true" @hide="open = false" @after-hide="returnFocus"
  >
    <form class="flex flex-col gap-3" @submit.prevent="apply">
      <div>
        <span :id="statusLabelId" class="mb-1 block text-sm font-medium">{{ t('Status') }}</span>
        <Select
          v-model="draft.status" :aria-labelledby="statusLabelId" :options="statusOptions" option-label="label"
          option-value="value" append-to="self" :pt="{ label: { autofocus: true } }" fluid class="min-h-11"
        />
      </div>
      <template v-if="compact">
        <div>
          <span :id="sortLabelId" class="mb-1 block text-sm font-medium">{{ t('Sort by') }}</span>
          <Select
            v-model="draft.order_by" :aria-labelledby="sortLabelId" :options="sortOptions" option-label="label"
            option-value="value" append-to="self" fluid class="min-h-11"
          />
        </div>
        <div>
          <span :id="directionLabelId" class="mb-1 block text-sm font-medium">{{ t('Direction') }}</span>
          <Select
            v-model="draft.order_direction" :aria-labelledby="directionLabelId" :options="directions" option-label="label"
            option-value="value" append-to="self" fluid class="min-h-11"
          />
        </div>
        <div>
          <span :id="sizeLabelId" class="mb-1 block text-sm font-medium">{{ t('Per page') }}</span>
          <Select v-model="draft.per_page" :aria-labelledby="sizeLabelId" :options="pageSizes" append-to="self" fluid class="min-h-11" />
        </div>
      </template>
      <div class="flex flex-wrap justify-end gap-2 border-t border-surface-300 pt-3 dark:border-surface-700">
        <Button type="button" :label="t(compact ? 'Reset' : 'Clear')" severity="secondary" outlined class="min-h-11" @click="resetDraft" />
        <Button type="submit" :label="t('Apply')" :disabled="locked" class="min-h-11" />
      </div>
    </form>
  </component>
</template>
