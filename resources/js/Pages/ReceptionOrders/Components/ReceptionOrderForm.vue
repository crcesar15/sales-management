<script setup lang="ts">
import { Button, Card, DatePicker, Dialog, Message, Select, Popover, Textarea, useToast } from "primevue";
import { router } from "@inertiajs/vue3";
import { useI18n } from "vue-i18n";
import { useForm } from "vee-validate";
import { toTypedSchema } from "@vee-validate/yup";
import { object, number, string, date } from "yup";
import { route } from "ziggy-js";
import { useReceptionDraftGuard } from "../useReceptionDraftGuard";
import { ref, computed, nextTick, onUnmounted, watch } from "vue";
import { useAuth } from "@composables/useAuth";
import AdminPageHeader from "@layouts/Components/AdminPageHeader.vue";
import { useCurrencyFormatter } from "@/Composables/useCurrencyFormatter";
import { useDatetimeFormatter } from "@composables/useDatetimeFormatter";
import ReceptionProductsSection from "./ReceptionProductsSection.vue";
import ReceptionProductsTable from "./ReceptionLineItems.vue";
import ReceptionFieldError from "./ReceptionFieldError.vue";
import { draftProductsFor, itemPayload, lotAnchor, lotFieldAnchor, productAnchor, productIssues, purchaseUnit, receivedAnchor, receivedQuantity, serverIssueTarget, type DraftProduct, type ProductIssue, type ReceptionPurchase } from "./receptionProducts";
import type { ReceptionOrderPayload, ReceptionOrderResponse } from "@/Types/reception-order-types";
import POStatusBadge from "../../PurchaseOrders/Components/POStatusBadge.vue";

const props = defineProps<{
  purchaseOrders?: ReceptionPurchase[];
  receptionOrder?: ReceptionOrderResponse;
  stores: Array<{ id: number; name: string }>;
}>();

const { can } = useAuth();
const toast = useToast();
const { t } = useI18n();
const { formatCurrency } = useCurrencyFormatter();
const { formatDateOnly, parseDateOnly, toDateOnly, datePickerFormat } = useDatetimeFormatter();

const phoneViewport = window.matchMedia("(width < 768px)");
const isPhoneViewport = ref(phoneViewport.matches);
const phone = computed(() => !props.receptionOrder && isPhoneViewport.value);
function updatePhoneViewport() {
  isPhoneViewport.value = phoneViewport.matches;
}
phoneViewport.addEventListener("change", updatePhoneViewport);
onUnmounted(() => phoneViewport.removeEventListener("change", updatePhoneViewport));

const storeOptions = computed(() => props.stores.map((s) => ({ name: s.name, value: s.id })));

const currentStoreIsEligible = computed(() => props.stores.some((store) => store.id === props.receptionOrder?.store_id));

const schema = toTypedSchema(
  object({
    purchase_order_id: number().required().typeError(t("Purchase order is required")),
    store_id: number().required().typeError(t("Store is required")),
    reception_date: date().nullable().optional(),
    notes: string().nullable().optional().max(1000, t("Notes must not exceed 1000 characters")),
  }),
);

const { handleSubmit, isSubmitting, errors, values, defineField, setFieldValue, submitCount } = useForm({
  validationSchema: schema,
  validateOnMount: false,
  initialValues: {
    purchase_order_id: props.receptionOrder?.purchase_order_id,
    store_id: currentStoreIsEligible.value ? props.receptionOrder?.store_id : undefined,
    reception_date: parseDateOnly(props.receptionOrder?.reception_date ?? null),
    notes: props.receptionOrder?.notes ?? null,
  },
});

const [receptionDate, receptionDateAttrs] = defineField("reception_date");
const [notes, notesAttrs] = defineField("notes");

