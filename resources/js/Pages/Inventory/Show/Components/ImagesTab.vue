<script setup lang="ts">
import { Button, Badge, useToast } from "primevue";

import { Link, router } from "@inertiajs/vue3";
import { computed, ref, watch } from "vue";
import { useI18n } from "vue-i18n";
import { route } from "ziggy-js";
import type { InventoryProductDetail, InventoryVariantDetail } from "@app-types/inventory-variant-types";

const props = defineProps<{
  active: boolean;
  product: InventoryProductDetail;
  variant: InventoryVariantDetail;
  canEdit: boolean;
  canEditProduct: boolean;
}>();
const emit = defineEmits<{
  (e: "update:dirty", value: boolean): void;
}>();
const toast = useToast();
const { t } = useI18n();

const initialMediaIds = ref<number[]>(props.variant.images.map((image) => image.id));
const selectedMediaIds = ref<number[]>([...initialMediaIds.value]);
const saving = ref(false);
const saveError = ref("");

const mediaIdsMatch = (left: number[], right: number[]): boolean => {
  if (left.length !== right.length) return false;

  const sortedLeft = [...left].sort((a, b) => a - b);
  const sortedRight = [...right].sort((a, b) => a - b);

  return sortedLeft.every((id, index) => id === sortedRight[index]);
};

watch(
  () => props.variant.images,
  (images) => {
    const nextInitialMediaIds = images.map((image) => image.id);
    if (mediaIdsMatch(nextInitialMediaIds, initialMediaIds.value)) return;

    initialMediaIds.value = nextInitialMediaIds;
    selectedMediaIds.value = [...initialMediaIds.value];
  },
);

const isDirty = computed(() => {
  const current = [...selectedMediaIds.value].sort((a, b) => a - b);
  const initial = [...initialMediaIds.value].sort((a, b) => a - b);

  return current.length !== initial.length || current.some((id, index) => id !== initial[index]);
});

watch(
  isDirty,
  (value) => emit("update:dirty", value),
  { immediate: true },
);

const toggleMedia = (mediaId: number) => {
  if (!props.canEdit || saving.value) return;

  const index = selectedMediaIds.value.indexOf(mediaId);
  if (index === -1) {
    selectedMediaIds.value.push(mediaId);
  } else {
    selectedMediaIds.value.splice(index, 1);
  }
};

const onSave = () => {
  if (!props.canEdit || saving.value || !isDirty.value) return;
  saveError.value = "";
  saving.value = true;
  router.put(
    route("variant.images.sync", { product: props.product.id, variant: props.variant.id }),
    { media_ids: selectedMediaIds.value },
    {
      preserveScroll: true,
      onSuccess: () => {
        initialMediaIds.value = [...selectedMediaIds.value];
        toast.add({ severity: "success", summary: t("Success"), detail: t("Variant images updated"), life: 3000 });
      },
      onError: (errors) => { saveError.value = t(Object.values(errors)[0] ?? "An unexpected error occurred."); },
      onFinish: () => {
        saving.value = false;
      },
    },
  );
};
</script>

<template>
  <div class="@container flex flex-col gap-4">
    <div v-if="product.media.length" class="flex flex-col gap-3">
      <div class="flex items-center justify-between gap-3">
        <div>
          <h2 class="m-0 text-lg font-semibold">{{ t("Assign product media") }}</h2>
        </div>
        <Badge :value="`${selectedMediaIds.length} / ${product.media.length}`" severity="secondary" />
      </div>
      <div class="flex flex-wrap gap-3">
        <button
          v-for="(media, index) in product.media"
          :key="media.id"
          type="button"
          class="relative overflow-hidden rounded-lg border-2 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary disabled:cursor-not-allowed"
          :class="selectedMediaIds.includes(media.id) ? 'border-primary ring-1 ring-primary' : 'border-surface-200 dark:border-surface-700'"
          :aria-pressed="selectedMediaIds.includes(media.id)"
          :aria-label="t('Product image {index}', { index: index + 1 })"
          :disabled="!canEdit || saving"
          @click="toggleMedia(media.id)"
        >
          <img :src="media.thumb_url" alt="" class="h-24 w-24 object-cover sm:h-32 sm:w-32" />
          <span
            v-if="selectedMediaIds.includes(media.id)"
            class="absolute right-1 top-1 inline-flex h-6 w-6 items-center justify-center rounded-full bg-primary text-primary-contrast"
            aria-hidden="true"
          >
            <i class="fa fa-check text-xs" />
          </span>
        </button>
      </div>
    </div>

    <div v-else class="flex flex-col items-center gap-3 py-8 text-center">
      <i class="fa fa-image text-4xl text-surface-400 dark:text-surface-500" aria-hidden="true" />
      <p class="m-0 text-surface-600 dark:text-surface-300">{{ t("Upload product images first to associate them with this variant.") }}</p>
      <Link v-if="canEditProduct" :href="route('products.edit', { product: product.id })" class="inline-flex min-h-11 items-center gap-2 text-primary-700 underline dark:text-primary-200">
        {{ t("Go to product") }} <i class="fa fa-arrow-up-right-from-square" aria-hidden="true" />
      </Link>
    </div>

    <p v-if="saveError" role="alert" class="m-0 flex gap-2 text-red-700 dark:text-red-300"><i class="fa fa-circle-exclamation mt-1" aria-hidden="true" /> {{ saveError }}</p>
    <Teleport v-if="active && canEdit && product.media.length" defer to="#inventory-form-actions">
      <hr class="mt-0 mb-4 border-0 border-t border-surface-300 dark:border-surface-700" />
      <div class="flex justify-end">
        <Button :label="t(saving ? 'Saving…' : 'Save images')" icon="fa fa-save" class="[--admin-control-min:3rem] !min-h-12 w-full @xl:w-1/2 @4xl:w-1/3" :loading="saving" :disabled="!isDirty || saving" @click="onSave" />
      </div>
    </Teleport>
  </div>
</template>
