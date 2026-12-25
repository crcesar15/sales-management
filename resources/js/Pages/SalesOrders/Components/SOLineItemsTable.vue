<script setup lang="ts">
import { Button, ConfirmDialog, useConfirm, useToast } from "primevue";
import { computed, nextTick, onMounted, onUnmounted, shallowReactive, shallowRef, useId, useTemplateRef, watch } from "vue";
import { useI18n } from "vue-i18n";
import PosProductPicker from "@pages/Pos/Components/PosProductPicker.vue";
import ProductInfoPopover from "@pages/Pos/Components/ProductInfoPopover.vue";
import { useCurrencyFormatter } from "@composables/useCurrencyFormatter";
import type { PosAddItemOptions, PosProductInfo } from "@/Types/pos";
import type { SalesOrderLineItemForm, SaleVariantSearchScope } from "@/Types/sales-order-types";
import { commercialErrors, formatSaleAmount, linePreview, retainsLineDiscount, saleAmount, type CommercialLine } from "@/Utils/salesOrderTotals";
import SalesOrderCompactLineEditor, { type LineErrors, type LineField, type LineValues } from "./SalesOrderCompactLineEditor.vue";
import SalesOrderLineItemsWide, { type SalesLineRow } from "./SalesOrderLineItemsWide.vue";

export type LineItem = SalesOrderLineItemForm;

const props = defineProps<{
  modelValue: LineItem[];
  getRemainingBase?: (variantId: number) => number | null;
  getRemainingBaseExcludingLine?: (variantId: number, lineId: string) => number | null;
  storeId: number | null;
  salesOrderId?: number;
  precision: number;
  lineTotals?: string[];
  savedLines?: readonly CommercialLine[];
}>();

const emit = defineEmits<{
  (e: "update:modelValue", items: LineItem[]): void;
}>();

const { t } = useI18n();
const toast = useToast();
const confirm = useConfirm();
const { currencyCode } = useCurrencyFormatter();
const id = `sales-lines-${useId()}`;
const editorId = `${id}-editor`;
const productPickerVisible = shallowRef(false);
const barcodeMode = shallowRef(false);
const addProductsButton = useTemplateRef<{ $el: HTMLButtonElement }>("addProductsButton");
const saleSearchScope = computed<SaleVariantSearchScope | null>(() => {
  if (props.storeId === null) return null;
  return props.salesOrderId === undefined ? { store_id: props.storeId } : { sales_order_id: props.salesOrderId };
});
const items = computed({
  get: () => props.modelValue,
  set: (value: LineItem[]) => emit("update:modelValue", value),
});

function allocatedBase(variantId: number): number {
  return items.value.reduce((total, item) => item.product_variant_id === variantId
    ? total + item.quantity * (item.conversion_factor > 0 ? item.conversion_factor : 1)
    : total, 0);
}

function remainingBase(variantId: number): number | null {
  const live = props.getRemainingBase?.(variantId);
  if (live != null) return live;
  const snapshot = items.value.find((item) => item.product_variant_id === variantId && item.stock != null)?.stock;
  return snapshot == null ? null : snapshot - allocatedBase(variantId);
}

function remainingExcludingLine(variantId: number, lineId: string): number | null {
  const live = props.getRemainingBaseExcludingLine?.(variantId, lineId);
  if (live != null) return live;
  const snapshot = items.value.find((item) => item.product_variant_id === variantId && item.stock != null)?.stock;
  if (snapshot == null) return null;
  return snapshot - items.value.reduce((total, item) =>
    item.product_variant_id === variantId && item.id !== lineId
      ? total + item.quantity * (item.conversion_factor > 0 ? item.conversion_factor : 1)
      : total, 0);
}

