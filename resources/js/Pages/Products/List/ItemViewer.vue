<script setup lang="ts">
import { Dialog, Button, Tag } from "primevue";
import { computed, ref, watch } from "vue";
import type { ProductListResponse } from "@/Types/product-types";
import { useCurrencyFormatter } from "@/Composables/useCurrencyFormatter";
import { useDatetimeFormatter } from "@composables/useDatetimeFormatter";
import { useI18n } from "vue-i18n";
import { router } from "@inertiajs/vue3";
import { route } from "ziggy-js";

const props = defineProps<{ product: ProductListResponse | null }>();
const showDialog = defineModel<boolean>("showDialog", { default: false });
const { t } = useI18n();
const { formatCurrency } = useCurrencyFormatter();
const { formatDate } = useDatetimeFormatter();
const imageIndex = ref(0);
watch(showDialog, () => { imageIndex.value = 0; });
const showVariants = computed(() => (props.product?.variants.length ?? 0) > 1 || Boolean(props.product?.variants[0]?.option_values.length));

function price(min: number | null, max: number | null) {
  if (min === null && max === null) return "—";
  if (min === null) return formatCurrency(String(max));
  if (max === null || min === max) return formatCurrency(String(min));
  return `${formatCurrency(String(min))} – ${formatCurrency(String(max))}`;
}
function statusLabel(status: string) {
  return t(status === "active" ? "Active" : status === "inactive" ? "Inactive" : "Archived");
}
function statusSeverity(status: string) {
  return status === "active" ? "success" : status === "inactive" ? "warn" : "danger";
}
</script>

<template>
  <Dialog v-model:visible="showDialog" modal :header="product?.name" :style="{ width: 'min(56rem, 95vw)' }">
    <div v-if="product" class="flex min-w-0 flex-col gap-5">
      <Tag :severity="statusSeverity(product.status)" :value="statusLabel(product.status)" class="self-start" />
      <div v-if="product.media.length" class="flex flex-col items-start gap-2">
        <img :src="product.media[imageIndex].full_url" :alt="product.name" class="h-40 w-40 max-w-full rounded object-cover" />
        <div v-if="product.media.length > 1" class="flex items-center gap-2">
          <Button icon="fa fa-chevron-left" :aria-label="t('Previous image')" text class="min-h-11 min-w-11" @click="imageIndex = (imageIndex - 1 + product.media.length) % product.media.length" />
          <span>{{ imageIndex + 1 }} / {{ product.media.length }}</span>
          <Button icon="fa fa-chevron-right" :aria-label="t('Next image')" text class="min-h-11 min-w-11" @click="imageIndex = (imageIndex + 1) % product.media.length" />
        </div>
      </div>
      <dl class="grid grid-cols-1 gap-4 sm:grid-cols-2">
        <div><dt class="text-sm text-surface-600 dark:text-surface-300">{{ t("Price") }}</dt><dd class="m-0 font-medium">{{ price(product.price_min, product.price_max) }}</dd></div>
        <div><dt class="text-sm text-surface-600 dark:text-surface-300">{{ t("Stock") }}</dt><dd class="m-0">{{ product.variants_count > 1 ? t("variants stock", { stock: product.stock, counter: product.variants_count }) : t("variant stock", { stock: product.stock }) }}</dd></div>
        <div><dt class="text-sm text-surface-600 dark:text-surface-300">{{ t("Brand") }}</dt><dd class="m-0 break-words">{{ product.brand?.name ?? "—" }}</dd></div>
        <div><dt class="text-sm text-surface-600 dark:text-surface-300">{{ t("Measurement Unit") }}</dt><dd class="m-0 break-words">{{ product.measurement_unit?.name ?? "—" }}</dd></div>
        <div><dt class="text-sm text-surface-600 dark:text-surface-300">{{ t("Category", 2) }}</dt><dd class="m-0 flex flex-wrap gap-1"><Tag v-for="category in product.categories" :key="category.id" :value="category.name" severity="secondary" /><span v-if="!product.categories.length">—</span></dd></div>
        <div><dt class="text-sm text-surface-600 dark:text-surface-300">{{ t("Created") }}</dt><dd class="m-0">{{ formatDate(product.created_at) }}</dd></div>
        <div v-if="product.deleted_at"><dt class="text-sm text-surface-600 dark:text-surface-300">{{ t("Deleted") }}</dt><dd class="m-0">{{ formatDate(product.deleted_at) }}</dd></div>
      </dl>
      <section v-if="product.description" class="min-w-0 border-t border-surface-200 pt-4 dark:border-surface-700">
        <h3 class="mb-2 font-semibold">{{ t("Description") }}</h3><p class="m-0 whitespace-pre-line break-words">{{ product.description }}</p>
      </section>
      <section v-if="showVariants" class="min-w-0 border-t border-surface-200 pt-4 dark:border-surface-700">
        <h3 class="mb-2 font-semibold">{{ t("Variants") }} ({{ product.variants.length }})</h3>
        <ul class="m-0 list-none divide-y divide-surface-200 p-0 dark:divide-surface-700">
          <li v-for="variant in product.variants" :key="variant.id" class="flex min-w-0 flex-col gap-2 py-3">
            <div class="flex flex-wrap gap-1">
              <Tag v-for="option in variant.option_values" :key="`${option.option_name}-${option.value}`" :value="option.option_name ? `${option.option_name}: ${option.value}` : option.value" severity="secondary" />
              <Tag v-if="!variant.option_values.length" :value="t('Default')" severity="secondary" />
            </div>
            <div class="break-words">{{ t("Identifier") }}: {{ variant.identifier ?? "—" }}</div>
            <div class="flex flex-wrap items-center gap-3"><Tag :severity="statusSeverity(variant.status)" :value="statusLabel(variant.status)" /><span>{{ t("Price") }}: {{ price(variant.price, variant.price) }}</span><span>{{ t("Stock") }}: {{ variant.stock }}</span></div>
          </li>
        </ul>
      </section>
    </div>
    <template #footer>
      <Button :label="t('Close')" severity="secondary" @click="showDialog = false" />
      <Button v-if="product && !product.deleted_at" v-can="'product.edit'" :label="t('Edit')" @click="router.visit(route('products.edit', { product: product.id }))" />
    </template>
  </Dialog>
</template>
