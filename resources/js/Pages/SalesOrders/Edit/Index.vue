<script setup lang="ts">
import { Button, Card, Dialog, InputText, Message, Textarea, useToast } from "primevue";
import { router } from "@inertiajs/vue3";
import type { FormDataConvertible } from "@inertiajs/core";
import { useI18n } from "vue-i18n";
import { useForm } from "vee-validate";
import { toTypedSchema } from "@vee-validate/yup";
import { object, string } from "yup";
import { route } from "ziggy-js";
import { ref, computed, nextTick, useTemplateRef, watch } from "vue";
import AppLayout from "@layouts/admin.vue";
import AdminPageHeader from "@layouts/Components/AdminPageHeader.vue";
import { useAuth } from "@composables/useAuth";
import { useSalesOrderClient } from "@composables/useSalesOrderClient";
import { useStockLedger } from "@composables/useStockLedger";
import { commercialErrors, previewSale, saleAmount, salePrecision, savedOrderLine, savedSale } from "@/Utils/salesOrderTotals";
import SOLineItemsTable from "../Components/SOLineItemsTable.vue";
import SODiscountField from "../Components/SODiscountField.vue";
import SOPaymentsPanel from "../Components/SOPaymentsPanel.vue";
import CustomerSelect from "../Components/CustomerSelect.vue";
import CustomerDebtWarning from "../Components/CustomerDebtWarning.vue";
import CancellationDialog from "../Components/CancellationDialog.vue";
import FulfillmentDialog from "../Components/FulfillmentDialog.vue";
import OrderItemsTable from "../Components/OrderItemsTable.vue";
import OrderPaymentsTable from "../Components/OrderPaymentsTable.vue";
import SaleReceiptCard from "../Show/SaleReceiptCard.vue";
import ReceiptCorrectionHistory from "../Components/ReceiptCorrectionHistory.vue";
import SaleActionHistory from "../Components/SaleActionHistory.vue";
import OrderTotalsCard from "../Components/OrderTotalsCard.vue";
import SalesOrderStatusStepper from "../Components/SalesOrderStatusStepper.vue";
import SalesOrderSummaryCard from "../Components/SalesOrderSummaryCard.vue";
import type { LineItem } from "../Components/SOLineItemsTable.vue";
import { useReceptionDraftGuard as useDraftGuard } from "../../ReceptionOrders/useReceptionDraftGuard";
import type { AdminCollectionContext, CancellationReturnContext, SalesOrderActions, SalesOrderHandoverPreview, SalesOrderDetailResponse } from "@/Types/sales-order-types";

defineOptions({ layout: AppLayout });

const props = defineProps<{
  order: SalesOrderDetailResponse;
  saleActions: SalesOrderActions;
  collection?: AdminCollectionContext;
  cancellationReturnContext?: CancellationReturnContext | null;
}>();

const toast = useToast();
const { t } = useI18n();
const { getSetting, user } = useAuth();
const historicalSale = computed(() => savedSale(props.order));
const receiptNumbers = computed(() => new Map((props.order.receipts ?? []).map((receipt, index) => [receipt.id, index + 1])));
const canEdit = computed(() => props.saleActions.edit && props.order.status === "draft");
const recordScope = computed(() => `${user.value?.id}:${props.order.id}:${props.order.store_id}`);
const { loading: handoverPreviewLoading, generateHandoverPreviewApi } = useSalesOrderClient();

const schema = toTypedSchema(
  object({
    discount_value: string().nullable().optional(),
    notes: string().nullable().optional().max(1000, t("Notes must not exceed 1000 characters")),
  }),
);

const draftFields = () => ({
  discount_value: historicalSale.value.inputs.discountValue,
  notes: props.order.notes,
});

const { handleSubmit, errors, values, defineField, setFieldValue, setErrors, submitCount, resetForm } = useForm({
  validationSchema: schema,
  validateOnMount: false,
  initialValues: draftFields(),
});