const lineItems = ref<DraftProduct[]>(draftProductsFor(props.receptionOrder?.purchase_order?.line_items ?? [], props.receptionOrder));
const includedItems = computed(() => lineItems.value.filter((item) => !item.omitted));
// Compare only at hydration: intentionally omitting a linked product must remain possible.
const hasUnlinkedItems = !!props.receptionOrder && includedItems.value.length !== props.receptionOrder.line_items.length;
const updateError = ref("");
const productCount = computed(() => t("{included} of {total} products to receive", {
  included: includedItems.value.length, total: lineItems.value.length,
}, lineItems.value.length));
const productsTable = ref<InstanceType<typeof ReceptionProductsTable> | null>(null);
const serverErrors = ref<Record<string, string>>({});
const formRoot = ref<HTMLElement | null>(null);
const formTargets = { purchase_order_id: "purchase-order", store_id: "store", reception_date: "reception-date", notes: "notes" };
type FormField = keyof typeof formTargets;
const serverFormErrors = ref<Partial<Record<FormField, string>>>({});
const formErrors = computed(() => ({ ...errors.value, ...serverFormErrors.value }));
const missingFormLabels = computed<Partial<Record<FormField, string>>>(() => ({
  purchase_order_id: values.purchase_order_id == null && !serverFormErrors.value.purchase_order_id ? t("Purchase Order") : undefined,
  store_id: values.store_id == null && !serverFormErrors.value.store_id ? t("Destination Store") : undefined,
}));

// VeeValidate can revalidate the entire schema on one edit. Only clear the server error for the value that changed.
for (const field of Object.keys(formTargets) as FormField[]) {
  watch(() => field === "reception_date" ? toDateOnly(values.reception_date) : values[field], () => {
    delete serverFormErrors.value[field];
  });
}
const omittedItems = computed(() => lineItems.value.filter((item) => item.omitted));
const receivedTotals = computed(() => {
  const totals = new Map<string, number>();
  for (const item of includedItems.value) {
    const quantity = receivedQuantity(item);
    if (quantity === null) continue;
    const unit = purchaseUnit(item);
    totals.set(unit, (totals.get(unit) ?? 0) + quantity);
  }
  return [...totals];
});
const saving = ref(false);
const processing = computed(() => isSubmitting.value || saving.value);
const draftProducts = () => JSON.stringify(lineItems.value);
const { confirmLeaving, captureSubmission } = useReceptionDraftGuard(
  () => [values, lineItems.value],
  () => processing.value,
);

// PrimeVue displays an emitted choice immediately; only the form value commits it.
const purchaseChoice = ref<number>();
let initialProducts = draftProducts();
const purchaseSwitchOpen = ref(false);

const selectedPurchaseOrder = computed(() => props.purchaseOrders?.find((po) => po.id === values.purchase_order_id) ?? null);

const purchase = computed(() => props.receptionOrder?.purchase_order ?? selectedPurchaseOrder.value);

function choosePurchaseOrder(id: number) {
  purchaseChoice.value = id;
  if (id === values.purchase_order_id) return;
  if (draftProducts() !== initialProducts) purchaseSwitchOpen.value = true;
  else setFieldValue("purchase_order_id", id);
}

function finishPurchaseSwitch(replace: boolean) {
  if (replace && purchaseChoice.value !== undefined) {
    setFieldValue("purchase_order_id", purchaseChoice.value);
  } else {
    purchaseChoice.value = values.purchase_order_id;
  }
  purchaseSwitchOpen.value = false;
}

function targetForField(field: string): string {
  return Object.hasOwn(formTargets, field) ? formTargets[field as FormField] : field;
}

function issueElement(field: string) {
  return formRoot.value?.querySelector<HTMLElement>(`#${CSS.escape(targetForField(field))}`);
}

function focusIssue(field: string) {
  if (phone.value) {
    if (productsTable.value?.focusPhoneIssue([field])) return;
  } else {
    productsTable.value?.reveal([field]);
  }
  nextTick(() => issueElement(field)?.focus());
}

function warnAboutIssues(count: number) {
  toast.add({
    severity: "warn",
    summary: count ? t("{count} fields need attention", count) : t("Please review the errors in the form"),
    life: 3000,
  });
}

