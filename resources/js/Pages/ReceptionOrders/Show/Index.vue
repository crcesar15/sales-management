<script setup lang="ts">
import { Button, Card, Popover } from "primevue";
import AppLayout from "@layouts/admin.vue";
import AdminPageHeader from "@layouts/Components/AdminPageHeader.vue";
import { useI18n } from "vue-i18n";
import { useCurrencyFormatter } from "@/Composables/useCurrencyFormatter";
import { useDatetimeFormatter } from "@composables/useDatetimeFormatter";
import { useAuth } from "@composables/useAuth";
import { router } from "@inertiajs/vue3";
import { route } from "ziggy-js";
import { ref, computed } from "vue";
import type { ReceptionOrderResponse } from "@/Types/reception-order-types";
import ReceptionStatusBadge from "../Components/ReceptionStatusBadge.vue";
import POStatusBadge from "../../PurchaseOrders/Components/POStatusBadge.vue";
import CompleteReceptionModal from "./Components/CompleteReceptionModal.vue";
import CancelReceptionModal from "./Components/CancelReceptionModal.vue";

defineOptions({ layout: AppLayout });

const props = defineProps<{
  receptionOrder: ReceptionOrderResponse;
}>();

const { t } = useI18n();
const { can } = useAuth();
const { formatCurrency } = useCurrencyFormatter();
const { formatDateOnly, formatDatetime } = useDatetimeFormatter();

const pageHeader = ref<InstanceType<typeof AdminPageHeader> | null>(null);
const completeModalVisible = ref(false);
const cancelModalVisible = ref(false);

const vendorInfoPopover = ref();

const pending = computed(() => props.receptionOrder.status === "pending");
const canEdit = computed(() => pending.value && can("reception_order.edit"));
const canManage = computed(() => pending.value && can("reception_order.manage"));
const ineligibleStore = computed(() => !!props.receptionOrder.store &&
  (props.receptionOrder.store.status !== "active" || !!props.receptionOrder.store.deleted_at));

function toggleVendorInfo(event: Event) {
  vendorInfoPopover.value.toggle(event);
}

function restoreDetailFocus() {
  if (props.receptionOrder.status !== "pending") pageHeader.value?.focus();
}

function goToEdit() {
  router.visit(route("reception-orders.edit", props.receptionOrder.id));
}

function productName(item: ReceptionOrderResponse["line_items"][number]): string {
  return item.product_variant?.product?.name ?? "—";
}

function variantLabel(item: ReceptionOrderResponse["line_items"][number]): string {
  const name = item.product_variant?.name?.trim();

  return name || item.product_variant?.identifier || productName(item);
}

function hasVariantLabel(item: ReceptionOrderResponse["line_items"][number]): boolean {
  return variantLabel(item) !== productName(item);
}

function purchaseUnitLabel(item: ReceptionOrderResponse["line_items"][number]): string {
  const name = item.purchase_order_item?.unit?.name ?? item.purchase_unit?.name;
  if (name) return name;
  return item.conversion_factor > 1 ? t("Purchase Unit") : item.product_variant?.product?.measurement_unit?.name ?? "—";
}

function conversionLabel(item: ReceptionOrderResponse["line_items"][number]): string | null {
  const baseUnit = item.product_variant?.product?.measurement_unit?.abbreviation;
  const conversionFactor = item.conversion_factor ?? item.purchase_order_item?.unit?.conversion_factor ?? item.purchase_unit?.conversion_factor ?? 1;

  if (!baseUnit || conversionFactor === 1) return null;

  return `1 ${purchaseUnitLabel(item)} = ${String(conversionFactor)} ${baseUnit}`;
}
</script>

