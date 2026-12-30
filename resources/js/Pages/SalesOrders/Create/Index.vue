<script setup lang="ts">
import { Button, Card, Select, useToast } from "primevue";
import { router } from "@inertiajs/vue3";
import { useI18n } from "vue-i18n";
import { useForm } from "vee-validate";
import { toTypedSchema } from "@vee-validate/yup";
import { object } from "yup";
import { route } from "ziggy-js";
import { ref, computed, nextTick, watch, useTemplateRef } from "vue";
import AppLayout from "@layouts/admin.vue";
import AdminPageHeader from "@layouts/Components/AdminPageHeader.vue";
import { useStockLedger } from "@composables/useStockLedger";
import { useAuth } from "@composables/useAuth";
import { commercialErrors, previewSale, salePrecision } from "@/Utils/salesOrderTotals";
import SOLineItemsTable from "../Components/SOLineItemsTable.vue";
import OrderTotalsCard from "../Components/OrderTotalsCard.vue";
import SalesOrderStatusStepper from "../Components/SalesOrderStatusStepper.vue";
import type { LineItem } from "../Components/SOLineItemsTable.vue";
import type { StoreOption } from "@/Types/sales-order-types";
import { useReceptionDraftGuard as useDraftGuard } from "../../ReceptionOrders/useReceptionDraftGuard";

defineOptions({ layout: AppLayout });

const props = defineProps<{
  stores: StoreOption[];
}>();

const toast = useToast();
const { t } = useI18n();
const { can, getSetting, user } = useAuth();
const schema = toTypedSchema(object({}));
const { handleSubmit, setErrors } = useForm({ validationSchema: schema });

// Store selector — auto-select when the actor has exactly one store.
const selectedStoreId = ref<number | null>(props.stores.length === 1 ? props.stores[0].id : null);
const storeOptions = computed(() => props.stores.map((s) => ({ name: s.name, value: s.id })));
const storeError = ref("");

const lineItemsTable = useTemplateRef<InstanceType<typeof SOLineItemsTable>>("lineItemsTable");
const lineItems = ref<LineItem[]>([]);
const itemsError = ref("");
const submitting = ref(false);
const { confirmLeaving, captureSubmission } = useDraftGuard(
  () => [
    selectedStoreId.value,
    lineItems.value,
    lineItemsTable.value?.hasUnresolvedLineDraft(lineItems.value) ?? false,
  ],
  () => submitting.value,
);

// Surface a client-side validation failure with the same feedback layer as
// server errors: a warn toast + scroll/focus to the first invalid field.
// The caller still sets the relevant error ref so the inline caption renders.
function failValidation(setter: () => void, reasonKey: string): false {
  setter();
  toast.add({ severity: "warn", summary: t("Cannot save"), detail: t(reasonKey), life: 3000 });
  nextTick(() => {
    document.querySelector<HTMLElement>(".text-red-500, .p-invalid")?.scrollIntoView({ block: "center" });
    document.querySelector<HTMLInputElement>(".text-red-500, .p-invalid")?.focus();
  });
  return false;
}

// Clear line items if the store changes mid-order — stock snapshots are
// store-scoped and would otherwise be stale.
function onStoreChange(value: number | null) {
  selectedStoreId.value = value;
  lineItems.value = [];
  itemsError.value = "";
}

watch([() => props.stores, () => user.value?.id, () => can("sales.create")], ([stores, actor, allowed], [, previousActor]) => {
  // Do not retain a draft after the server removes access to its store or actor.
  if (!allowed || actor !== previousActor || (selectedStoreId.value === null
    ? stores.length === 1
    : !stores.some((store) => store.id === selectedStoreId.value))) {
    onStoreChange(allowed && stores.length === 1 ? stores[0].id : null);
    captureSubmission()();
  }
});

// Live per-variant base-stock ledger: shared between picker and table so the
// Available Tag reflects in-progress allocation, and oversell is caught pre-submit.
const { getRemainingBase, getRemainingBaseExcludingLine, hasOversell } = useStockLedger(lineItems);

const precision = computed(() => salePrecision(getSetting("finance", "decimal_precision")));
const preview = computed(() => previewSale(
  { lines: lineItems.value, discountType: "flat", discountValue: "0" },
  precision.value,
  String(getSetting("tax", "tax_rate", "0")),
));