function notifyIssues() {
  const fields = issues.value.map(({ field }) => field);
  if (!fields.length) return;
  if (phone.value) {
    // Product inputs may not be mounted. Their issue anchors distinguish controls from groups.
    const controlCount = fields.filter((field) => Object.hasOwn(formTargets, field) || includedItems.value.some((item) =>
      field === receivedAnchor(item) || item.batches.some((lot) => field.startsWith(`${lotAnchor(lot)}-`)),
    )).length;
    warnAboutIssues(controlCount);
    const detail = (Object.keys(formTargets) as FormField[]).find((field) => field !== "notes" && fields.includes(field));
    if (detail) focusIssue(detail);
    else if (!productsTable.value?.focusPhoneIssue(fields)) {
      if (fields.includes("products-section")) focusIssue("products-section");
      else if (fields.includes("notes")) focusIssue("notes");
    }
    return;
  }

  productsTable.value?.reveal(fields);
  nextTick(() => {
    // Group errors (e.g. an unbalanced allocation) stay visible, but only controls count as fields.
    const targets = fields.flatMap((field) => {
      const target = issueElement(field);
      return target ? [target] : [];
    });
    const controls = targets.filter((target) => target.matches("input, select, textarea, [role='combobox']"));
    warnAboutIssues(controls.length);
    let first: HTMLElement | undefined;
    for (const target of controls.length ? controls : targets) {
      if (!first || (first.compareDocumentPosition(target) & Node.DOCUMENT_POSITION_PRECEDING)) first = target;
    }
    first?.focus();
  });
}

function checkProducts(): ProductIssue[] {
  if (!props.receptionOrder && !selectedPurchaseOrder.value) return [];
  return includedItems.value.length
    ? includedItems.value.flatMap((item) => productIssues(item, t))
    : [{ field: "products-section", message: t("At least one item is required") }];
}

const issues = computed(() => {
  if (submitCount.value === 0) return [];
  const entries = new Map(checkProducts().map((issue) => [issue.field, issue]));
  for (const [field, message] of Object.entries(serverErrors.value)) entries.set(field, { field, message });
  for (const [field, message] of Object.entries(formErrors.value)) {
    if (message) entries.set(field, { field, message, missingLabel: missingFormLabels.value[field as FormField] });
  }
  return [...entries.values()];
});

const crossSectionIssues = computed(() => {
  const sections = new Set(issues.value.map(({ field }) => field === "notes" ? "summary" : field in formTargets ? "details" : "products"));
  return sections.size > 1 ? issues.value : [];
});

function productEdited(item: DraftProduct, changed: string[]) {
  const current = lineItems.value.find((line) => line.id === item.id);
  if (!current) return;
  const targets = new Set(changed);
  if (current.omitted !== item.omitted) targets.add("products-section");
  const unavailableLots = item.batches.filter((lot) => current.omitted || !current.batches.some(({ id }) => id === lot.id));
  if (item.split && !current.split) {
    const [lot] = current.batches;
    targets.add(lotAnchor(lot));
    targets.add(lotFieldAnchor(lot, "purchase_unit_quantity"));
    targets.add(lotFieldAnchor(lot, "loose_unit_quantity"));
  }
  const affected = (field: string) => targets.has(field) || (current.omitted && field.startsWith(productAnchor(item))) ||
    unavailableLots.some((lot) => field === lotAnchor(lot) || field.startsWith(`${lotAnchor(lot)}-`));
  serverErrors.value = Object.fromEntries(Object.entries(serverErrors.value).filter(([field]) => !affected(field)));
}

const vendorInfoPopover = ref();

function toggleVendorInfo(event: Event) {
  vendorInfoPopover.value.toggle(event);
}

watch(
  () => values.purchase_order_id,
  () => {
    lineItems.value = draftProductsFor(selectedPurchaseOrder.value?.line_items ?? []);
    initialProducts = draftProducts();
    serverErrors.value = {};
  },
);

