<script setup lang="ts">
import { computed, shallowRef } from "vue";
import { useI18n } from "vue-i18n";
import { Badge, Button, IconField, InputIcon, InputText, Popover, Select } from "primevue";

const props = defineProps<{
  modelValue: string;
  event: string | null;
  compact: boolean;
  currentSort: string;
  sortOptions: { label: string; value: string }[];
}>();
const emit = defineEmits<{
  "update:modelValue": [value: string];
  apply: [event: string | null];
  sort: [value: string];
}>();
const { t } = useI18n();
const popover = shallowRef<InstanceType<typeof Popover> | null>(null);
const draftEvent = shallowRef<string | null>(null);
const eventOptions = computed(() => [
  { label: t("All Events"), value: null },
  { label: t("Created"), value: "created" },
  { label: t("Updated"), value: "updated" },
  { label: t("Deleted"), value: "deleted" },
  { label: t("Restored"), value: "restored" },
]);

function toggleFilters(event: Event) {
  draftEvent.value = props.event;
  popover.value?.toggle(event);
}

function applyFilters() {
  popover.value?.hide();
  emit("apply", draftEvent.value);
}
</script>

<template>
  <div>
    <div class="flex flex-wrap items-center gap-2">
      <Button
        type="button" icon="fa fa-filter" :label="compact ? undefined : t('Filters')" :aria-label="t('Filters')"
        :severity="event ? 'primary' : 'secondary'" outlined class="min-h-11 min-w-11" @click="toggleFilters" />
      <Badge v-if="event" :value="1" severity="primary" />
      <IconField class="min-w-0 flex-1 sm:max-w-80 sm:ml-auto">
        <InputIcon class="fa fa-search" />
        <InputText
          :model-value="modelValue" :aria-label="t('Search activity logs')" :placeholder="t('Search')"
          maxlength="255" class="w-full" @update:model-value="emit('update:modelValue', $event ?? '')" />
      </IconField>
      <div v-if="compact" class="w-full">
        <label for="activity-sort" class="block text-sm font-medium mb-1">{{ t("Sort by") }}</label>
        <Select
          input-id="activity-sort" :model-value="currentSort" :options="sortOptions"
          option-label="label" option-value="value" class="w-full" @update:model-value="emit('sort', $event)" />
      </div>
    </div>
    <Popover ref="popover" :aria-label="t('Filters')">
      <div class="flex flex-col gap-4 p-2">
        <div>
          <label for="activity-event" class="block text-sm font-medium mb-1">{{ t("Event") }}</label>
          <Select v-model="draftEvent" input-id="activity-event" :options="eventOptions" option-label="label" option-value="value" append-to="self" class="w-full" />
        </div>
        <div class="flex justify-end gap-2">
          <Button :label="t('Clear')" severity="secondary" text @click="draftEvent = null" />
          <Button :label="t('Apply')" @click="applyFilters" />
        </div>
      </div>
    </Popover>
  </div>
</template>
