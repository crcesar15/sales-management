<script setup lang="ts">
import { Dialog, Button, Tag } from "primevue";
import { computed, ref, watch } from "vue";
import type { ProductListResponse } from "@/Types/product-types";
import { useProductPrice } from "@pages/Products/List/formatProductPrice";
import { useDatetimeFormatter } from "@composables/useDatetimeFormatter";
import { useI18n } from "vue-i18n";
import { router } from "@inertiajs/vue3";
import { route } from "ziggy-js";

const props = defineProps<{ product: ProductListResponse | null }>();
const emit = defineEmits<{ closed: [] }>();
const showDialog = defineModel<boolean>("showDialog", { default: false });
const { t } = useI18n();
const price = useProductPrice();
const { formatDate } = useDatetimeFormatter();
const imageIndex = ref(0);
watch(showDialog, () => { imageIndex.value = 0; });
const showVariants = computed(() => (props.product?.variants.length ?? 0) > 1 || Boolean(props.product?.variants[0]?.option_values.length));

const optionLabel = (option: { option_name?: string | null; value: string }) =>
  option.option_name ? `${option.option_name}: ${option.value}` : option.value;
function statusLabel(status: string) {
  return t(status === "active" ? "Active" : status === "inactive" ? "Inactive" : "Archived");
}
function statusSeverity(status: string) {
  return status === "active" ? "success" : status === "inactive" ? "warn" : "danger";
}
</script>

<template>
  <Dialog
    v-model:visible="showDialog" modal :draggable="false" close-on-escape
    :style="{ width: 'min(56rem, calc(100% - 1rem))', maxHeight: 'calc(100dvh - 2rem)' }"
    :pt="{
      root: { 'aria-labelledby': 'product-viewer-title' },
      content: {
        tabindex: 0,
        role: 'region',
        'aria-label': t('Product details'),
        class: '@container min-w-0 overscroll-contain focus-visible:outline-2 focus-visible:-outline-offset-2 focus-visible:outline-primary-700 dark:focus-visible:outline-primary-200',
      },
      header: { class: 'min-w-0 items-start gap-2' },
    }"
    :close-button-props="{ 'aria-label': t('Close'), class: '!min-h-11 !min-w-11 shrink-0' }"
    @after-hide="emit('closed')"
  >
    <template #header><h2 id="product-viewer-title" class="!m-0 min-w-0 wrap-anywhere text-xl font-semibold">{{ product?.name }}</h2></template>
    <div v-if="product" class="flex min-w-0 flex-col gap-5 wrap-anywhere">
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
        <h3 class="mb-2 text-lg font-semibold">{{ t("Description") }}</h3><p class="m-0 max-w-prose whitespace-pre-line">{{ product.description }}</p>
      </section>
      <section v-if="showVariants" class="min-w-0 border-t border-surface-200 pt-4 dark:border-surface-700">
        <h3 id="product-viewer-variants" class="mb-2 text-lg font-semibold">{{ t("Variants") }} ({{ product.variants.length }})</h3>
        <table aria-labelledby="product-viewer-variants" class="hidden w-full table-fixed border border-surface-300 text-left @xl:table dark:border-surface-700">
          <thead class="bg-surface-50 text-sm dark:bg-surface-900">
            <tr><th scope="col" class="w-[30%] p-2">{{ t("Variant") }}</th><th scope="col" class="w-[20%] p-2">{{ t("Identifier") }}</th><th scope="col" class="w-[17%] p-2">{{ t("Status") }}</th><th scope="col" class="w-[21%] p-2 text-right">{{ t("Price") }}</th><th scope="col" class="w-[12%] p-2 text-right">{{ t("Stock") }}</th></tr>
          </thead>
          <tbody>
            <tr v-for="variant in product.variants" :key="variant.id" class="border-t border-surface-300 dark:border-surface-700">
              <th scope="row" class="p-2 font-medium">{{ variant.option_values.map(optionLabel).join(", ") || t("Default") }}</th>
              <td class="p-2">{{ variant.identifier ?? "—" }}</td>
              <td class="p-2"><Tag :severity="statusSeverity(variant.status)" :value="statusLabel(variant.status)" /></td>
              <td class="p-2 text-right tabular-nums">{{ price(variant.price) }}</td>
              <td class="p-2 text-right tabular-nums">{{ variant.stock }}</td>
            </tr>
          </tbody>
        </table>
        <ul role="list" class="m-0 list-none divide-y divide-surface-300 p-0 @xl:hidden dark:divide-surface-700">
          <li v-for="variant in product.variants" :key="variant.id" class="flex min-w-0 flex-col gap-2 py-3">
            <h4 class="!m-0 text-base font-semibold">{{ variant.option_values.map(optionLabel).join(", ") || t("Default") }}</h4>
            <dl class="m-0 grid grid-cols-[minmax(0,2fr)_minmax(0,3fr)] items-start gap-x-3 gap-y-1">
              <dt>{{ t("Identifier") }}</dt><dd>{{ variant.identifier ?? "—" }}</dd>
              <dt>{{ t("Status") }}</dt><dd><Tag :severity="statusSeverity(variant.status)" :value="statusLabel(variant.status)" /></dd>
              <dt>{{ t("Price") }}</dt><dd class="tabular-nums">{{ price(variant.price) }}</dd>
              <dt>{{ t("Stock") }}</dt><dd class="tabular-nums">{{ variant.stock }}</dd>
            </dl>
          </li>
        </ul>
      </section>
    </div>
    <template #footer>
      <Button :label="t('Close')" severity="secondary" outlined @click="showDialog = false" />
      <Button v-if="product && !product.deleted_at" v-can="'product.manage'" :label="t('Edit')" @click="router.visit(route('products.edit', { product: product.id }))" />
    </template>
  </Dialog>
</template>