const validateAndSave = handleSubmit((formValues) => {
  if (checkProducts().length) return false;

  const submittedItems = includedItems.value;
  const payload = {
    store_id: formValues.store_id,
    reception_date: toDateOnly(formValues.reception_date),
    notes: formValues.notes || null,
    items: submittedItems.map(itemPayload),
  } satisfies Omit<ReceptionOrderPayload, "purchase_order_id">;

  const markSaved = captureSubmission();
  let rejected = false;
  const receipt = props.receptionOrder;
  router.visit(receipt ? route("reception-orders.update", receipt.id) : route("reception-orders.store"), {
    method: receipt ? "put" : "post",
    data: receipt ? payload : { ...payload, purchase_order_id: formValues.purchase_order_id },
    preserveState: true,
    onSuccess: () => {
      updateError.value = "";
      serverFormErrors.value = {};
      serverErrors.value = {};
      markSaved();
      toast.add({ severity: "success", summary: t("Success"), detail: t(receipt ? "Reception order updated successfully" : "Reception order created successfully"), life: 3000 });
    },
    onError: (errs: Record<string, string>) => {
      updateError.value = errs.status ?? "";
      const rejectedFields: Partial<Record<FormField, string>> = {};
      const productErrors: Record<string, string> = {};
      for (const [field, message] of Object.entries(errs)) {
        if (field === "items" || field.startsWith("items.")) {
          const target = serverIssueTarget(submittedItems, field);
          productErrors[target] = [productErrors[target], message].filter(Boolean).join(" ");
        } else if (Object.hasOwn(formTargets, field)) {
          rejectedFields[field as FormField] = message;
        }
      }
      serverErrors.value = productErrors;
      serverFormErrors.value = rejectedFields;
      rejected = true;
    },
    onStart: () => { saving.value = true; },
    onFinish: () => {
      saving.value = false;
      if (rejected) notifyIssues();
    },
  });
  return true;
});

async function submit() {
  if (processing.value || hasUnlinkedItems) return;
  // Wait for VeeValidate to release disabled controls before focusing the first error.
  if (!await validateAndSave()) notifyIssues();
}

const productsError = computed(() => issues.value.find(({ field }) => field === "products-section")?.message);
</script>