const [discountValue, discountValueAttrs] = defineField("discount_value");
const [notes, notesAttrs] = defineField("notes");

// Read-only store reference for this order. Stock on newly-added items is
// scoped to this store via the picker; the store itself is immutable on edit.
const orderStoreId = computed(() => props.order.store_id ?? null);

const selectedCustomerId = ref<number | null>(props.order.customer_id);
const customerChoiceMade = ref(props.order.customer_id !== null);
const isWalkIn = ref(false);
const customerError = ref("");

function selectCustomer(): void {
  customerChoiceMade.value = true;
  isWalkIn.value = false;
  customerError.value = "";
}

function selectWalkInCustomer(): void {
  customerChoiceMade.value = true;
  isWalkIn.value = true;
  customerError.value = "";
}

function clearCustomer(): void {
  customerChoiceMade.value = false;
  isWalkIn.value = false;
  customerError.value = "";
}

// Pre-populate line items from order
const lineItemsTable = useTemplateRef<InstanceType<typeof SOLineItemsTable>>("lineItemsTable");
const orderLines = (): LineItem[] => (props.order.items ?? []).map((item) => ({
  id: crypto.randomUUID(),
  product_variant_id: item.product_variant_id,
  product_name: item.product_variant?.product?.name ?? "—",
  brand_name: item.product_variant?.product?.brand?.name ?? null,
  base_unit_name: item.product_variant?.product?.measurement_unit?.name ?? null,
  variant_identity: item.product_variant?.option_values ?? null,
  variant_label: item.product_variant?.option_values ?? item.sale_unit?.name ?? item.product_variant?.identifier ?? t("Unit"),
  sale_unit_id: item.sale_unit_id,
  quantity: item.quantity,
  ...savedOrderLine(item),
  conversion_factor: item.conversion_factor,
  stock: item.stock ?? null,
  minimum_stock_level: item.product_variant?.minimum_stock_level ?? null,
  sale_units: [],
  sale_unit: item.sale_unit,
}));
const lineItems = ref<LineItem[]>(canEdit.value ? orderLines() : []);

const precision = computed(() => salePrecision(getSetting("finance", "decimal_precision")));
const itemsError = ref("");
const submitting = ref(false);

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

// Live per-variant base-stock ledger. On Edit, pre-populated items carry
// stock=null (no fresh snapshot), so the ledger returns null for those
// variants and the table falls back to a neutral "—" until the operator
// re-searches and adds a fresh row (which carries the snapshot).
const { getRemainingBase, getRemainingBaseExcludingLine, hasOversell } = useStockLedger(lineItems);

const preview = computed(() => previewSale(
  { lines: lineItems.value, discountType: props.order.discount_type, discountValue: values.discount_value || "0" },
  precision.value,
  "0",
  historicalSale.value,
));
const previewError = computed(() => preview.value.error
  ? t(commercialErrors[preview.value.error.kind]).replace(":precision", String(precision.value))
  : null);

const canValidate = computed(() => props.saleActions.manage && canEdit.value);
const canPay = computed(() => props.collection?.can_collect === true);
const showHandover = computed(() => props.saleActions.manage && props.order.status === "validated");
const canFulfill = computed(
  () => showHandover.value && (props.order.customer_id !== null || props.order.payment_status === "paid"),
);
const canCancel = computed(
  () => props.saleActions.manage && (props.order.status === "draft" || props.order.status === "validated") &&
    (props.cancellationReturnContext != null ||
      (props.order.payment_status === "pending" && !props.order.payments?.length && !props.order.receipts?.length)),
);
const canReopen = computed(
  () => props.saleActions.manage && props.order.status === "validated" && props.order.payment_status === "pending" &&
    (props.order.payments?.length ?? 0) === 0,
);
const pendingCollectionSaleId = ref<number>();
const fulfillmentVisible = ref(false);
const handoverPreview = ref<SalesOrderHandoverPreview | null>(null);
const handoverRejection = ref<string | null>(null);
let handoverTrigger: HTMLElement | null = null;