function onPickerAdd(item: LineItem, options?: PosAddItemOptions): void {
  const existingIndex = items.value.findIndex((entry) =>
    entry.product_variant_id === item.product_variant_id && entry.sale_unit_id === item.sale_unit_id,
  );
  const snapshot = item.stock;
  const allocated = allocatedBase(item.product_variant_id);
  const remaining = remainingBase(item.product_variant_id) ?? (snapshot == null ? null : snapshot - allocated);
  const factor = item.conversion_factor > 0 ? item.conversion_factor : 1;
  if (remaining !== null && remaining < factor) {
    toast.add({ severity: "warn", summary: t("Stock limit reached"), detail: t("No more stock is available for this product"), life: 3000 });
    return;
  }

  if (existingIndex === -1) {
    items.value = [...items.value, item];
    finishAddition(options);
    return;
  }

  const updated = [...items.value];
  const existing = updated[existingIndex];
  const quantity = existing.quantity + 1;
  updated[existingIndex] = {
    ...existing,
    stock: existing.stock ?? item.stock,
    quantity,
  };
  const draft = drafts.get(existing.id);
  if (draft && parseQuantity(draft.values.quantity) === existing.quantity) {
    drafts.set(existing.id, { ...draft, values: { ...draft.values, quantity: String(quantity) } });
  }
  items.value = updated;
  finishAddition(options);
}

function finishAddition(options?: PosAddItemOptions): void {
  if (!options?.keepProductPickerOpen) updateProductPickerVisibility(false);
  toast.add({ severity: "success", summary: t("Added"), detail: t("Product added to the sale"), life: 2000 });
}

function updateProductPickerVisibility(visible: boolean): void {
  productPickerVisible.value = visible;
  if (!visible) void nextTick(() => addProductsButton.value?.$el.focus());
}

const lineFields: LineField[] = ["quantity", "price", "discount"];
// The order model only receives validated values; keep raw text here so a
// transient invalid edit can survive navigation and a change in presentation.
interface Draft { values: LineValues; checked: boolean }
const quantityLimit = 4_294_967_295; // sales_order_items.quantity is an unsigned integer.
const drafts = shallowReactive(new Map<string, Draft>());
const itemById = (lineId: string) => items.value.find((item) => item.id === lineId);
const valuesFor = (item: LineItem): LineValues => drafts.get(item.id)?.values ?? {
  quantity: String(item.quantity), price: item.unit_price, discount: item.line_discount ?? "0",
};

function maximumQuantity(item: LineItem): number | null {
  const remaining = remainingExcludingLine(item.product_variant_id, item.id);
  return remaining === null ? null : Math.max(0, Math.floor(remaining / (item.conversion_factor > 0 ? item.conversion_factor : 1)));
}

function parseQuantity(value: string): number | null {
  const quantity = Number(value);
  return /^\d+$/.test(value) && Number.isSafeInteger(quantity) && quantity > 0 ? quantity : null;
}

function inspectDraft(item: LineItem, values: LineValues) {
  const quantity = parseQuantity(values.quantity);
  const price = saleAmount(values.price);
  const discount = saleAmount(values.discount || "0");
  const maximum = maximumQuantity(item);
  const errors: LineErrors = {};
  if (quantity === null) errors.quantity = t("Enter a whole quantity greater than zero.");
  else if (quantity > quantityLimit) errors.quantity = t("Enter a quantity up to {maximum}.", { maximum: quantityLimit });
  else if (maximum !== null && quantity > maximum) errors.quantity = t("Quantity cannot exceed available stock");
  if (price === null) errors.price = t(commercialErrors.amount);
  if (discount === null) errors.discount = t(commercialErrors.amount);
  const pending: LineField[] = [];
  if (quantity === null || price === null || discount === null) return { errors, line: null, pending };

  if (quantity !== item.quantity) pending.push("quantity");
  if (!price.eq(item.unit_price)) pending.push("price");
  if (!discount.eq(item.line_discount ?? "0")) pending.push("discount");
  const line = {
    ...item, quantity,
    unit_price: price.eq(item.unit_price) ? item.unit_price : price.toFixed(),
    line_discount: discount.eq(item.line_discount ?? "0") ? item.line_discount : discount.toFixed(),
  };
  if (discount.decimalPlaces() > props.precision && pending.length) {
    const index = items.value.findIndex((entry) => entry.id === item.id);
    const updated = items.value.map((entry) => entry.id === item.id ? line : entry);
    if (!retainsLineDiscount(updated, index, props.savedLines ?? [])) {
      errors.discount = t(commercialErrors.fixedDiscount).replace(":precision", String(props.precision));
    }
  }
  if (linePreview(line, props.precision) === null) errors.discount = t(commercialErrors.lineDiscount);
  return { errors, line, pending };
}