<template>
  <div ref="formRoot">
    <AdminPageHeader :compact-title="receptionOrder ? `${t('Edit reception')} #${receptionOrder.id}` : t('Create reception')" :title="receptionOrder ? `${t('Edit Reception Order')} #${receptionOrder.id}` : t('Create Reception Order')" :may-leave="confirmLeaving" :navigation-disabled="processing" class="reception-page-header mb-3" />

    <div class="grid grid-cols-12 gap-4">
      <div class="col-span-12">
        <Card class="mb-4 border border-surface-200 shadow-none! dark:border-surface-700">
          <template #title>{{ t("Order Details") }}</template>
          <template #content>
            <div class="flex flex-col gap-4">
              <p class="text-sm text-surface-600 dark:text-surface-300">{{ t("Fields marked * are required.") }}</p>
              <div v-if="receptionOrder" class="flex flex-col gap-1">
                <span>{{ t("Purchase Order") }}</span>
                <div class="flex flex-wrap items-center gap-2 rounded-border border border-surface-300 bg-surface-50 px-3 py-2 dark:border-surface-600 dark:bg-surface-800">
                  <i class="fa fa-lock" aria-hidden="true" />
                  <a
                    v-if="receptionOrder.purchase_order?.id && can('purchase_order.view')"
                    class="font-medium text-primary-700 underline underline-offset-2 dark:text-primary-200"
                    :href="route('purchase-orders.show', receptionOrder.purchase_order.id)"
                    target="_blank"
                  >
                    #{{ receptionOrder.purchase_order.id }}
                  </a>
                  <span v-else class="font-medium">#{{ receptionOrder.purchase_order_id }}</span>
                  <POStatusBadge v-if="receptionOrder.purchase_order" :status="receptionOrder.purchase_order.status" />
                  <span class="text-sm text-surface-600 dark:text-surface-300">({{ t("cannot be changed") }})</span>
                </div>
              </div>

              <div v-else class="flex flex-col gap-1">
                <div class="flex min-h-6 items-center gap-1">
                  <label id="purchase-order-label" for="purchase-order">
                    {{ t("Purchase Order") }}
                    <span aria-hidden="true" class="text-red-700 dark:text-red-300">*</span>
                  </label>
                  <ReceptionFieldError
                    id="purchase-order-error" :label="t('Purchase Order')" :message="submitCount > 0 ? formErrors.purchase_order_id : undefined"
                    :missing="!!missingFormLabels.purchase_order_id" :disabled="processing"
                  />
                </div>
                <Select
                  input-id="purchase-order"
                  aria-labelledby="purchase-order-label"
                  :model-value="purchaseChoice"
                  :options="purchaseOrders"
                  option-label="id"
                  option-value="id"
                  :placeholder="t('Select Purchase Order')"
                  :invalid="submitCount > 0 && !!formErrors.purchase_order_id"
                  :pt="{ label: { 'aria-required': 'true', 'aria-describedby': submitCount > 0 && formErrors.purchase_order_id ? 'purchase-order-error' : undefined, class: 'min-w-0 whitespace-normal!' }, pcFilter: { root: { 'aria-label': t('Search') } } }"
                  :disabled="processing"
                  overlay-class="max-w-[calc(100vw-2rem)]"
                  :overlay-style="phone ? { width: '0' } : undefined"
                  filter
                  class="w-full"
                  @update:model-value="choosePurchaseOrder"
                >
                  <template #value="slotProps">
                    <span v-if="selectedPurchaseOrder" class="flex flex-wrap items-center gap-x-2 gap-y-1">
                      <span class="font-medium">#{{ selectedPurchaseOrder.id }}</span>
                      <span class="text-surface-500">—</span>
                      <span class="wrap-anywhere">{{ selectedPurchaseOrder.vendor?.fullname }}</span>
                      <POStatusBadge :status="selectedPurchaseOrder.status" />
                    </span>
                    <span v-else>{{ slotProps.placeholder }}</span>
                  </template>
                  <template #option="slotProps">
                    <div class="flex w-full min-w-0 flex-wrap items-center justify-between gap-2 py-1 whitespace-normal">
                      <div class="flex min-w-0 flex-col gap-0.5">
                        <div class="flex gap-2" :class="phone ? 'items-start' : 'items-center'">
                          <span class="font-medium" :class="{ 'shrink-0': phone }">#{{ slotProps.option.id }}</span>
                          <span class="text-surface-600 wrap-anywhere dark:text-surface-300">{{ slotProps.option.vendor?.fullname }}</span>
                        </div>
                        <div class="flex items-center gap-3 text-xs text-surface-500" :class="{ 'flex-wrap': phone }">
                          <span v-if="slotProps.option.order_date">
                            <i class="fa fa-calendar mr-1" />
                            {{ formatDateOnly(slotProps.option.order_date) }}
                          </span>
                          <span v-if="phone">{{ t("{count} items", slotProps.option.line_items?.length ?? 0) }}</span>
                          <span v-else>{{ slotProps.option.line_items?.length ?? 0 }} {{ t("items") }}</span>
                        </div>
                      </div>
                      <div class="ml-auto flex flex-wrap items-center justify-end gap-2">
                        <span v-if="slotProps.option.total !== null" class="font-medium text-sm tabular-nums">
                          {{ formatCurrency(String(slotProps.option.total ?? 0)) }}
                        </span>
                        <POStatusBadge :status="slotProps.option.status" />
                      </div>
                    </div>
                  </template>
                </Select>
              </div>

              <div v-if="selectedPurchaseOrder" class="flex items-center gap-2">
                <span class="text-sm text-surface-500">{{ t("Vendor") }}:</span>
                <span class="min-w-0 font-medium wrap-anywhere">{{ selectedPurchaseOrder.vendor?.fullname ?? "—" }}</span>
                <Button
                  v-if="selectedPurchaseOrder.vendor?.id"
                   v-tooltip.top="t('Vendor Information')"
                   :aria-label="t('Vendor Information')"
                  icon="fa fa-eye"
                  text
                  size="small"
                  @click="toggleVendorInfo"
                />
                <Popover ref="vendorInfoPopover">
                  <div v-if="selectedPurchaseOrder.vendor" class="w-64 max-w-[calc(100vw-4rem)] wrap-anywhere">
                    <h4 class="text-lg font-semibold mb-3">{{ selectedPurchaseOrder.vendor.fullname }}</h4>
                    <div class="flex flex-col gap-2 text-sm">
                      <div v-if="selectedPurchaseOrder.vendor.email" class="flex items-center gap-2">
                        <i class="fa fa-envelope text-surface-400 w-4 text-center" />
                        <a :href="'mailto:' + selectedPurchaseOrder.vendor.email" class="text-primary-500 hover:underline">
                          {{ selectedPurchaseOrder.vendor.email }}
                        </a>
                      </div>
                      <div v-if="selectedPurchaseOrder.vendor.phone" class="flex items-center gap-2">
                        <i class="fa fa-phone text-surface-400 w-4 text-center" />
                        <a :href="'tel:' + selectedPurchaseOrder.vendor.phone" class="text-primary-500 hover:underline">
                          {{ selectedPurchaseOrder.vendor.phone }}
                        </a>
                      </div>
                      <div v-if="selectedPurchaseOrder.vendor.address" class="flex items-start gap-2">
                        <i class="fa fa-location-dot text-surface-400 w-4 text-center mt-0.5" />
                        <span>{{ selectedPurchaseOrder.vendor.address }}</span>
                      </div>
                    </div>
                  </div>
                </Popover>
              </div>

              <div v-if="receptionOrder" class="text-sm text-surface-600 dark:text-surface-300">
                <div>{{ t("Current store") }}: {{ receptionOrder.store?.name ?? "—" }}</div>
                <div v-if="!currentStoreIsEligible && stores.length" id="destination-ineligible">{{ t("The current store is not an eligible destination. Select an eligible store.") }}</div>
              </div>
              <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                <div class="flex flex-col gap-1">
                  <div class="flex min-h-6 items-center gap-1">
                    <label id="store-label" for="store">
                      {{ t("Destination Store") }}
                      <span aria-hidden="true" class="text-red-700 dark:text-red-300">*</span>
                    </label>
                    <ReceptionFieldError
                      id="store-error" :label="t('Destination Store')" :message="submitCount > 0 ? formErrors.store_id : undefined"
                      :missing="!!missingFormLabels.store_id" :disabled="processing"
                    />
                  </div>
                  <Select
                    input-id="store"
                    aria-labelledby="store-label"
                    :disabled="processing"
                    :model-value="values.store_id"
                    :options="storeOptions"
                    option-label="name"
                    option-value="value"
                    :placeholder="t('Select Store')"
                    :invalid="submitCount > 0 && !!formErrors.store_id"
                    :pt="{ label: { 'aria-required': 'true', 'aria-describedby': [submitCount > 0 && formErrors.store_id && 'store-error', stores.length === 0 && 'destination-unavailable', receptionOrder && !currentStoreIsEligible && stores.length > 0 && 'destination-ineligible'].filter(Boolean).join(' ') || undefined, class: 'whitespace-normal! wrap-anywhere' }, pcFilter: { root: { 'aria-label': t('Search') } } }"
                    filter
                    class="w-full"
                    @update:model-value="setFieldValue('store_id', $event)"
                  />
                  <small v-if="stores.length === 0" id="destination-unavailable">{{ t("No eligible destination stores available") }}</small>
                </div>
                <div class="flex flex-col gap-1">
                  <div class="flex min-h-6 items-center gap-1">
                    <label for="reception-date">{{ t("Reception Date") }}</label>
                    <ReceptionFieldError
                      id="reception-date-error" :label="t('Reception Date')" :message="submitCount > 0 ? formErrors.reception_date : undefined"
                      :disabled="processing"
                    />
                  </div>
                  <DatePicker
                    input-id="reception-date"
                    v-model="receptionDate"
                    v-bind="receptionDateAttrs"
                    :disabled="processing"
                    show-icon
                    :date-format="datePickerFormat"
                    fluid
                    :invalid="submitCount > 0 && !!formErrors.reception_date"
                    :pt="{ pcInputText: { root: { 'aria-describedby': submitCount > 0 && formErrors.reception_date ? 'reception-date-error' : undefined } } }"
                  />
                </div>
              </div>
            </div>
          </template>
        </Card>

        <ReceptionProductsSection :phone="phone">
          <template #default="{ compact }">
            <div id="products-section" tabindex="-1" :aria-describedby="productsError ? 'products-error' : undefined">
              <div v-if="!receptionOrder && !selectedPurchaseOrder" class="flex flex-col items-center justify-center py-10 text-surface-600 dark:text-surface-300">
                <i class="fa fa-hand-pointer text-4xl mb-3" aria-hidden="true" />
                <span class="font-medium text-lg mb-1">{{ t("Select a purchase order first") }}</span>
                <small>{{ t("Line items from purchase order") }}</small>
              </div>
              <ReceptionProductsTable
                v-else-if="lineItems.length" :key="values.purchase_order_id" ref="productsTable" v-model="lineItems"
                :phone="phone" :count-label="compact && !phone ? productCount : undefined"
                :server-errors="serverErrors" :show-validation="submitCount > 0" :disabled="processing" @edit="productEdited"
              />
              <p v-else class="text-surface-600 dark:text-surface-300">{{ t("No products available to receive.") }}</p>
              <Message v-if="productsError" severity="error" size="small" icon="fa fa-circle-exclamation" :pt="{ root: { id: 'products-error', class: 'mt-2' }, icon: { 'aria-hidden': 'true' } }">{{ productsError }}</Message>
            </div>
          </template>
          <template #closing="{ compact }">
            <div class="flex flex-col gap-4" :class="{ 'mt-4': phone || !compact }">
              <div v-if="purchase && (!phone || receivedTotals.length)" class="flex flex-col gap-2 text-sm">
                <template v-if="compact && !phone">
                  <div class="flex justify-between gap-3 text-sm">
                    <span class="text-surface-600 dark:text-surface-300">{{ t("Purchase Order") }}</span>
                    <span class="font-medium">#{{ purchase.id }}</span>
                  </div>
                  <div class="flex justify-between gap-3 text-sm">
                    <span class="text-surface-600 dark:text-surface-300">{{ t("Vendor") }}</span>
                    <span class="min-w-0 font-medium wrap-anywhere">{{ purchase.vendor?.fullname ?? "—" }}</span>
                  </div>
                  <div v-if="purchase.total !== null" class="flex justify-between gap-3 text-sm">
                    <span class="text-surface-600 dark:text-surface-300">{{ t("PO Total") }}</span>
                    <span class="text-right font-medium tabular-nums">{{ formatCurrency(String(purchase.total ?? 0)) }}</span>
                  </div>
                  <div class="flex justify-between gap-3 text-sm">
                    <span class="text-surface-600 dark:text-surface-300">{{ t("Total Items") }}</span>
                    <span class="text-right font-medium tabular-nums">{{ includedItems.length }}</span>
                  </div>
                </template>
                <div class="flex flex-wrap items-baseline justify-between gap-x-3 gap-y-1">
                  <span v-if="!compact && !phone" role="status" class="font-medium">{{ productCount }}</span>
                  <span v-else-if="receivedTotals.length" class="text-surface-600 dark:text-surface-300">{{ t("Received quantities") }}</span>
                  <ul v-if="receivedTotals.length" :aria-label="t('Received quantities')" class="flex flex-wrap gap-x-3 gap-y-1 font-medium tabular-nums">
                    <li v-for="[unit, quantity] in receivedTotals" :key="unit">{{ quantity }} {{ unit }}</li>
                  </ul>
                </div>
                <div v-if="!phone && omittedItems.length" class="flex min-w-0 flex-wrap justify-between gap-x-3 gap-y-1 text-sm">
                  <span class="text-surface-600 dark:text-surface-300">{{ t("Omitted products") }}</span>
                  <ul class="space-y-1 font-medium wrap-anywhere">
                    <li v-for="item in omittedItems" :key="item.id">{{ item.product_name }}</li>
                  </ul>
                </div>
              </div>
              <div v-else-if="compact && !phone" class="text-center py-4 text-sm text-surface-600 dark:text-surface-300">
                {{ t("Select a purchase order to see summary") }}
              </div>
              <div class="flex flex-col gap-1" :class="{ 'border-t border-surface-200 pt-4 dark:border-surface-700': !compact && !phone }">
                <div class="flex min-h-6 items-center gap-1">
                  <label for="notes">{{ phone || compact ? t("Notes") : t("Reception notes (optional)") }}</label>
                  <ReceptionFieldError
                    id="notes-error" :label="t('Notes')" :message="submitCount > 0 ? formErrors.notes : undefined"
                    :disabled="processing"
                  />
                </div>
                <Textarea
                  id="notes"
                  v-model="notes"
                  v-bind="notesAttrs"
                  :disabled="processing"
                  :rows="phone || compact ? 4 : 2"
                  :placeholder="phone || compact ? t('Optional notes') : undefined"
                  :invalid="submitCount > 0 && !!formErrors.notes"
                  :aria-describedby="submitCount > 0 && formErrors.notes ? 'notes-error' : undefined"
                />
              </div>
              <nav v-if="crossSectionIssues.length" aria-labelledby="reception-errors-title" class="sr-only space-y-1 text-sm focus-within:not-sr-only">
                <p id="reception-errors-title" class="font-semibold">{{ t("Please review the errors in the form") }}</p>
                <ul class="space-y-1">
                  <li v-for="issue in crossSectionIssues" :key="issue.field">
                    <a :href="`#${targetForField(issue.field)}`" class="font-medium text-primary-700 underline underline-offset-2 dark:text-primary-200" @click.prevent="focusIssue(issue.field)">{{ issue.missingLabel ?? issue.message }}</a>
                  </li>
                </ul>
              </nav>
            </div>
          </template>
          <template #save>
            <Message v-if="hasUnlinkedItems || updateError" severity="error" class="mt-4">
              {{ hasUnlinkedItems ? t("Cannot save because some reception products are not linked to the purchase order.") : updateError }}
            </Message>
            <hr class="my-4 border-t border-surface-200 dark:border-surface-700" />
            <div class="@container flex justify-end">
              <Button icon="fa fa-save" :label="saving ? t('Saving…') : t('Save')" class="[--admin-control-min:3rem] w-full" :class="{ '@xl:w-1/2 @4xl:w-1/3': !phone }" :loading="saving" :disabled="processing || hasUnlinkedItems" @click="submit" />
            </div>
          </template>
        </ReceptionProductsSection>
      </div>
    </div>

    <Dialog
      v-if="!receptionOrder"
      :visible="purchaseSwitchOpen"
      modal
      :draggable="false"
      :closable="false"
      :header="t('Change purchase order?')"
      class="w-[min(28rem,calc(100vw-2rem))]"
      aria-describedby="purchase-switch-description"
      @update:visible="finishPurchaseSwitch(false)"
      @after-hide="focusIssue('purchase_order_id')"
    >
      <p id="purchase-switch-description">{{ t("Changing to purchase order #{order} replaces the lots you edited.", { order: purchaseChoice }) }}</p>
      <template #footer>
        <div class="grid w-full gap-2 sm:flex sm:justify-end">
          <Button :label="t('Cancel')" severity="secondary" outlined autofocus class="min-h-11" @click="finishPurchaseSwitch(false)" />
          <Button :label="t('Change purchase order')" severity="danger" class="min-h-11" @click="finishPurchaseSwitch(true)" />
        </div>
      </template>
    </Dialog>
  </div>
</template>

<style scoped>
html:not(.app-dark) .reception-page-header {
  --p-button-outlined-secondary-color: var(--p-surface-600);
  --p-button-text-secondary-color: var(--p-surface-600);
}
</style>