watch([recordScope, canFulfill], () => {
  fulfillmentVisible.value = false;
  handoverPreview.value = null;
  handoverRejection.value = null;
  handoverTrigger = null;
});
const cancellationVisible = ref(false);
const reopenVisible = ref(false);
const actionProcessing = ref(false);
const { confirmLeaving, captureSubmission } = useDraftGuard(
  () => canEdit.value ? {
    notes: values.notes,
    discount: values.discount_value,
    customer: selectedCustomerId.value,
    customerChoiceMade: customerChoiceMade.value,
    walkIn: isWalkIn.value,
    lines: lineItems.value,
    unresolvedLine: lineItemsTable.value?.hasUnresolvedLineDraft(lineItems.value) ?? false,
  } : null,
  () => submitting.value || actionProcessing.value,
);

watch([canEdit, recordScope], ([editable]) => {
  // Leaving the editable branch or changing records must not reuse its draft.
  resetForm({ values: draftFields() });
  lineItems.value = editable ? orderLines() : [];
  selectedCustomerId.value = props.order.customer_id;
  customerChoiceMade.value = props.order.customer_id !== null;
  isWalkIn.value = false;
  customerError.value = "";
  itemsError.value = "";
  captureSubmission()();
});

function saveDraft(formValues: { discount_value?: string | null; notes?: string | null }, afterSave?: () => void): boolean {
  if (!canEdit.value || submitting.value) return false;

  itemsError.value = "";
  customerError.value = "";

  if (!customerChoiceMade.value) {
    failValidation(() => {
      customerError.value = t("Select a customer or mark the sale as walk-in");
    }, "Select a customer or mark the sale as walk-in");
    return false;
  }

  if (lineItems.value.length === 0) {
    failValidation(() => {
      itemsError.value = t("At least one item is required");
    }, "At least one item is required");
    return false;
  }

  if (!lineItemsTable.value?.validateLineDrafts()) return false;

  if (hasOversell.value) {
    failValidation(() => {
      itemsError.value = t("One or more items exceeds available stock");
    }, "One or more items exceeds available stock");
    return false;
  }

  const discount = saleAmount(formValues.discount_value || "0");
  if (previewError.value || discount === null) {
    toast.add({ severity: "warn", summary: t("Cannot save"), detail: previewError.value ?? t(commercialErrors.amount), life: 3000 });
    return false;
  }

  const payload = {
    customer_id: selectedCustomerId.value,
    is_walk_in: isWalkIn.value,
    discount_type: props.order.discount_type,
    discount_value: discount.toFixed(),
    notes: formValues.notes || null,
    items: lineItems.value.map((item) => ({
      product_variant_id: item.product_variant_id,
      sale_unit_id: item.sale_unit_id,
      quantity: item.quantity,
      unit_price: item.unit_price,
      line_discount: item.line_discount ?? "0",
      conversion_factor: item.conversion_factor,
    })),
  };

  const submittedScope = recordScope.value;
  const markSaved = captureSubmission();
  const handleFailedResponse = () => {
    submitting.value = false;
    actionProcessing.value = false;
    toast.add({ severity: "error", summary: t("Error"), detail: t("Unable to save draft"), life: 3000 });
    // Keep the current draft and suppress Inertia's default error response/overlay.
    return false;
  };

  submitting.value = true;
  router.put(route("sales-orders.update", props.order.id), payload, {
    onSuccess: () => {
      submitting.value = false;
      if (submittedScope === recordScope.value && canEdit.value) markSaved();
      if (afterSave) {
        if (submittedScope === recordScope.value && canValidate.value) afterSave();
        else actionProcessing.value = false;
        return;
      }

      toast.add({ severity: "success", summary: t("Success"), detail: t("Sales order updated successfully"), life: 3000 });
    },
    onHttpException: handleFailedResponse,
    onNetworkError: handleFailedResponse,
    onCancel: () => {
      submitting.value = false;
      actionProcessing.value = false;
    },
    onError: (errs: Record<string, string>) => {
      submitting.value = false;
      actionProcessing.value = false;
      setErrors(errs);
      toast.add({ severity: "error", summary: t("Error"), detail: t("Please review the errors in the form"), life: 3000 });
      nextTick(() => {
        document.querySelector<HTMLInputElement>(".p-invalid")?.focus();
      });
    },
  });

  return true;
}

