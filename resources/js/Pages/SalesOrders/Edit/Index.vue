<script setup lang="ts">
import { Button, Card, Dialog, InputText, Message, Select, Textarea, useToast } from "primevue";
import { router } from "@inertiajs/vue3";
import type { FormDataConvertible } from "@inertiajs/core";
import { useI18n } from "vue-i18n";
import { useForm } from "vee-validate";
import { toTypedSchema } from "@vee-validate/yup";
import { object, string } from "yup";
import { route } from "ziggy-js";
import { ref, computed, nextTick } from "vue";
import AppLayout from "@layouts/admin.vue";
import { useAuth } from "@composables/useAuth";
import { useSalesOrderClient } from "@composables/useSalesOrderClient";
import { useStockLedger } from "@composables/useStockLedger";
import { collectionQuote } from "@/Utils/collectionQuote";
import { usePaymentsTotals } from "@/Composables/usePaymentsTotals";
import { commercialErrors, previewSale, saleAmount, salePrecision, savedOrderLine, savedSale } from "@/Utils/salesOrderTotals";
import SOLineItemsTable from "../Components/SOLineItemsTable.vue";
import SODiscountField from "../Components/SODiscountField.vue";
import SOPaymentsPanel from "../Components/SOPaymentsPanel.vue";
import CustomerSelect from "../Components/CustomerSelect.vue";
import CancellationDialog from "../Components/CancellationDialog.vue";
import FulfillmentDialog from "../Components/FulfillmentDialog.vue";
import OrderItemsTable from "../Components/OrderItemsTable.vue";
import OrderPaymentsTable from "../Components/OrderPaymentsTable.vue";
import ReceiptCorrectionHistory from "../Components/ReceiptCorrectionHistory.vue";
import OrderTotalsCard from "../Components/OrderTotalsCard.vue";
import SalesOrderStatusStepper from "../Components/SalesOrderStatusStepper.vue";
import SalesOrderSummaryCard from "../Components/SalesOrderSummaryCard.vue";
import type { LineItem } from "../Components/SOLineItemsTable.vue";
import type { ReceiptReassignmentOptions, SalesOrderActions, SalesOrderHandoverPreview, SalesOrderResponse, SalesOrderPaymentForm } from "@/Types/sales-order-types";

defineOptions({ layout: AppLayout });

// eslint-disable-next-line vue/prop-name-casing -- Keep the Inertia response keys.
const props = defineProps<{ order: SalesOrderResponse; saleActions: SalesOrderActions } & ReceiptReassignmentOptions>();

const toast = useToast();
const { t } = useI18n();
const { getSetting } = useAuth();
const historicalSale = computed(() => savedSale(props.order));
const { loading: handoverPreviewLoading, generateHandoverPreviewApi } = useSalesOrderClient();

const schema = toTypedSchema(
  object({
    discount_value: string().nullable().optional(),
    notes: string().nullable().optional().max(1000, t("Notes must not exceed 1000 characters")),
  }),
);

const { handleSubmit, errors, values, defineField, setFieldValue, setErrors, submitCount } = useForm({
  validationSchema: schema,
  validateOnMount: false,
  initialValues: {
    discount_value: historicalSale.value.inputs.discountValue,
    notes: props.order.notes,
  },
});

const [discountValue, discountValueAttrs] = defineField("discount_value");
const [notes, notesAttrs] = defineField("notes");

// Read-only store reference for this order. Stock on newly-added items is
// scoped to this store via the picker; the store itself is immutable on edit.
const orderStoreId = computed(() => props.order.store_id ?? null);
const orderStoreName = computed(() => props.order.store?.name ?? null);
const orderStoreOptions = computed(() =>
  orderStoreName.value !== null ? [{ name: orderStoreName.value, value: orderStoreId.value }] : [],
);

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
const lineItems = ref<LineItem[]>(
  (props.order.items ?? []).map((item) => ({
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
  })),
);

const precision = computed(() => salePrecision(getSetting("finance", "decimal_precision")));
const balance = computed(() => props.order.exact?.outstanding_balance ?? String(props.order.outstanding_balance));
const quote = computed(() => collectionQuote(balance.value, precision.value));
const payments = ref<SalesOrderPaymentForm[]>([
  { payment_method: "cash", amount: quote.value, reference: null },
]);
const paymentTotals = usePaymentsTotals(payments, balance, precision);

