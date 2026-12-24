<script setup lang="ts">
import { Button, Dialog } from "primevue";
import { nextTick, ref, watch } from "vue";
import { useI18n } from "vue-i18n";
import PosProductSearch from "./PosProductSearch.vue";
import type { PosAddItemOptions, PosCartItem } from "@/Types/pos";
import type { SaleVariantSearchScope } from "@/Types/sales-order-types";

const props = defineProps<{
  storeId: number | null;
  saleSearchScope?: SaleVariantSearchScope | null;
  cartItems: PosCartItem[];
  getRemainingBase: (variantId: number) => number | null;
  toastGroup?: string | null;
  inputId?: string;
}>();

const emit = defineEmits<{
  (e: "add", item: PosCartItem, options?: PosAddItemOptions): void;
}>();

const visible = defineModel<boolean>("visible", { default: false });
const { t } = useI18n();
const barcodeMode = defineModel<boolean>("barcodeMode", { default: false });
const search = ref<InstanceType<typeof PosProductSearch>>();

function focusSearch(): void {
  void nextTick(() => search.value?.focusSearch());
}

function resetSearch(): void {
  search.value?.resetSearch();
}

function addItem(item: PosCartItem, options?: PosAddItemOptions): void {
  emit("add", item, options);
}

function handleHide(): void {
  if (!visible.value) resetSearch();
}

watch(
  visible,
  (isVisible) => {
    if (!isVisible) resetSearch();
  },
  { flush: "sync" },
);

watch([() => props.storeId, () => props.saleSearchScope], () => {
  visible.value = false;
  resetSearch();
});
</script>

<template>
  <Dialog
    v-model:visible="visible"
    modal
    dismissable-mask
    :aria-label="t('Add products')"
    :closable="false"
    :draggable="false"
    class="!m-0 !h-[100dvh] !max-h-none !w-screen !max-w-none !rounded-none md:!h-[min(40rem,75dvh)] md:!w-[60vw] md:!max-w-3xl md:!rounded-xl"
    :pt="{
      header: { class: '!border-b !border-surface-200 !px-3 !py-2 dark:!border-surface-700' },
      content: { class: '!flex !min-h-0 !flex-1 !p-0' },
    }"
    @show="focusSearch"
    @hide="handleHide"
  >
    <template #header>
      <div class="flex min-w-0 flex-1 items-center justify-end gap-2">
        <Button type="button" :aria-label="t('Close')" icon="fa fa-times" text rounded severity="secondary" class="min-h-11 shrink-0" @click="visible = false" />
      </div>
    </template>

    <PosProductSearch
      ref="search"
      :input-id="props.inputId ?? 'pos-product-search-mobile'"
      v-model:barcode-mode="barcodeMode"
      :store-id="props.storeId"
      :sale-search-scope="props.saleSearchScope"
      :cart-items="props.cartItems"
      :get-remaining-base="props.getRemainingBase"
      :toast-group="props.toastGroup"
      :focus-on-clear="false"
      @add="addItem"
    />
  </Dialog>
</template>
