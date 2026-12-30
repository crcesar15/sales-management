<script setup lang="ts">
import { Button, useToast } from "primevue";
import { router } from "@inertiajs/vue3";
import { route } from "ziggy-js";
import { useI18n } from "vue-i18n";
import { ref, shallowRef } from "vue";
import AppLayout from "@layouts/admin.vue";
import CatalogEntryForm from "../Components/CatalogEntryForm.vue";
import type { VendorResponse } from "@/Types/vendor-types";
import type { CatalogResponse, CatalogPayload } from "@/Types/catalog-types";

defineOptions({ layout: AppLayout });

const props = defineProps<{
  vendor: VendorResponse;
  catalog: CatalogResponse;
}>();

const toast = useToast();
const { t } = useI18n();
const formRef = ref<InstanceType<typeof CatalogEntryForm> | null>(null);
const saving = shallowRef(false);

const handleSubmit = (payload: CatalogPayload) => {
  if (saving.value) return;
  saving.value = true;
  router.put(route("vendors.catalog.update", [props.vendor.id, props.catalog.id]), payload, {
    onSuccess: () => {
      toast.add({
        severity: "success",
        summary: t("Success"),
        detail: t("Catalog entry updated successfully"),
        life: 3000,
      });
      router.visit(route("vendors.catalog", props.vendor.id));
    },
    onError: (errs: Record<string, string>) => {
      formRef.value?.handleError(errs);
    },
    onFinish: () => {
      saving.value = false;
    },
  });
};

const goBack = () => {
  window.history.back();
};
</script>

<template>
  <div class="admin-form-page flex min-w-0 flex-1 flex-col">
    <div class="flex items-center justify-between gap-2 mb-3">
      <div class="flex min-w-0 items-center gap-2 sm:gap-3">
        <Button icon="fa fa-arrow-left" text rounded severity="secondary" :aria-label="t('Back')" @click="goBack" />
        <h2 class="m-0 min-w-0 text-2xl font-bold leading-tight sm:text-2xl sm:leading-normal">
          <span class="hidden sm:inline">{{ vendor.fullname }} —</span>
          {{ t("Edit Catalog Entry") }}
        </h2>
      </div>
    </div>

    <CatalogEntryForm ref="formRef" :vendor="vendor" :initial-values="catalog" :is-editing="true" @submit="handleSubmit" />

    <div class="@container mt-auto">
      <hr class="my-4 border-0 border-t border-surface-300 dark:border-surface-700" />
      <div class="flex justify-end">
        <Button
          type="submit"
          form="catalog-entry-form"
          icon="fa fa-save"
          :label="t(saving ? 'Saving…' : 'Save')"
          :loading="saving"
          :disabled="saving"
          class="[--admin-control-min:3rem] w-full @xl:w-1/2 @4xl:w-1/3"
        />
      </div>
    </div>
  </div>
</template>
