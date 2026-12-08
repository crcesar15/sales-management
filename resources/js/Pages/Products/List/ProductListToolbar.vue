<script setup lang="ts">
import { ref, computed } from "vue";
import { Badge, Button, IconField, InputIcon, InputText, Popover, Select } from "primevue";
import { useI18n } from "vue-i18n";
import type { ProductFilters } from "@/Types/product-types";

const props = defineProps<{ filters: ProductFilters }>();
const emit = defineEmits<{ apply: [value: { status: string | null; brand_id: number | null; category_id: number | null }] }>();
const search = defineModel<string>({ required: true });
const { t } = useI18n();
const popover = ref<InstanceType<typeof Popover>>();
const popoverVisible = ref(false);
const draftStatus = ref<string | null>(null);
const draftBrand = ref<number | null>(null);
const draftCategory = ref<number | null>(null);
const count = computed(() => Number(Boolean(props.filters.status && props.filters.status !== "all")) + Number(Boolean(props.filters.brand_id)) + Number(Boolean(props.filters.category_id)));
const options = computed(() => [{ label: t("All"), value: null }, { label: t("Active"), value: "active" }, { label: t("Inactive"), value: "inactive" }, { label: t("Archived"), value: "archived" }]);
function open(event: Event) {
  draftStatus.value = props.filters.status === "all" ? null : props.filters.status ?? null;
  draftBrand.value = props.filters.brand_id ?? null;
  draftCategory.value = props.filters.category_id ?? null;
  popover.value?.toggle(event);
}
function apply() {
  emit("apply", { status: draftStatus.value, brand_id: draftBrand.value, category_id: draftCategory.value });
  popover.value?.hide();
}
</script>

<template>
  <div class="flex items-center gap-2">
    <Button type="button" icon="fa fa-filter" :label="t('Filters')" :aria-label="t('Filters')" aria-haspopup="dialog" aria-controls="product-filter-popover" :aria-expanded="popoverVisible" :severity="count ? 'primary' : 'secondary'" outlined :pt="{ label: { class: 'hidden sm:inline' } }" @click="open" />
    <Badge v-if="count" :value="count" severity="primary" />
    <IconField class="min-w-0 flex-1 sm:ml-auto sm:max-w-80">
      <InputIcon class="fa fa-search" />
      <InputText v-model="search" :aria-label="t('Search')" :placeholder="t('Search')" class="w-full" />
    </IconField>
    <Popover id="product-filter-popover" ref="popover" :aria-label="t('Filters')" @show="popoverVisible = true" @hide="popoverVisible = false">
      <div class="flex w-64 max-w-full flex-col gap-4">
        <div><label for="product-status-filter" class="mb-1 block text-sm font-medium">{{ t("Status") }}</label><Select input-id="product-status-filter" v-model="draftStatus" :aria-label="t('Status')" :options="options" option-label="label" option-value="value" class="w-full" /></div>
        <div class="flex justify-end gap-2">
          <Button :label="t('Clear')" severity="secondary" text @click="draftStatus = null; draftBrand = null; draftCategory = null" />
          <Button :label="t('Apply')" @click="apply" />
        </div>
      </div>
    </Popover>
  </div>
</template>
