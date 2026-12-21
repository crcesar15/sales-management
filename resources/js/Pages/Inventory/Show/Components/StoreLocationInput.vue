<script setup lang="ts">
import { AutoComplete, Button } from "primevue";
import { onScopeDispose, ref } from "vue";
import { useI18n } from "vue-i18n";
import { useVariantLocationClient } from "@composables/useVariantLocationClient";

const props = defineProps<{ storeId: number; storeName: string; disabled: boolean; error?: string }>();
const model = defineModel<string>({ required: true });
const { t } = useI18n();
const { searchLocationCodes } = useVariantLocationClient();
const suggestions = ref<string[]>([]);
const loading = ref(false);
const failed = ref(false);
let controller: AbortController | null = null;
let lastQuery = "";

async function search(query: string): Promise<void> {
  controller?.abort();
  const current = new AbortController();
  controller = current;
  lastQuery = query;
  loading.value = true;
  failed.value = false;
  try {
    const result = await searchLocationCodes(props.storeId, query.trim().toUpperCase(), current.signal);
    if (controller === current) suggestions.value = result;
  } catch {
    if (!current.signal.aborted) failed.value = true;
  } finally {
    if (controller === current) loading.value = false;
  }
}

onScopeDispose(() => controller?.abort());
</script>

<template>
  <div class="flex flex-col gap-1">
    <AutoComplete
      :input-id="`location-${storeId}`"
      v-model="model"
      :suggestions="suggestions"
      :disabled="disabled"
      :invalid="!!error"
      :loading="loading"
      :delay="300"
      :min-length="0"
      dropdown
      dropdown-mode="blank"
      fluid
      :empty-search-message="t('No results found')"
      :pt="{ pcInputText: { root: { 'aria-invalid': error ? 'true' : undefined, 'aria-describedby': error ? `location-${storeId}-error` : undefined } }, dropdown: { 'aria-label': t('Show location suggestions for {store}', { store: storeName }), class: '!min-h-11 !min-w-11' } }"
      @complete="search($event.query)"
      @blur="model = model.trim().toUpperCase()"
    />
    <small v-if="error" :id="`location-${storeId}-error`" class="flex gap-1 text-red-700 dark:text-red-300"><i class="fa fa-circle-exclamation mt-0.5" aria-hidden="true" /> {{ error }}</small>
    <div v-if="failed" class="flex flex-wrap items-center gap-2 text-sm" role="alert">
      <span>{{ t("Unable to load location suggestions") }}</span>
      <Button type="button" :label="t('Retry')" text size="small" :disabled="disabled" @click="search(lastQuery)" />
    </div>
  </div>
</template>