const submit = handleSubmit((formValues) => {
  saveDraft(formValues);
});

function runAction(method: "patch" | "post", routeName: string, data: Record<string, FormDataConvertible>, message: string): void {
  actionProcessing.value = true;
  router[method](route(routeName, props.order.id), data, {
    onSuccess: () => toast.add({ severity: "success", summary: t("Success"), detail: t(message), life: 3000 }),
    onError: (serverErrors: Record<string, string>) =>
      toast.add({
        severity: "error",
        summary: t("Error"),
        detail: Object.values(serverErrors)[0] ?? t("Please review the errors in the form"),
        life: 3000,
      }),
    onFinish: () => (actionProcessing.value = false),
  });
}

const validateOrder = handleSubmit((formValues) => {
  if (!canValidate.value || submitting.value || actionProcessing.value) return;

  actionProcessing.value = true;

  if (!saveDraft(formValues, () => runAction("patch", "sales-orders.validate", {}, "Sales order validated successfully"))) {
    actionProcessing.value = false;
  }
});
function reopenOrder(): void {
  if (!canReopen.value) return;

  reopenVisible.value = false;
  runAction("patch", "sales-orders.reopen", {}, "Sales order reopened for editing");
}
async function openFulfillment(event?: MouseEvent): Promise<void> {
  if (!canFulfill.value || actionProcessing.value || handoverPreviewLoading.value) return;

  if (event?.currentTarget instanceof HTMLElement) handoverTrigger = event.currentTarget;
  const requestedScope = recordScope.value;
  try {
    const response = await generateHandoverPreviewApi(props.order.id);
    if (recordScope.value !== requestedScope || !canFulfill.value) return;
    handoverRejection.value = null;
    handoverPreview.value = response.data.data;
    fulfillmentVisible.value = true;
  } catch {
    toast.add({ severity: "error", summary: t("Error"), detail: t("Unable to generate the handover list. Please try again."), life: 3000 });
  }
}
function restoreHandoverFocus(): void {
  handoverTrigger?.focus();
  handoverTrigger = null;
}
function fulfillOrder(): void {
  if (!canFulfill.value || handoverPreview.value === null || actionProcessing.value || handoverPreviewLoading.value) {
    return;
  }

  const requestedScope = recordScope.value;
  actionProcessing.value = true;
  router.patch(route("sales-orders.fulfill", props.order.id), { handover_token: handoverPreview.value.token }, {
    preserveScroll: true,
    onSuccess: () => toast.add({ severity: "success", summary: t("Success"), detail: t("Sales order fulfilled successfully"), life: 3000 }),
    onError: (serverErrors: Record<string, string>) => {
      if (recordScope.value === requestedScope) {
        handoverPreview.value = null;
        // Only the handover action's business or request-validation errors establish a rejected write.
        handoverRejection.value = serverErrors.fulfillment ?? serverErrors.handover_token ?? null;
      }
      toast.add({
        severity: "error",
        summary: t("Error"),
        detail: Object.values(serverErrors)[0] ?? t("The handover list is no longer available. Generate a new list."),
        life: 3000,
      });
    },
    onFinish: () => (actionProcessing.value = false),
  });
}
</script>