const submit = handleSubmit(() => {
  if (!can("sales.create") || submitting.value) return;

  itemsError.value = "";
  storeError.value = "";

  if (selectedStoreId.value === null) {
    failValidation(() => {
      storeError.value = t("Select a store first");
    }, "Select a store first");
    return;
  }

  if (lineItems.value.length === 0) {
    failValidation(() => {
      itemsError.value = t("At least one item is required");
    }, "At least one item is required");
    return;
  }

  if (!lineItemsTable.value?.validateLineDrafts()) return;

  if (hasOversell.value) {
    failValidation(() => {
      itemsError.value = t("One or more items exceeds available stock");
    }, "One or more items exceeds available stock");
    return;
  }

  if (preview.value.error) {
    const message = commercialErrors[preview.value.error.kind];
    failValidation(() => {
      itemsError.value = t(message).replace(":precision", String(precision.value));
    }, message);
    return;
  }

  const payload = {
    store_id: selectedStoreId.value,
    items: lineItems.value.map((item) => ({
      product_variant_id: item.product_variant_id,
      sale_unit_id: item.sale_unit_id,
      quantity: item.quantity,
      unit_price: item.unit_price,
      line_discount: item.line_discount ?? "0",
    })),
  };

  submitting.value = true;
  router.post(route("sales-orders.store"), payload, {
    onSuccess: () => {
      lineItems.value = [];
      captureSubmission()();
      toast.add({ severity: "success", summary: t("Success"), detail: t("Sales order created successfully"), life: 3000 });
    },
    onError: (errs: Record<string, string>) => {
      setErrors(errs);
      toast.add({ severity: "error", summary: t("Error"), detail: t("Please review the errors in the form"), life: 3000 });
      nextTick(() => {
        document.querySelector<HTMLInputElement>(".p-invalid")?.focus();
      });
    },
    onFinish: () => (submitting.value = false),
  });
});
</script>

<template>
  <div class="admin-form-page flex min-w-0 flex-1 flex-col">
    <AdminPageHeader
      stronger-list-contrast
      :title="t('Create Sales Order')"
      :compact-title="t('Create sale')"
      :may-leave="confirmLeaving"
      :navigation-disabled="submitting"
      class="mb-3"
    />
    <SalesOrderStatusStepper read-only-progress status="draft" />

    <div class="@container">
      <div class="grid min-w-0 grid-cols-12 items-start gap-4">
        <div class="col-span-12 flex min-w-0 flex-col gap-4 @min-[74rem]:col-span-8">
          <Card class="border border-surface-200 shadow-none! dark:border-surface-700">
            <template #content>
              <div class="flex flex-col gap-2">
                <label for="so-store" class="font-medium text-xl">{{ t("Store") }}</label>
                <Select
                  id="so-store"
                  :model-value="selectedStoreId"
                  :options="storeOptions"
                  option-label="name"
                  option-value="value"
                  :placeholder="t('Select store')"
                  :class="{ 'p-invalid': !!storeError}"
                  size="large"
                  :disabled="stores.length === 1"
                  @update:model-value="onStoreChange"
                />
                <small v-if="storeError" class="text-red-500 dark:text-red-400">{{ storeError }}</small>
                <small v-else-if="stores.length === 0" class="text-surface-500 dark:text-surface-400">
                  {{ t("No active stores are assigned to your account") }}
                </small>
              </div>
            </template>
          </Card>

          <Card class="border border-surface-200 shadow-none! dark:border-surface-700">
            <template v-if="selectedStoreId === null" #title>{{ t("Products") }}</template>
            <template #content>
              <div
                v-if="selectedStoreId === null"
                class="flex flex-col items-center justify-center py-10 text-surface-500 dark:text-surface-400"
              >
                <i class="fa fa-store text-4xl mb-3"></i>
                <span class="font-medium text-lg mb-1">{{ t("Select a store to add products") }}</span>
                <small>{{ t("Stock availability depends on the selected store") }}</small>
              </div>
              <template v-else>
                <SOLineItemsTable
                  :key="`${user?.id}:${selectedStoreId}`"
                  ref="lineItemsTable"
                  v-model="lineItems"
                  :precision="precision"
                  :line-totals="preview.lineTotals"
                  :get-remaining-base="getRemainingBase"
                  :get-remaining-base-excluding-line="getRemainingBaseExcludingLine"
                  :store-id="selectedStoreId"
                />
                <small v-if="itemsError" class="text-red-500 dark:text-red-400 mt-2 block">{{ itemsError }}</small>
              </template>
            </template>
          </Card>
        </div>

        <aside class="col-span-12 min-w-0 @min-[74rem]:col-span-4">
          <OrderTotalsCard
            class="border border-surface-200 shadow-none! dark:border-surface-700"
            :precision="precision"
            :sub-total="preview.totals?.subTotal ?? null"
            :total="preview.totals?.total ?? null"
            :discount="preview.totals?.discount ?? null"
            :tax-amount="preview.totals?.taxAmount ?? null"
          />
        </aside>
      </div>
    </div>

    <div v-if="can('sales.create')" class="mt-auto">
      <hr class="my-4 border-t border-surface-200 dark:border-surface-700" />
      <div class="@container flex justify-end">
        <Button
          type="button"
          icon="fa fa-save"
          :label="submitting ? t('Saving…') : t('Save')"
          class="[--admin-control-min:3rem] w-full @xl:w-1/2 @4xl:w-1/3"
          :loading="submitting"
          :disabled="submitting || stores.length === 0"
          @click="submit"
        />
      </div>
    </div>
  </div>
</template>