const itemsError = ref("");
const paymentsError = ref("");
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

const canEdit = computed(() => props.saleActions.edit && props.order.status === "draft");
const canValidate = computed(() => props.saleActions.manage && canEdit.value);
const canPay = computed(
  () => props.saleActions.collect && ["validated", "fulfilled"].includes(props.order.status) && props.order.payment_status !== "paid",
);
const showHandover = computed(() => props.saleActions.manage && props.order.status === "validated");
const canFulfill = computed(
  () => showHandover.value && (props.order.customer_id !== null || props.order.payment_status === "paid"),
);
const canCancel = computed(
  () => props.saleActions.manage &&
    (props.order.status === "draft" || (props.order.status === "validated" && props.order.payment_status === "pending")),
);
const canReopen = computed(
  () => props.saleActions.manage && props.order.status === "validated" && props.order.payment_status === "pending" &&
    (props.order.payments?.length ?? 0) === 0,
);
const paymentsVisible = ref(false);
const fulfillmentVisible = ref(false);
const handoverPreview = ref<SalesOrderHandoverPreview | null>(null);
const cancellationVisible = ref(false);
const reopenVisible = ref(false);
const actionProcessing = ref(false);

function saveDraft(formValues: { discount_value?: string | null; notes?: string | null }, afterSave?: () => void): boolean {
  if (!canEdit.value) return false;

  itemsError.value = "";
  paymentsError.value = "";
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

  submitting.value = true;
  router.put(route("sales-orders.update", props.order.id), payload, {
    onSuccess: () => {
      submitting.value = false;
      if (afterSave) {
        afterSave();
        return;
      }

      toast.add({ severity: "success", summary: t("Success"), detail: t("Sales order updated successfully"), life: 3000 });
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

function goBack() {
  window.history.back();
}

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
  if (!canValidate.value) return;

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
async function openFulfillment(): Promise<void> {
  if (!canFulfill.value) return;

  try {
    handoverPreview.value = (await generateHandoverPreviewApi(props.order.id)).data.data;
    fulfillmentVisible.value = true;
  } catch {
    toast.add({ severity: "error", summary: t("Error"), detail: t("Unable to generate the handover list. Please try again."), life: 3000 });
  }
}
function fulfillOrder(): void {
  if (!canFulfill.value || handoverPreview.value === null) {
    return;
  }

  actionProcessing.value = true;
  router.patch(route("sales-orders.fulfill", props.order.id), { handover_token: handoverPreview.value.token }, {
    onSuccess: () => toast.add({ severity: "success", summary: t("Success"), detail: t("Sales order fulfilled successfully"), life: 3000 }),
    onError: (serverErrors: Record<string, string>) => {
      handoverPreview.value = null;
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
function payOrder(): void {
  if (!canPay.value) return;

  paymentsError.value = "";
  if (!paymentTotals.value.valid) {
    paymentsError.value = t("Add a valid payment");
    return;
  }
  paymentsVisible.value = false;
  const rows = payments.value.map(payment => ({ ...payment, amount: payment.amount.trim().replace(",", ".") }));
  runAction("post", "sales-orders.pay", { payments: rows }, "Payment recorded successfully");
}
function cancelOrder(reason: string): void {
  if (!canCancel.value) return;

  cancellationVisible.value = false;
  runAction("patch", "sales-orders.cancel", { reason }, "Sales order cancelled successfully");
}
</script>

<template>
  <div>
    <div class="mb-6 flex items-center justify-between gap-4">
      <div class="flex items-center gap-3">
        <Button :aria-label="t('Back')" icon="fa fa-arrow-left" text rounded severity="secondary" @click="goBack" />
        <h2 class="text-2xl font-bold m-0">{{ t("Edit Sales Order") }} #{{ order.id }}</h2>
      </div>
      <Button
        v-if="canEdit"
        icon="fa fa-save"
        :label="t('Save')"
        raised
        class="uppercase"
        :loading="submitting"
        :disabled="submitting"
        @click="submit"
      />
    </div>

    <SalesOrderStatusStepper :status="order.status" />

    <div v-if="canEdit" class="grid grid-cols-12 gap-4">
      <div class="col-span-12 flex flex-col gap-4 lg:col-span-8">
        <Card>
          <template #title>{{ t("Order Details") }}</template>
          <template #content>
            <div class="grid grid-cols-1 gap-4 md:grid-cols-2">
              <div class="flex flex-col gap-2">
                <label for="so-store">{{ t("Store") }}</label>
                <Select
                  id="so-store"
                  size="large"
                  :model-value="orderStoreId"
                  :options="orderStoreOptions"
                  option-label="name"
                  option-value="value"
                  disabled
                />
              </div>
              <div>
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
              </div>
            </div>
          </template>
        </Card>

        <Card>
          <template #content>
            <SOLineItemsTable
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
      </div>

      <aside class="col-span-12 lg:col-span-4">
        <div class="lg:sticky lg:top-4">
          <OrderTotalsCard
            :precision="precision"
            :sub-total="preview.totals?.subTotal ?? null"
            :discount="preview.totals?.discount ?? null"
            :tax-amount="preview.totals?.taxAmount ?? null"
            :total="preview.totals?.total ?? null"
          >
            <template #discount>
              <SODiscountField
                v-if="order.discount_type === 'flat'"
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
                />
              </div>
            </template>
            <template #notes>
              <Message v-if="previewError" severity="warn" :closable="false">{{ previewError }}</Message>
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
          </OrderTotalsCard>
          <Card v-if="canValidate || canCancel" class="mt-4">
            <template #title>{{ t("Next step") }}</template>
            <template #content>
              <div class="flex flex-col gap-3">
                <p v-if="canValidate" class="m-0 text-sm text-surface-500 dark:text-surface-400">{{ t("Validating saves your changes first.") }}</p>
                <Button
                  v-if="canValidate"
                  :label="t('Validate')"
                  icon="fa fa-check"
                  outlined
                  raised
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

    <div v-else class="grid grid-cols-12 gap-4">
      <div class="col-span-12 flex flex-col gap-4 lg:col-span-8">
        <SalesOrderSummaryCard :order="order" />
        <Card>
          <template #title>{{ t("Items") }}</template>
          <template #content><OrderItemsTable :items="order.items ?? []" /></template>
        </Card>
        <Card>
          <template #title>{{ t("Payments") }}</template>
          <template #content>
            <OrderPaymentsTable
              :payments="order.payments ?? []" :outstanding-balance="order.exact.outstanding_balance"
              :applied-amount="order.exact.applied_amount" :sale-id="order.id" :reassignment="{ reassignable_receipt_ids, receipt_reassignment_targets }" />
            <ReceiptCorrectionHistory :corrections="order.receipt_corrections ?? []" :sale-id="order.id" class="mt-4" />
          </template>
        </Card>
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
          <Card v-if="showHandover || canPay || canReopen || canCancel" class="mt-4">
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
                <Button
                  v-if="canPay"
                  :label="t('Payments')"
                  icon="fa fa-credit-card"
                  severity="success"
                  outlined
                  raised
                  :loading="actionProcessing"
                  @click="paymentsVisible = true"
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
                  :label="t('Cancel')"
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

    <Dialog v-if="canPay" v-model:visible="paymentsVisible" modal :header="t('Payments')" class="w-full max-w-3xl">
      <SOPaymentsPanel v-model="payments" :totals="paymentTotals" :error="paymentsError" @update:model-value="paymentsError = ''" />
      <template #footer>
        <Button :label="t('Close')" severity="secondary" @click="paymentsVisible = false" />
        <Button :label="t('Record Payment')" :loading="actionProcessing" @click="payOrder" />
      </template>
    </Dialog>
    <FulfillmentDialog
      v-if="canFulfill"
      v-model:visible="fulfillmentVisible"
      :preview="handoverPreview"
      :processing="actionProcessing || handoverPreviewLoading"
      @confirm="fulfillOrder"
      @regenerate="openFulfillment"
    />
    <CancellationDialog v-if="canCancel" v-model:visible="cancellationVisible" :processing="actionProcessing" @confirm="cancelOrder" />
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