function applyValues(item: LineItem, values: LineValues): LineField | undefined {
  const { errors, line, pending } = inspectDraft(item, values);
  const firstError = lineFields.find((field) => errors[field]);
  if (!firstError && line && pending.length) {
    items.value = items.value.map((entry) => entry.id === item.id ? line : entry);
  }
  return firstError;
}

const infoPopover = useTemplateRef<InstanceType<typeof ProductInfoPopover>>("infoPopover");
const infoId = shallowRef<string>();
const infoData = computed<PosProductInfo | null>(() => {
  const item = infoId.value ? itemById(infoId.value) : undefined;
  return item ? {
    product_name: item.product_name, brand_name: item.brand_name, unit_price: item.unit_price,
    location_code: item.location_code ?? null, base_unit_name: item.base_unit_name ?? null,
    sale_unit_name: item.sale_unit?.name ?? null, conversion_factor: item.conversion_factor,
  } : null;
});

function showDetails(event: Event, lineId: string) {
  infoId.value = lineId;
  infoPopover.value?.toggle(event);
}

const compact = shallowRef(true);
const widthMarker = useTemplateRef<HTMLElement>("widthMarker");
const pencilId = (lineId: string) => `${id}-open-${lineId}`;
const wideId = (lineId: string, control: LineField | "remove") => `${id}-wide-${lineId}-${control}`;
const editor = shallowRef<{ lineId: string; openerId: string }>();
const editorVisible = shallowRef(false);
const editorIndex = computed(() => items.value.findIndex((item) => item.id === editor.value?.lineId));
const rows = computed<(SalesLineRow & { hasIssue: boolean })[]>(() => items.value.map((item, index) => {
  const draft = drafts.get(item.id);
  const values = valuesFor(item);
  const errors = draft ? submissionIssues(item, values) : {};
  return {
    item,
    description: [item.variant_identity || item.variant_label, item.sale_unit?.name ?? item.base_unit_name ?? t("Unit")]
      .filter((value, index, labels) => value && labels.indexOf(value) === index).join(" · "),
    maximum: maximumQuantity(item),
    values,
    errors: draft?.checked ? errors : {},
    hasIssue: lineFields.some((field) => errors[field]),
    total: props.lineTotals?.[index] ?? linePreview(item, props.precision),
  };
}));
const editorRow = computed(() => rows.value[editorIndex.value]);
const editorStatus = computed(() => editorRow.value ? inspectDraft(editorRow.value.item, editorRow.value.values) : undefined);
const editorTotal = computed(() => {
  const status = editorStatus.value;
  if (!status?.line || lineFields.some((field) => status.errors[field])) return null;
  return status.pending.length ? linePreview(status.line, props.precision) : editorRow.value?.total ?? null;
});
const money = (amount: string | null) => formatSaleAmount(amount, currencyCode, props.precision);

type Selection = Pick<HTMLInputElement, "selectionStart" | "selectionEnd" | "selectionDirection">;
interface EditorFocus { field: LineField | "close"; selection?: Selection }
let pendingFocus: EditorFocus = { field: "close" };
let afterEditor: (() => void) | undefined;
let continuation: { lineId: string; openerId: string } | undefined;
let widthObserver: ResizeObserver | undefined;

function textSelection(input: HTMLInputElement): Selection {
  return { selectionStart: input.selectionStart, selectionEnd: input.selectionEnd, selectionDirection: input.selectionDirection };
}

function focusElement(targetId: string, selection?: Selection, fallback?: HTMLElement) {
  const target = document.getElementById(targetId) ?? fallback;
  target?.focus();
  if (target instanceof HTMLInputElement && selection?.selectionStart != null && selection.selectionEnd != null) {
    target.setSelectionRange(selection.selectionStart, selection.selectionEnd, selection.selectionDirection ?? undefined);
  }
}

function focusRow(lineId: string, control: LineField | "remove" = "quantity") {
  focusElement(compact.value ? pencilId(lineId) : wideId(lineId, control), undefined, addProductsButton.value?.$el);
}

function focusEditor() {
  if (editorVisible.value) focusElement(`${editorId}-${pendingFocus.field}`, pendingFocus.selection);
}