<template>
  <div :class="canEdit ? 'admin-form-page flex min-w-0 flex-1 flex-col' : undefined">
    <AdminPageHeader
      stronger-list-contrast
      :title="`${t('Edit Sales Order')} #${order.id}`"
      :compact-title="`${t('Edit sale')} #${order.id}`"
      :may-leave="confirmLeaving"
      :navigation-disabled="submitting || actionProcessing"
      class="mb-3"
    />

    <SalesOrderStatusStepper read-only-progress :status="order.status" />

    <div v-if="canEdit" :key="recordScope" class="@container flex flex-1 flex-col">
      <div class="grid min-w-0 grid-cols-12 items-start gap-4">
        <div class="col-span-12 flex min-w-0 flex-col gap-4 @min-[74rem]:col-span-8">
          <Card class="border border-surface-200 shadow-none! dark:border-surface-700">
            <template #title>{{ t("Order Details") }}</template>
            <template #content>
              <dl class="mb-4 mt-0 grid grid-cols-1 gap-4 @min-[36rem]:grid-cols-2">
                <div>
                  <dt class="text-sm text-surface-600 dark:text-surface-300">{{ t("Original store") }}</dt>
                  <dd class="m-0 flex items-baseline gap-2 font-medium wrap-anywhere">
                    <i class="fa fa-lock text-sm text-surface-600 dark:text-surface-300" aria-hidden="true" />
                    {{ order.store?.name ?? "—" }}
                  </dd>
                </div>
                <div>
                  <dt class="text-sm text-surface-600 dark:text-surface-300">{{ t("Created By") }}</dt>
                  <dd class="m-0 flex items-baseline gap-2 font-medium wrap-anywhere">
                    <i class="fa fa-lock text-sm text-surface-600 dark:text-surface-300" aria-hidden="true" />
                    {{ order.user?.full_name ?? "—" }}
                  </dd>
                </div>
              </dl>
              <div class="min-w-0">
                <CustomerSelect
                  v-model="selectedCustomerId"
                  :initial-customer="
                    order.customer
                      ? {
                          id: order.customer.id!,
                          first_name: order.customer.first_name ?? '',
                          last_name: order.customer.last_name ?? '',
                          email: order.customer.email,
                          phone: order.customer.phone,
                          tax_id: order.customer.tax_id ?? '',
                          tax_id_name: order.customer.tax_id_name ?? '',
                        }
                      : null
                  "
                  @select="selectCustomer"
                  @walk-in="selectWalkInCustomer"
                  @clear="clearCustomer"
                />
                <small v-if="customerError" class="text-red-500 dark:text-red-400 mt-2 block">{{ customerError }}</small>
                <CustomerDebtWarning
                  v-if="orderStoreId !== null"
                  :customer-id="selectedCustomerId"
                  :context="{ channel: 'administration', store_id: orderStoreId, sales_order_id: order.id }"
                />
              </div>
            </template>
          </Card>

          <Card class="border border-surface-200 shadow-none! dark:border-surface-700">
            <template #content>
              <SOLineItemsTable
                ref="lineItemsTable"
                v-model="lineItems"
                :precision="precision"
                :line-totals="preview.lineTotals"
                :saved-lines="historicalSale.inputs.lines"
                :get-remaining-base="getRemainingBase"
                :get-remaining-base-excluding-line="getRemainingBaseExcludingLine"
                :store-id="orderStoreId"
                :sales-order-id="order.id"
              />
              <small v-if="itemsError" class="text-red-500 dark:text-red-400 mt-2 block">{{ itemsError }}</small>
            </template>
          </Card>

          <Card class="border border-surface-200 shadow-none! dark:border-surface-700">
            <template #content>
              <div class="flex flex-col gap-1">
                <label for="so-notes">{{ t("Notes") }}</label>
                <Textarea
                  id="so-notes"
                  :model-value="notes"
                  v-bind="notesAttrs"
                  rows="2"
                  :class="{ 'p-invalid': submitCount > 0 && !!errors.notes }"
                  @update:model-value="setFieldValue('notes', $event)"
                />
                <small v-if="submitCount > 0 && errors.notes" class="text-red-500 dark:text-red-400">{{ errors.notes }}</small>
              </div>
            </template>
          </Card>
        </div>

        <aside class="col-span-12 flex min-w-0 flex-col gap-4 @min-[74rem]:col-span-4">
          <OrderTotalsCard
            class="border border-surface-200 shadow-none! dark:border-surface-700"
            :precision="precision"
            :sub-total="preview.totals?.subTotal ?? null"
            :discount="preview.totals?.discount ?? null"
            :tax-amount="preview.totals?.taxAmount ?? null"
            :total="preview.totals?.total ?? null"
          >
            <template #discount>
              <SODiscountField
                v-if="order.discount_type === 'flat'"
                class="flex-wrap [&>div]:flex-wrap"
                :sub-total="preview.subTotal ?? null"
                :precision="precision"
                :discount-value="discountValue"
                :discount-attrs="discountValueAttrs"
                @update:discount-value="setFieldValue('discount_value', $event)"
              />
              <div v-else class="flex items-center justify-between gap-2">
                <label for="so-order-percent">{{ t("Order discount") }} (%)</label>
                <InputText
                  id="so-order-percent"
                  v-model="discountValue"
                  v-bind="discountValueAttrs"
                  inputmode="decimal"
                  class="w-28 min-w-0"
                />
              </div>
            </template>
          </OrderTotalsCard>
          <Message v-if="previewError" severity="warn" :closable="false">{{ previewError }}</Message>
          <Card v-if="canValidate || canCancel" class="border border-surface-200 shadow-none! dark:border-surface-700">
            <template #title>{{ t("Next step") }}</template>
            <template #content>
              <div class="flex flex-col gap-3">
                <p v-if="canValidate" class="m-0 text-sm text-surface-500 dark:text-surface-400">{{ t("Validating saves your changes first.") }}</p>
                <Button
                  v-if="canValidate"
                  :label="t('Validate')"
                  icon="fa fa-check"
                  outlined
                  :loading="actionProcessing"
                  :disabled="submitting"
                  @click="validateOrder"
                />
                <Button
                  v-if="canCancel"
                  :label="t('Cancel')"
                  icon="fa fa-ban"
                  severity="danger"
                  outlined
                  :loading="actionProcessing"
                  @click="cancellationVisible = true"
                />
              </div>
            </template>
          </Card>
        </aside>
      </div>

      <SaleActionHistory :entries="order.action_history" class="mt-4" />
      <div class="mt-auto">
        <hr class="my-4 border-t border-surface-200 dark:border-surface-700" />
        <div class="@container flex justify-end">
          <Button
            type="button"
            icon="fa fa-save"
            :label="submitting ? t('Saving…') : t('Save')"
            class="[--admin-control-min:3rem] w-full @xl:w-1/2 @4xl:w-1/3"
            :loading="submitting"
            :disabled="submitting || actionProcessing"
            @click="submit"
          />
        </div>
      </div>
    </div>

    <div v-else class="grid grid-cols-12 gap-4">
      <div class="col-span-12 flex flex-col gap-4 lg:col-span-8">
        <SalesOrderSummaryCard :order="order" />
        <Card>
          <template #title>{{ t("Items") }}</template>
          <template #content><OrderItemsTable :items="order.items ?? []" /></template>
        </Card>
        <Card>
          <template #title><h2 class="m-0 text-inherit">{{ t("Payments") }}</h2></template>
          <template #content>
            <OrderPaymentsTable
              compact-receipts :payments="order.payments ?? []" :receipts="order.receipts" :outstanding-balance="order.exact.outstanding_balance"
              :applied-amount="order.exact.applied_amount" :sale-id="order.id"
            >
              <template #recorded-receipt="{ receipt, payment, annulledLabel }">
                <SaleReceiptCard
                  :sale-id="order.id" :receipt="receipt" :collection-number="receiptNumbers.get(receipt.id)"
                  :original-payment="payment" :annulled-label="annulledLabel"
                />
              </template>
            </OrderPaymentsTable>
            <ReceiptCorrectionHistory :corrections="order.receipt_corrections ?? []" :sale-id="order.id" label-payment-application class="mt-4" />
          </template>
        </Card>
        <SaleActionHistory :entries="order.action_history" />
      </div>
      <aside class="col-span-12 lg:col-span-4">
        <div class="lg:sticky lg:top-4">
          <OrderTotalsCard
            :sub-total="order.exact?.sub_total ?? String(order.sub_total ?? 0)"
            :discount="order.exact?.discount ?? String(order.discount ?? 0)"
            :tax-amount="order.exact?.tax_amount ?? String(order.tax_amount ?? 0)"
            :total="order.exact?.total ?? String(order.total ?? 0)"
            :discount-type="order.discount_type"
            :discount-value="order.exact?.discount_value ?? String(order.discount_value ?? 0)"
          />
          <Card v-show="showHandover || canPay || canReopen || canCancel || pendingCollectionSaleId === order.id" class="mt-4">
            <template #title>{{ t("Next step") }}</template>
            <template #content>
              <div class="flex flex-col gap-3">
                <p v-if="canFulfill || canPay" class="m-0 text-sm text-surface-500 dark:text-surface-400">
                  {{
                    canFulfill
                      ? t("Hand over the products when the order is ready")
                      : t("Record a payment to update the outstanding balance")
                  }}
                </p>
                <Message v-if="showHandover && !canFulfill" severity="warn" :closable="false">
                  <template #icon><i class="fa fa-triangle-exclamation" /></template>
                  {{ t("Payment is required for walk-in customers") }}
                </Message>
                <Button
                  v-if="showHandover"
                  :label="t('Product Handover')"
                  icon="fa fa-box"
                  outlined
                  raised
                  :loading="actionProcessing || handoverPreviewLoading"
                  :disabled="!canFulfill"
                  @click="openFulfillment"
                />
                <SOPaymentsPanel
                  v-if="collection" :key="order.id" :sale-id="order.id" :balance="order.exact.outstanding_balance"
                  :collection="collection" :disabled="actionProcessing || handoverPreviewLoading"
                  @pending-change="(id, pending) => pendingCollectionSaleId = pending ? id : undefined"
                />
                <Button
                  v-if="canReopen"
                  :label="t('Reopen for editing')"
                  icon="fa fa-pen-to-square"
                  severity="secondary"
                  outlined
                  raised
                  :loading="actionProcessing"
                  @click="reopenVisible = true"
                />
                <Button
                  v-if="canCancel"
                  :label="t(cancellationReturnContext ? 'Cancel sale with return' : 'Cancel')"
                  icon="fa fa-ban"
                  severity="danger"
                  outlined
                  raised
                  :loading="actionProcessing"
                  @click="cancellationVisible = true"
                />
              </div>
            </template>
          </Card>
        </div>
      </aside>
    </div>

    <FulfillmentDialog
      v-if="canFulfill"
      v-model:visible="fulfillmentVisible"
      :sale-id="order.id"
      :preview="handoverPreview"
      :rejection="handoverRejection"
      :processing="actionProcessing || handoverPreviewLoading"
      @confirm="fulfillOrder"
      @regenerate="openFulfillment"
      @after-hide="restoreHandoverFocus"
    />
    <CancellationDialog
      v-if="canCancel || cancellationVisible"
      v-model:visible="cancellationVisible"
      :sale-id="order.id"
      :context="cancellationReturnContext"
    />
    <Dialog v-if="canReopen" v-model:visible="reopenVisible" modal :header="t('Reopen sales order')" class="w-full max-w-md">
      <p class="m-0 text-surface-600 dark:text-surface-300">
        {{ t("Reopening allows the order to be edited. You must validate it again before generating a handover list.") }}
      </p>
      <template #footer>
        <Button :label="t('Cancel')" severity="secondary" text @click="reopenVisible = false" />
        <Button :label="t('Reopen for editing')" icon="fa fa-pen-to-square" :loading="actionProcessing" @click="reopenOrder" />
      </template>
    </Dialog>
  </div>
</template>