<template>
  <div>
    <AdminPageHeader ref="pageHeader" :compact-title="`${t('Reception')} #${receptionOrder.id}`" :title="`${t('Reception Order')} #${receptionOrder.id}`" class="reception-page-header mb-3" />

    <div class="grid grid-cols-12 gap-4">
      <div class="col-span-12">
        <Card class="mb-4 border border-surface-200 shadow-none! dark:border-surface-700">
          <template #title>
            <div class="flex flex-wrap items-center justify-between gap-2">
              <span>{{ t("Reception Details") }}</span>
              <ReceptionStatusBadge :status="receptionOrder.status" />
            </div>
          </template>
          <template #content>
            <div class="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-3 gap-4 wrap-anywhere">
              <div class="flex flex-col gap-1">
                <span class="text-sm text-surface-600 dark:text-surface-300 flex items-center gap-1.5">
                  <i class="fa fa-building text-surface-400 w-4 text-center" />
                  {{ t("Vendor") }}
                </span>
                <div class="flex min-w-0 flex-wrap items-center gap-2">
                  <span class="min-w-0 font-medium wrap-anywhere">{{ receptionOrder.vendor?.fullname ?? "—" }}</span>
                  <Button
                    v-if="receptionOrder.vendor?.id"
                    v-tooltip.top="t('Vendor Information')"
                    :aria-label="t('Vendor Information')"
                    icon="fa fa-eye"
                    text
                    size="small"
                    @click="toggleVendorInfo"
                  />
                </div>
                <Popover ref="vendorInfoPopover">
                  <div v-if="receptionOrder.vendor" class="w-64 max-w-[calc(100vw-4rem)] wrap-anywhere">
                    <h4 class="text-lg font-semibold mb-3">{{ receptionOrder.vendor.fullname }}</h4>
                    <div class="flex flex-col gap-2 text-sm">
                      <div v-if="receptionOrder.vendor.email" class="flex min-w-0 flex-wrap items-center gap-2">
                        <i class="fa fa-envelope text-surface-400 w-4 text-center" />
                        <a :href="'mailto:' + receptionOrder.vendor.email" class="text-primary-700 dark:text-primary-200 underline underline-offset-2">
                          {{ receptionOrder.vendor.email }}
                        </a>
                      </div>
                      <div v-if="receptionOrder.vendor.phone" class="flex min-w-0 flex-wrap items-center gap-2">
                        <i class="fa fa-phone text-surface-400 w-4 text-center" />
                        <a :href="'tel:' + receptionOrder.vendor.phone" class="text-primary-700 dark:text-primary-200 underline underline-offset-2">
                          {{ receptionOrder.vendor.phone }}
                        </a>
                      </div>
                      <div v-if="receptionOrder.vendor.address" class="flex items-start gap-2">
                        <i class="fa fa-location-dot text-surface-400 w-4 text-center mt-0.5" />
                        <span>{{ receptionOrder.vendor.address }}</span>
                      </div>
                    </div>
                  </div>
                </Popover>
              </div>
              <div class="flex flex-col gap-1">
                <span class="text-sm text-surface-600 dark:text-surface-300 flex items-center gap-1.5">
                  <i class="fa fa-store text-surface-400 w-4 text-center" />
                  {{ t("Store") }}
                </span>
                <span class="font-medium">{{ receptionOrder.store?.name ?? "—" }}</span>
              </div>
              <div class="flex flex-col gap-1">
                <span class="text-sm text-surface-600 dark:text-surface-300 flex items-center gap-1.5">
                  <i class="fa fa-file-invoice text-surface-400 w-4 text-center" />
                  {{ t("Purchase Order") }}
                </span>
                <div v-if="receptionOrder.purchase_order_id" class="flex min-w-0 flex-wrap items-center gap-2">
                  <a
                    v-if="can('purchase_order.view')"
                    class="inline-flex min-h-11 min-w-11 items-center justify-center font-medium text-primary-700 underline underline-offset-2 dark:text-primary-200"
                    :href="route('purchase-orders.show', receptionOrder.purchase_order_id)"
                    target="_blank"
                  >
                    #{{ receptionOrder.purchase_order_id }}
                  </a>
                  <span v-else>#{{ receptionOrder.purchase_order_id }}</span>
                  <POStatusBadge v-if="receptionOrder.purchase_order" :status="receptionOrder.purchase_order.status" />
                </div>
                <span v-else>—</span>
              </div>
              <div class="flex flex-col gap-1">
                <span class="text-sm text-surface-600 dark:text-surface-300 flex items-center gap-1.5">
                  <i class="fa fa-user text-surface-400 w-4 text-center" />
                  {{ t("Created By") }}
                </span>
                <span class="font-medium">{{ receptionOrder.user?.full_name ?? "—" }}</span>
              </div>
              <div class="flex flex-col gap-1">
                <span class="text-sm text-surface-600 dark:text-surface-300 flex items-center gap-1.5">
                  <i class="fa fa-calendar text-surface-400 w-4 text-center" />
                  {{ t("Reception Date") }}
                </span>
                <span class="font-medium">{{ formatDateOnly(receptionOrder.reception_date) }}</span>
              </div>
              <div class="flex flex-col gap-1">
                <span class="text-sm text-surface-600 dark:text-surface-300 flex items-center gap-1.5">
                  <i class="fa fa-clock text-surface-400 w-4 text-center" />
                  {{ t("Created At") }}
                </span>
                <span class="font-medium">{{ formatDatetime(receptionOrder.created_at) }}</span>
              </div>
            </div>
          </template>
        </Card>

        <Card class="border border-surface-200 shadow-none! dark:border-surface-700">
          <template #title>
            <div class="flex flex-wrap items-baseline justify-between gap-2">
              <span id="received-products">{{ t("Products") }}</span>
              <span class="text-sm font-medium tabular-nums text-surface-600 dark:text-surface-300">{{ t("Total Items") }}: {{ receptionOrder.line_items.length }}</span>
            </div>
          </template>
          <template #content>
            <p v-if="!receptionOrder.line_items.length" class="py-8 text-center">{{ t("No items") }}</p>
            <div v-else class="@container">
              <table class="receipt-lines w-full table-fixed border-collapse text-left wrap-anywhere" aria-labelledby="received-products">
                <thead class="bg-surface-100 text-sm dark:bg-surface-800">
                  <tr>
                    <th scope="col" class="w-[26%]">{{ t("Product") }}</th>
                    <th scope="col" class="w-[19%] text-right">{{ t("Received") }}</th>
                    <th scope="col">{{ t("Batch") }}</th>
                    <th scope="col">{{ t("Expiry") }}</th>
                    <th scope="col" class="w-[21%] text-right">{{ t("Gross received line amount") }}</th>
                  </tr>
                </thead>
                <tbody v-for="item in receptionOrder.line_items" :key="item.id">
                  <tr>
                    <th scope="rowgroup" class="font-semibold">
                      <span class="block">{{ productName(item) }}</span>
                      <span v-if="hasVariantLabel(item)" class="secondary">{{ variantLabel(item) }}</span>
                      <span v-if="item.product_variant?.product?.brand?.name" class="secondary">{{ item.product_variant.product.brand.name }}</span>
                      <span v-if="conversionLabel(item)" class="secondary">{{ conversionLabel(item) }}</span>
                    </th>
                    <td class="text-right tabular-nums">
                      <span class="compact-label">{{ t("Received") }}</span>
                      <span>{{ Number(item.quantity) }} {{ purchaseUnitLabel(item) }}</span>
                    </td>
                    <template v-if="item.batch_allocations.length === 1">
                      <td><span class="compact-label">{{ t("Batch") }}</span><span>{{ item.batch_allocations[0].batch_identifier || "—" }}</span></td>
                      <td><span class="compact-label">{{ t("Expiry") }}</span><span>{{ item.batch_allocations[0].expiry_date ? formatDateOnly(item.batch_allocations[0].expiry_date) : "—" }}</span></td>
                    </template>
                    <template v-else>
                      <td><span>{{ t("Lot count", item.batch_allocations.length) }}</span></td>
                      <td></td>
                    </template>
                    <td class="text-right font-semibold tabular-nums">
                      <span class="compact-label">{{ t("Gross received line amount") }}</span>
                      <span class="max-w-[60%] shrink-0">{{ formatCurrency(String(item.total)) }}</span>
                    </td>
                  </tr>
                  <template v-if="item.batch_allocations.length > 1">
                    <tr v-for="(lot, index) in item.batch_allocations" :key="lot.id" class="bg-surface-50 text-sm dark:bg-surface-800/50">
                      <th scope="row" class="font-medium">{{ t("Lot {number}", { number: index + 1 }) }}</th>
                      <td class="text-right tabular-nums">
                        <span class="compact-label">{{ t("Quantity") }}</span>
                        <span>{{ lot.purchase_unit_quantity }} {{ purchaseUnitLabel(item) }}<template v-if="lot.loose_unit_quantity"> + {{ lot.loose_unit_quantity }} {{ item.product_variant?.product?.measurement_unit?.abbreviation }}</template></span>
                      </td>
                      <td><span class="compact-label">{{ t("Batch Identifier") }}</span><span>{{ lot.batch_identifier || "—" }}</span></td>
                      <td><span class="compact-label">{{ t("Expiry") }}</span><span>{{ lot.expiry_date ? formatDateOnly(lot.expiry_date) : "—" }}</span></td>
                      <td></td>
                    </tr>
                  </template>
                </tbody>
              </table>
              <p class="mt-2 text-right text-sm text-surface-600 dark:text-surface-300">{{ t("Before PO and item discounts") }}</p>
            </div>
            <div v-if="receptionOrder.notes" class="mt-4">
              <h2 class="text-base font-semibold">{{ t("Notes") }}</h2>
              <p class="mt-1 mb-0 whitespace-pre-line wrap-anywhere">{{ receptionOrder.notes }}</p>
            </div>
            <div v-if="canEdit || canManage" class="mt-4 border-t border-surface-200 pt-4 dark:border-surface-700">
              <p v-if="canManage && ineligibleStore" class="mb-3">{{ t("The current store is not an eligible destination. Select an eligible store.") }}</p>
              <div class="flex flex-col gap-2 sm:flex-row sm:justify-end">
                <Button v-if="canManage" icon="fa fa-ban" :label="t('Cancel')" severity="secondary" outlined class="min-h-11 sm:mr-auto" @click="cancelModalVisible = true" />
                <Button v-if="canEdit" icon="fa fa-pen" :label="t('Edit')" :outlined="canManage" class="min-h-11" @click="goToEdit" />
                <Button v-if="canManage" icon="fa fa-check" :label="t('Complete')" severity="warning" class="min-h-11" :disabled="ineligibleStore" @click="completeModalVisible = true" />
              </div>
            </div>
          </template>
        </Card>
      </div>
    </div>

    <CompleteReceptionModal v-model:visible="completeModalVisible" :reception-order-id="receptionOrder.id" @after-hide="restoreDetailFocus" />
    <CancelReceptionModal v-model:visible="cancelModalVisible" :reception-order-id="receptionOrder.id" @after-hide="restoreDetailFocus" />
  </div>
</template>

<style scoped>
.receipt-lines { border: 1px solid var(--p-content-border-color); }
.receipt-lines tr { border-bottom: 1px solid var(--p-content-border-color); }
.receipt-lines :is(td, th) { padding: .75rem; vertical-align: top; }
.secondary { display: block; margin-top: .25rem; font-size: .875rem; font-weight: 400; color: var(--p-text-muted-color); }
.compact-label { display: none; }

@container (width < 46rem) {
  .receipt-lines thead { position: absolute; width: 1px; height: 1px; overflow: hidden; clip-path: inset(50%); }
  .receipt-lines tr { display: grid; gap: .5rem; padding: .75rem; }
  .receipt-lines :is(td, th) { padding: 0; }
  .receipt-lines td { display: flex; justify-content: space-between; gap: .75rem; text-align: right; }
  .receipt-lines td:empty { display: none; }
  .compact-label { display: block; text-align: left; font-weight: 500; }
}

html:not(.app-dark) .reception-page-header {
  --p-button-outlined-secondary-color: var(--p-surface-600);
  --p-button-text-secondary-color: var(--p-surface-600);
}
</style>