function openEditor(lineId: string, focus: EditorFocus = { field: "close" }, openerId = lineId) {
  if (!itemById(lineId)) return;
  if (drafts.has(lineId)) checkDraft(lineId);
  pendingFocus = focus;
  const alreadyOpen = editorVisible.value;
  editor.value = { lineId, openerId };
  editorVisible.value = true;
  if (alreadyOpen) void nextTick(focusEditor);
}

function closeEditor(onClosed?: () => void) {
  const openerId = editor.value?.openerId;
  afterEditor = onClosed ?? (() => { if (openerId) focusRow(openerId); });
  editorVisible.value = false;
}

function finishEditor() {
  const onClosed = afterEditor;
  afterEditor = undefined;
  editor.value = undefined;
  onClosed?.();
}

function dismissEditor() {
  continuation = undefined;
  closeEditor();
}

function setValue(lineId: string, field: LineField, value: string) {
  const item = itemById(lineId);
  if (!item) return;
  const values = { ...valuesFor(item), [field]: value };
  drafts.set(lineId, { values, checked: drafts.get(lineId)?.checked ?? false });
  applyValues(item, values);
}

function checkDraft(lineId: string) {
  const item = itemById(lineId);
  if (!item) return;
  const draft = drafts.get(lineId);
  if (draft?.checked) return;
  const values = valuesFor(item);
  if (draft || Object.keys(submissionIssues(item, values)).length) drafts.set(lineId, { values, checked: true });
}

function stepQuantity(lineId: string, delta: number) {
  const item = itemById(lineId);
  if (!item) return;
  const maximum = maximumQuantity(item);
  if (maximum === 0) {
    toast.add({ severity: "warn", summary: t("Stock limit reached"), detail: t("No more stock is available for this product"), life: 4000 });
    return;
  }
  const current = parseQuantity(valuesFor(item).quantity) ?? item.quantity;
  const limit = Math.min(maximum ?? quantityLimit, quantityLimit);
  setValue(lineId, "quantity", String(Math.min(Math.max(current + delta, 1), limit)));
  checkDraft(lineId);
}

function changeEditorValue(field: LineField, value: string) {
  const session = editor.value;
  if (session) setValue(session.lineId, field, value);
}

function stepEditor(delta: number) {
  const session = editor.value;
  if (session) stepQuantity(session.lineId, delta);
}

function checkEditor() {
  if (editor.value) checkDraft(editor.value.lineId);
}

function moveEditor(offset: number) {
  const next = items.value[editorIndex.value + offset];
  const session = editor.value;
  if (next && session) openEditor(next.id, { field: "close" }, session.openerId);
  else dismissEditor();
}

function focusInvalidField(lineId: string, field: LineField) {
  if (compact.value) openEditor(lineId, { field }, editor.value?.openerId ?? lineId);
  else void nextTick(() => focusRow(lineId, field));
}

function applyLine(lineId: string): boolean {
  const item = itemById(lineId);
  if (!item) return false;
  const firstError = applyValues(item, valuesFor(item));
  if (firstError) {
    checkDraft(lineId);
    focusInvalidField(lineId, firstError);
    return false;
  }
  drafts.delete(lineId);
  return true;
}

function applyEditor() {
  if (editor.value && applyLine(editor.value.lineId)) moveEditor(1);
}

function submissionIssues(item: LineItem, values: LineValues): LineErrors {
  const { errors, pending } = inspectDraft(item, values);
  // Another line can free up stock after an edit was rejected. Require an
  // explicit line Apply in that case instead of silently saving the old value.
  if (!lineFields.some((field) => errors[field])) {
    for (const field of pending) errors[field] = t("Review the unapplied changes for this product.");
  }
  return errors;
}

function validateLineDrafts(): boolean {
  let first: { lineId: string; field: LineField } | undefined;
  let count = 0;
  for (const item of items.value) {
    const errors = submissionIssues(item, valuesFor(item));
    const fields = lineFields.filter((field) => errors[field]);
    if (!fields.length) continue;
    checkDraft(item.id);
    first ??= { lineId: item.id, field: fields[0] };
    count += fields.length;
  }
  if (!first) return true;
  toast.add({ severity: "warn", summary: t("Cannot save"), detail: t("{count} fields need attention", count), life: 3000 });
  focusInvalidField(first.lineId, first.field);
  return false;
}

function hasUnresolvedLineDraft(model: readonly LineItem[]): boolean {
  // Read against the page's current model, even if a scope reset has not unmounted this editor yet.
  return model.some((item) => {
    const raw = drafts.get(item.id)?.values;
    if (!raw) return false;
    const discount = item.line_discount ?? "0";

    return (raw.quantity !== String(item.quantity) && parseQuantity(raw.quantity) !== item.quantity) ||
      (raw.price !== item.unit_price && saleAmount(raw.price)?.eq(item.unit_price) !== true) ||
      (raw.discount !== discount && saleAmount(raw.discount || "0")?.eq(discount) !== true);
  });
}

defineExpose({ validateLineDrafts, hasUnresolvedLineDraft });

function confirmRemove(lineId: string) {
  const item = itemById(lineId);
  if (!item) return;
  const index = items.value.indexOf(item);
  const cancel = () => void nextTick(() => focusRow(lineId, "remove"));
  confirm.require({
    message: t("Remove {product} from this sale?", { product: item.product_name }),
    header: t("Confirm"),
    icon: "fa fa-exclamation-triangle",
    rejectLabel: t("Cancel"),
    acceptLabel: t("Remove"),
    acceptProps: { severity: "danger" },
    rejectProps: { severity: "secondary" },
    defaultFocus: "reject",
    accept: () => {
      items.value = items.value.filter((entry) => entry.id !== lineId);
      void nextTick(() => focusRow(items.value[Math.min(index, items.value.length - 1)]?.id ?? lineId));
    },
    reject: cancel,
    onHide: cancel,
  });
}

function removeFromEditor() {
  const session = editor.value;
  if (!session) return;
  closeEditor(() => {
    focusRow(session.lineId);
    confirmRemove(session.lineId);
  });
}

// Let the query measure the actual content box and rem length. Only switch DOM
// after sampling focus, so a container change is not an edit or a blur commit.
function syncLayout() {
  const nextCompact = !widthMarker.value?.offsetWidth;
  if (compact.value === nextCompact) return;
  const active = document.activeElement;
  const activeLineId = active?.closest<HTMLElement>("[data-line-id]")?.dataset.lineId;
  const input = active instanceof HTMLInputElement ? active : undefined;
  const field = lineFields.find((name) => name === input?.dataset.lineField);
  const selection = field && input ? textSelection(input) : undefined;
  const session = editorVisible.value ? editor.value : undefined;
  compact.value = nextCompact;
  if (nextCompact) {
    infoId.value = undefined;
    if (activeLineId && field) {
      const openerId = continuation?.lineId === activeLineId ? continuation.openerId : activeLineId;
      openEditor(activeLineId, { field, selection }, openerId);
    } else if (activeLineId) void nextTick(() => focusRow(activeLineId));
    return;
  }
  if (session) {
    const target = field ?? "quantity";
    continuation = { lineId: session.lineId, openerId: session.openerId };
    closeEditor(() => {
      if (compact.value) openEditor(session.lineId, { field: target, selection }, session.openerId);
      else focusElement(wideId(session.lineId, target), selection, addProductsButton.value?.$el);
    });
  } else if (activeLineId) void nextTick(() => focusRow(activeLineId));
}

onMounted(() => {
  syncLayout();
  if (!widthMarker.value) return;
  widthObserver = new ResizeObserver(syncLayout);
  widthObserver.observe(widthMarker.value);
});
onUnmounted(() => widthObserver?.disconnect());
watch(() => items.value.map((item) => item.id), (ids) => {
  for (const lineId of drafts.keys()) if (!ids.includes(lineId)) drafts.delete(lineId);
  if (editor.value && !ids.includes(editor.value.lineId)) {
    editorVisible.value = false;
    editor.value = undefined;
    afterEditor = undefined;
    continuation = undefined;
  }
});
</script>

<template>
  <div class="min-w-0">
    <ConfirmDialog />
    <div class="mb-3 flex flex-wrap items-center justify-between gap-3">
      <h3 class="m-0 text-xl font-semibold">{{ t("Products") }}</h3>
      <Button
        ref="addProductsButton"
        type="button"
        :label="t('Add products')"
        icon="fa fa-cart-plus"
        class="min-h-11 shrink-0"
        :disabled="storeId == null"
        @click="productPickerVisible = true"
      />
    </div>
    <PosProductPicker
      :visible="productPickerVisible"
      v-model:barcode-mode="barcodeMode"
      input-id="so-product-search"
      :toast-group="null"
      :cart-items="items"
      :store-id="storeId"
      :sale-search-scope="saleSearchScope"
      :get-remaining-base="remainingBase"
      @update:visible="updateProductPickerVisibility"
      @add="onPickerAdd"
    />
    <section class="sales-line-space relative min-w-0" :aria-label="t('Current sale')">
      <span ref="widthMarker" class="sales-line-width-marker" aria-hidden="true" />
      <div v-if="!rows.length" class="grid min-h-44 content-center justify-items-center gap-2 px-4 text-center text-surface-600 dark:text-surface-300">
        <i class="fa fa-cart-shopping text-2xl" aria-hidden="true" />
        <p class="m-0 font-semibold">{{ t('No items added yet') }}</p>
        <small>{{ t('Use Add products to add products') }}</small>
      </div>
      <ul v-else-if="compact" role="list" class="m-0 list-none divide-y divide-surface-200 border-y border-surface-200 p-0 dark:divide-surface-700">
        <li v-for="row in rows" :key="row.item.id" :data-line-id="row.item.id" class="grid grid-cols-[minmax(0,1fr)_auto] items-start gap-2 py-3">
          <div :id="`${pencilId(row.item.id)}-facts`" class="grid min-w-0 gap-1">
            <strong class="wrap-anywhere">{{ row.item.product_name }}</strong>
            <small v-if="row.description" class="wrap-anywhere text-surface-600 dark:text-surface-300">{{ row.description }}</small>
            <div class="flex flex-wrap items-baseline gap-x-3 gap-y-1 text-sm wrap-anywhere tabular-nums">
              <span class="text-surface-600 dark:text-surface-300">{{ t('Qty. {quantity}', { quantity: row.item.quantity }) }}</span>
              <i18n-t keypath="{price} per unit" tag="span" class="text-surface-600 dark:text-surface-300">
                <template #price><span>{{ money(row.item.unit_price) }}</span></template>
              </i18n-t>
              <span>{{ t('Line total') }} <strong>{{ money(row.total) }}</strong></span>
            </div>
            <small v-if="row.hasIssue" class="text-red-700 dark:text-red-300">{{ t('Review the unapplied changes for this product.') }}</small>
          </div>
          <Button
            :id="pencilId(row.item.id)" v-tooltip.top="t('Edit {product}', { product: row.item.product_name })"
            type="button" icon="fa fa-pen" severity="secondary" text rounded class="size-11 min-h-11 min-w-11"
            :aria-label="t('Edit {product}', { product: row.item.product_name })" :aria-describedby="`${pencilId(row.item.id)}-facts`" aria-haspopup="dialog"
            @click="openEditor(row.item.id)"
          />
        </li>
      </ul>
      <SalesOrderLineItemsWide
        v-else :id="id" :rows="rows" :precision="precision" :currency="currencyCode"
        @change="setValue" @check="checkDraft" @apply="applyLine" @step="stepQuantity"
        @details="showDetails" @remove="confirmRemove"
      />
      <ProductInfoPopover ref="infoPopover" :info="infoData" />
      <SalesOrderCompactLineEditor
        v-if="editorRow"
        :id="editorId" :visible="editorVisible" :item="editorRow.item" :index="editorIndex" :count="items.length"
        :description="editorRow.description" :maximum="editorRow.maximum"
        :values="editorRow.values" :errors="editorRow.errors" :total="editorTotal" :precision="precision" :currency="currencyCode"
        @change="changeEditorValue" @step="stepEditor" @check="checkEditor"
        @previous="moveEditor(-1)" @apply="applyEditor" @dismiss="dismissEditor" @remove="removeFromEditor"
        @ready="focusEditor" @hidden="finishEditor"
      />
    </section>
  </div>
</template>

<style scoped>
.sales-line-space { container: sales-lines / inline-size; }
.sales-line-width-marker { position: absolute; width: 0; height: 1px; pointer-events: none; }
@container sales-lines (min-width: 46rem) {
  .sales-line-width-marker { width: 1px; }
}
</style>
