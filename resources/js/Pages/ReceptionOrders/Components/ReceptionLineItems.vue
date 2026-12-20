<script setup lang="ts">
import { Button, Dialog, Message, Tag } from "primevue";
import { computed, nextTick, ref, useTemplateRef } from "vue";
import ReceptionMobileProducts from "./ReceptionMobileProducts.vue";
import { useI18n } from "vue-i18n";
import ReceptionProductField from "./ReceptionProductField.vue";
import {
  allocation, baseUnit, conversion, lotAnchor, lotFieldAnchor, newLot, productAnchor, productIssues,
  purchaseUnit, receivedAnchor, remainderText, type DraftLot, type DraftProduct, type ProductIssue,
} from "./receptionProducts";

const { serverErrors, showValidation, disabled, countLabel, phone = false } = defineProps<{
  serverErrors: Record<string, string>;
  showValidation: boolean;
  disabled: boolean;
  countLabel?: string;
  phone?: boolean;
}>();
const emit = defineEmits<{ edit: [item: DraftProduct, changed: string[]] }>();
const items = defineModel<DraftProduct[]>({ required: true });
const { t } = useI18n();
const mobileEditor = useTemplateRef<InstanceType<typeof ReceptionMobileProducts>>("mobileEditor");
const expanded = ref(new Set(items.value.filter((item) => item.split).map((item) => item.id)));
const blockedSplit = ref(new Set<string>());
const deleteTarget = ref<{ item: DraftProduct; lot: DraftLot; number: number } | null>(null);
let deleteFocus = "";

const rows = computed(() => items.value.map((item) => {
  const isOpen = !item.omitted && (phone ? item.split : expanded.value.has(item.id));
  const action = t(!item.split ? "Split into lots" : isOpen ? "Hide lots" : "Show lots");
  const issues = productIssues(item, t);
  const { expected, allocated, remainder } = item.split ? allocation(item) : { expected: null, allocated: null, remainder: null };
  return {
    item, isOpen, action, factor: conversion(item), unit: purchaseUnit(item),
    complete: item.split && issues.length === 0 && !item.batches.some((lot) => Object.keys(serverErrors).some((field) => field.startsWith(lotAnchor(lot)))) && !serverErrors[productAnchor(item)],
    issues: Object.fromEntries(issues.map((issue) => [issue.field, issue])),
    issueFields: phone && !item.omitted ? [...issues.map(({ field }) => field), ...Object.keys(serverErrors).filter((field) => matchesProduct(item, field))] : [],
    allocationCount: t("{allocated} of {expected} {unit} assigned", { allocated: allocated ?? "—", expected: expected ?? "—", unit: baseUnit(item, t) }),
    balance: remainder === null ? t("Complete quantities to check allocation") : remainder === 0 ? t("Quantities match") : remainderText(item, remainder, t),
    imbalance: remainder !== null && remainder !== 0,
  };
}));

function matchesProduct(item: DraftProduct, field: string) {
  return field === productAnchor(item) || field === receivedAnchor(item) ||
    item.batches.some((lot) => field === lotAnchor(lot) || field.startsWith(`${lotAnchor(lot)}-`));
}

function editorRows(activeId?: string) {
  return phone ? rows.value.filter(({ item }) => item.id === activeId) : rows.value;
}

function update(item: DraftProduct, updates: Partial<DraftProduct>, changed: string[] = []) {
  items.value = items.value.map((current) => current.id === item.id ? { ...current, ...updates } : current);
  emit("edit", item, changed);
}

function updateLot(item: DraftProduct, lot: DraftLot, updates: Partial<DraftLot>, field: Parameters<typeof lotFieldAnchor>[1]) {
  update(item, { batches: item.batches.map((current) => current.id === lot.id ? { ...current, ...updates } : current) }, [lotFieldAnchor(lot, field)]);
}

function focus(id: string) {
  nextTick(() => document.getElementById(id)?.focus());
}

function disclose(item: DraftProduct) {
  if (!item.split) {
    const lot = item.batches[0];
    const expiry = lotFieldAnchor(lot, "expiry_date");
    if (lot.invalidExpiry) {
      blockedSplit.value.add(expiry);
      focus(expiry);
      return;
    }
    const first = { ...lot, purchase_unit_quantity: item.received };
    update(item, { split: true, batches: [first, newLot()] });
    expanded.value.add(item.id);
    focus(lotFieldAnchor(first, "purchase_unit_quantity"));
  } else if (expanded.value.has(item.id)) {
    expanded.value.delete(item.id);
  } else {
    expanded.value.add(item.id);
  }
}

function updateExpiry(item: DraftProduct, lot: DraftLot, value: string, badInput: boolean) {
  if (!badInput) blockedSplit.value.delete(lotFieldAnchor(lot, "expiry_date"));
  updateLot(item, lot, { expiry_date: value, invalidExpiry: badInput }, "expiry_date");
}

function addLot(item: DraftProduct) {
  const lot = newLot();
  update(item, { batches: [...item.batches, lot] });
  focus(lotFieldAnchor(lot, "purchase_unit_quantity"));
}

function askToRemove(item: DraftProduct, lot: DraftLot, number: number) {
  deleteFocus = `remove-${lot.id}`;
  deleteTarget.value = { item, lot, number };
}

function removeLot() {
  if (!deleteTarget.value) return;
  const { item, lot } = deleteTarget.value;
  const batches = item.batches.filter((current) => current.id !== lot.id);
  // Return to the single-lot row only when that keeps the remaining allocation intact.
  const [first] = batches;
  const split = batches.length > 1 || first.invalidExpiry || !first.purchase_unit_quantity || !item.received ||
    Number(first.purchase_unit_quantity) !== Number(item.received) || first.loose_unit_quantity === "" || Number(first.loose_unit_quantity) !== 0;
  update(item, { batches, split }, Object.keys(serverErrors).filter((field) => field.startsWith(lotAnchor(lot))));
  if (!split) expanded.value.delete(item.id);
  deleteFocus = `${split ? "add" : "split"}-${item.id}`;
  deleteTarget.value = null;
}

function lotLabel(index: number) {
  return t("Lot {number}", { number: index + 1 });
}

function fieldIssue(row: typeof rows.value[number], field: string, checked: boolean): ProductIssue | undefined {
  if (blockedSplit.value.has(field)) return { field, message: t("Finish or clear the expiration date before splitting into lots.") };
  if (serverErrors[field]) return { field, message: serverErrors[field] };
  return showValidation || checked ? row.issues[field] : undefined;
}

function reveal(fields: string[]) {
  for (const item of items.value) {
    if (!item.omitted && item.split && fields.some((field) => item.batches.some((lot) => field.startsWith(lotAnchor(lot))) ||
      (field === productAnchor(item) && allocation(item).remainder !== 0))) expanded.value.add(item.id);
  }
}

function focusPhoneIssue(fields: string[]): boolean {
  if (!phone || !mobileEditor.value) return false;
  const first = rows.value.find(({ item }) => !item.omitted && fields.some((field) => matchesProduct(item, field)));
  if (!first) return false;
  mobileEditor.value.open(first.item.id, fields.filter((field) => matchesProduct(first.item, field)));
  return true;
}

defineExpose({ reveal, focusPhoneIssue });
</script>

<template>
  <div class="products-workspace">
    <ReceptionMobileProducts ref="mobileEditor" v-slot="{ activeId, checked, close }" :phone="phone" :disabled="disabled" :rows="rows">
      <div v-if="!phone" class="mb-3 flex flex-wrap items-baseline justify-between gap-x-4 gap-y-1 text-sm text-surface-600 dark:text-surface-300">
        <p>{{ t("Lot codes are optional.") }} <span v-if="items.some((item) => item.has_expiration)">{{ t("Expiration dates are required where applicable.") }}</span></p>
        <p v-if="countLabel" role="status">{{ countLabel }}</p>
      </div>
      <table class="products-table w-full text-left" :class="{ 'phone-product-table': phone }" role="table" :aria-labelledby="phone ? undefined : 'reception-products-title'" :aria-label="phone ? t('Product') : undefined">
        <thead v-if="!phone" class="bg-surface-50 text-sm text-surface-600 dark:bg-surface-800 dark:text-surface-300" role="rowgroup">
          <tr role="row">
            <th scope="col" role="columnheader">{{ t("Product") }}</th>
            <th scope="col" role="columnheader" class="text-right">{{ t("Available") }}</th>
            <th scope="col" role="columnheader" class="text-right">{{ t("Received") }}</th>
            <th scope="col" role="columnheader">{{ t("Batch") }}</th>
            <th scope="col" role="columnheader">{{ t("Expiry") }}</th>
            <th scope="col" role="columnheader" class="text-center">{{ t("Actions") }}</th>
          </tr>
        </thead>
        <tbody v-for="row in editorRows(activeId)" :key="row.item.id" role="rowgroup">
          <tr class="product-row" :class="{ 'quiet-row': row.isOpen || row.item.omitted }" role="row">
            <th
              :id="productAnchor(row.item)" scope="row" role="rowheader" tabindex="-1"
              :aria-describedby="row.item.omitted ? undefined : serverErrors[productAnchor(row.item)] ? `${productAnchor(row.item)}-error` : (showValidation || checked) && row.imbalance ? `${productAnchor(row.item)}-balance` : undefined"
            >
              <span class="track-primary font-semibold" :class="{ 'sr-only': phone }">{{ row.item.product_name }}</span>
              <p
                v-if="row.item.sku || (row.item.variant_label && row.item.variant_label !== row.item.product_name)"
                class="track-secondary text-sm font-normal text-surface-600 dark:text-surface-300"
              >{{ row.item.sku || row.item.variant_label }}</p>
              <div class="track-detail text-sm font-normal text-surface-600 dark:text-surface-300">
                <p v-if="row.item.sku && row.item.variant_label && row.item.variant_label !== row.item.product_name && row.item.variant_label !== row.item.sku">{{ row.item.variant_label }}</p>
                <p v-if="row.item.brand_name">{{ row.item.brand_name }}</p>
                <p v-if="!row.item.omitted && row.factor > 1">1 {{ row.unit }} = {{ row.factor }} {{ baseUnit(row.item, t) }}</p>
                <Message
                  v-if="!row.item.omitted && serverErrors[productAnchor(row.item)]" severity="error" size="small" icon="fa fa-circle-exclamation"
                  :pt="{ root: { id: `${productAnchor(row.item)}-error` }, icon: { 'aria-hidden': 'true' } }"
                >{{ serverErrors[productAnchor(row.item)] }}</Message>
              </div>
            </th>
            <td class="availability tabular-nums" role="cell">
              <span class="mobile-label text-sm font-medium">{{ t("Available") }}</span>
              <div class="available-quantity flex flex-wrap items-baseline gap-x-1 tabular-nums">
                <strong class="track-primary font-semibold">{{ row.item.available_quantity }}</strong>
                <span class="track-secondary text-sm text-surface-600 dark:text-surface-300">{{ row.unit }}</span>
              </div>
            </td>
            <td v-show="!row.item.omitted" role="cell">
              <ReceptionProductField
                :id="receivedAnchor(row.item)" :label="t('Received')" :name="`${t('Received')} · ${row.item.product_name} (${row.unit})`" :value="row.item.received" type="number" :min="1"
                :max="Math.floor(row.item.available_quantity)" required :compact="!phone" :disabled="disabled" :issue="fieldIssue(row, receivedAnchor(row.item), checked)"
                @input="(value) => update(row.item, { received: value }, [receivedAnchor(row.item)])"
              />
              <p class="track-secondary text-right text-sm text-surface-600 dark:text-surface-300">{{ row.unit }}</p>
            </td>
            <td v-show="!row.item.omitted" role="cell">
              <ReceptionProductField
                v-if="!row.item.split"
                :id="lotFieldAnchor(row.item.batches[0], 'batch_identifier')" :label="t('Batch Identifier')" :value="row.item.batches[0].batch_identifier"
                :placeholder="t('Optional')" :compact="!phone" :disabled="disabled" :issue="fieldIssue(row, lotFieldAnchor(row.item.batches[0], 'batch_identifier'), checked)" :error-context="row.item.product_name"
                @input="(value) => updateLot(row.item, row.item.batches[0], { batch_identifier: value }, 'batch_identifier')"
              />
              <p v-else class="track-primary text-sm font-medium">{{ t('Lot count', row.item.batches.length) }}</p>
            </td>
            <td v-show="!row.item.omitted" role="cell">
              <ReceptionProductField
                v-if="!row.item.split"
                :id="lotFieldAnchor(row.item.batches[0], 'expiry_date')" :label="t('Expiry Date')" :value="row.item.batches[0].expiry_date"
                type="date" :required="row.item.has_expiration" :compact="!phone" :inactive="row.item.omitted" :incomplete="row.item.batches[0].invalidExpiry"
                :disabled="disabled" :issue="fieldIssue(row, lotFieldAnchor(row.item.batches[0], 'expiry_date'), checked)" :error-context="row.item.product_name"
                @input="(value, badInput) => updateExpiry(row.item, row.item.batches[0], value, badInput)"
              />
              <Tag v-else :value="t(row.complete ? 'Allocation complete' : 'Allocation incomplete')" :severity="row.complete ? 'success' : 'warn'" class="track-primary justify-self-start text-left" />
            </td>
            <td v-if="row.item.omitted" colspan="3" role="cell" class="omitted-cell">
              <Tag :value="t('Omitted from this reception')" severity="secondary" class="track-primary" />
            </td>
            <td class="action-cell" role="cell">
              <div class="track-primary product-actions flex flex-wrap items-center gap-x-2 gap-y-1">
                <Button
                  v-if="!row.item.omitted && (!phone || !row.item.split)" :id="`split-${row.item.id}`" type="button" text :rounded="!phone" class="min-h-11 min-w-11"
                  :label="phone ? row.action : undefined"
                  v-tooltip.top="row.action" :aria-label="`${row.action} · ${row.item.product_name}`" :aria-expanded="row.isOpen"
                  :aria-controls="row.item.split ? `distribution-${row.item.id}` : undefined" :disabled="disabled"
                  :icon="!row.item.split ? 'fa fa-code-branch' : row.isOpen ? 'fa fa-angle-up' : 'fa fa-angle-down'" @click="disclose(row.item)"
                />
                <Button
                  type="button" text :rounded="!phone" class="min-h-11 min-w-11" v-tooltip.top="phone ? undefined : t(row.item.omitted ? 'Restore' : 'Omit')"
                  :label="phone ? t(row.item.omitted ? 'Restore product' : 'Omit product') : undefined"
                  :icon="row.item.omitted ? 'fa fa-rotate-left' : 'fa fa-circle-minus'"
                  :aria-label="phone ? t(row.item.omitted ? 'Restore product' : 'Omit product') : `${t(row.item.omitted ? 'Restore' : 'Omit')} · ${row.item.product_name}`" :disabled="disabled"
                  @click="update(row.item, { omitted: !row.item.omitted }); if (phone) close()"
                />
              </div>
            </td>
          </tr>
          <tr v-if="row.item.split" v-show="row.isOpen" class="allocation-row quiet-row" role="row">
            <td colspan="6" role="cell">
              <section :id="`distribution-${row.item.id}`" :aria-label="`${t('Lot allocation')} · ${row.item.product_name}`">
                <div class="flex flex-wrap items-baseline justify-between gap-x-4 gap-y-1">
                  <h3 class="text-base font-semibold">{{ t("Lot allocation") }}</h3>
                  <p role="status" class="text-sm tabular-nums text-surface-600 dark:text-surface-300">
                    {{ row.allocationCount }}<template v-if="!(showValidation || checked) || !row.imbalance"> · <span :class="{ 'font-semibold text-red-700 dark:text-red-300': row.imbalance }">{{ row.balance }}</span></template>
                  </p>
                </div>
                <Message
                  v-if="(showValidation || checked) && row.imbalance" severity="error" size="small" icon="fa fa-circle-exclamation"
                  :pt="{ root: { id: `${productAnchor(row.item)}-balance`, class: 'mt-2' }, icon: { 'aria-hidden': 'true' } }"
                >{{ row.balance }}</Message>
                <ol class="mt-2">
                  <li v-for="(lot, index) in row.item.batches" :id="lotAnchor(lot)" :key="lot.id" tabindex="-1" :aria-describedby="serverErrors[lotAnchor(lot)] ? `${lotAnchor(lot)}-error` : undefined" class="lot-fields" :class="{ 'with-loose': row.factor > 1 }">
                    <div class="lot-name text-sm font-semibold">{{ lotLabel(index) }}</div>
                    <Message
                      v-if="serverErrors[lotAnchor(lot)]" severity="error" size="small" icon="fa fa-circle-exclamation"
                      :pt="{ root: { id: `${lotAnchor(lot)}-error`, class: 'col-span-full' }, icon: { 'aria-hidden': 'true' } }"
                    >{{ serverErrors[lotAnchor(lot)] }}</Message>
                    <ReceptionProductField
                      :id="lotFieldAnchor(lot, 'purchase_unit_quantity')" :label="row.unit" :value="lot.purchase_unit_quantity"
                      type="number" :min="0" :max="Math.floor(row.item.available_quantity)" required :disabled="disabled" :issue="fieldIssue(row, lotFieldAnchor(lot, 'purchase_unit_quantity'), checked)" class="lot-field" :error-context="`${lotLabel(index)} · ${row.item.product_name}`"
                      @input="(value) => updateLot(row.item, lot, { purchase_unit_quantity: value }, 'purchase_unit_quantity')"
                    />
                    <ReceptionProductField
                      v-if="row.factor > 1" :id="lotFieldAnchor(lot, 'loose_unit_quantity')" :label="`${t('Loose Units')} (${baseUnit(row.item, t)})`"
                      :value="lot.loose_unit_quantity" type="number" :min="0" :max="row.factor - 1" required :disabled="disabled" :issue="fieldIssue(row, lotFieldAnchor(lot, 'loose_unit_quantity'), checked)" class="lot-field" :error-context="`${lotLabel(index)} · ${row.item.product_name}`"
                      @input="(value) => updateLot(row.item, lot, { loose_unit_quantity: value }, 'loose_unit_quantity')"
                    />
                    <ReceptionProductField
                      :id="lotFieldAnchor(lot, 'batch_identifier')" :label="t('Batch Identifier')" :value="lot.batch_identifier"
                      :placeholder="t('Optional')" :disabled="disabled" :issue="fieldIssue(row, lotFieldAnchor(lot, 'batch_identifier'), checked)" class="lot-field" :error-context="`${lotLabel(index)} · ${row.item.product_name}`"
                      @input="(value) => updateLot(row.item, lot, { batch_identifier: value }, 'batch_identifier')"
                    />
                    <ReceptionProductField
                      :id="lotFieldAnchor(lot, 'expiry_date')" :label="t('Expiry Date')" :value="lot.expiry_date" type="date"
                      :required="row.item.has_expiration" :incomplete="lot.invalidExpiry" :disabled="disabled" :issue="fieldIssue(row, lotFieldAnchor(lot, 'expiry_date'), checked)" class="lot-field" :error-context="`${lotLabel(index)} · ${row.item.product_name}`"
                      @input="(value, badInput) => updateExpiry(row.item, lot, value, badInput)"
                    />
                    <Button
                      v-if="row.item.batches.length > 1" :id="`remove-${lot.id}`" type="button" v-tooltip.top="t('Delete batch')"
                      :aria-label="`${t('Delete batch')} ${index + 1} · ${row.item.product_name}`" icon="fa fa-trash-can" text rounded severity="danger"
                      class="lot-remove min-h-11 min-w-11 justify-self-start" :disabled="disabled" @click="askToRemove(row.item, lot, index + 1)"
                    />
                  </li>
                </ol>
                <div class="lot-add">
                  <Button :id="`add-${row.item.id}`" type="button" :label="t('Add another lot')" icon="fa fa-plus" text class="min-h-11" :disabled="disabled" @click="addLot(row.item)" />
                </div>
              </section>
            </td>
          </tr>
        </tbody>
      </table>
    </ReceptionMobileProducts>
    <Dialog
      :visible="!!deleteTarget" modal :closable="false" :draggable="false" :header="t('Delete batch')"
      class="w-[min(28rem,calc(100vw-2rem))]" aria-describedby="create-delete-lot-description" @update:visible="deleteTarget = null" @after-hide="focus(deleteFocus)"
    >
      <p v-if="deleteTarget" id="create-delete-lot-description" class="wrap-anywhere">
        {{ t("Deleting lot {lot} for {product} removes its quantities from this reception draft.", {
          lot: deleteTarget.lot.batch_identifier || deleteTarget.number, product: deleteTarget.item.product_name,
        }) }}
      </p>
      <template #footer>
        <div class="grid w-full gap-2 sm:flex sm:justify-end">
          <Button type="button" :label="t('Cancel')" severity="secondary" outlined autofocus class="min-h-11" @click="deleteTarget = null" />
          <Button type="button" :label="t('Delete batch')" severity="danger" class="min-h-11" @click="removeLot" />
        </div>
      </template>
    </Dialog>
  </div>
</template>

<style scoped>
.products-workspace { container: reception-products / inline-size; }
.products-table, .products-table tbody, .allocation-row, .allocation-row > td { display: block; }
.products-table :is(th, td) { min-width: 0; overflow-wrap: anywhere; }
.allocation-row > td { padding: .75rem .5rem; }
.quiet-row { background: var(--p-content-hover-background); }
.lot-remove:not(:hover, :focus-visible, :active) { color: var(--p-text-muted-color); }
.phone-product-table .product-row { display: grid; gap: .75rem; padding-block-end: .75rem; }
.phone-product-table .quiet-row { background: transparent; }
.phone-product-table .allocation-row > td { padding: .75rem 0 0; }
.phone-product-table .lot-fields { grid-template-columns: minmax(0, 1fr); row-gap: .5rem; }
.phone-product-table .lot-fields > :deep(.lot-field) { grid-row: auto; grid-template-rows: auto; row-gap: .25rem; }
.phone-product-table .lot-add { display: flex; justify-content: flex-end; }
.lot-fields { display: grid; column-gap: .75rem; border-top: 1px solid var(--p-content-border-color); padding-block: .75rem; }
.products-workspace :deep(.p-button:focus-visible), .products-table [tabindex="-1"]:focus-visible {
  outline: 2px solid var(--p-focus-ring-color);
  outline-offset: 2px;
}

@container reception-products (min-width: 46rem) {
  .products-table {
    --product-columns: minmax(0,1fr) repeat(2, minmax(0,14%)) minmax(0,17%) minmax(0,22%) 7rem;
    border-inline: 1px solid var(--p-content-border-color);
  }
  thead { display: block; }
  thead tr, .product-row { display: grid; grid-template-columns: var(--product-columns); }
  thead th { padding: .5rem; border-block: 1px solid var(--p-content-border-color); font-weight: 600; }
  .product-row {
    /* Help, primary controls, secondary identifiers/units, then supplementary details. */
    grid-template-rows: auto minmax(2.75rem, auto) auto auto;
    padding-block: .75rem;
    border-bottom: 1px solid var(--p-content-border-color);
  }
  .product-row > * {
    display: grid;
    grid-row: 1 / span 4;
    grid-template-rows: subgrid;
    padding: 0 .5rem;
  }
  .track-primary { grid-row: 2; align-self: center; }
  .track-secondary { grid-row: 3; align-self: center; margin-block: .25rem 0; }
  .track-detail { grid-row: 4; }
  .mobile-label { display: none; }
  .available-quantity { display: contents; }
  .availability { text-align: right; }
  .action-cell { grid-column: 6; }
  .product-actions { justify-content: center; }
  .omitted-cell { grid-column: 3 / span 3; justify-items: center; }
  .product-row > td :deep(.compact-field) {
    grid-row: 1 / span 2;
    grid-template-rows: subgrid;
    row-gap: 0;
  }
  .product-row > td :deep(.compact-field > .field-caption) { grid-row: 1; }
  .product-row > td :deep(.compact-field .field-caption:has(.error-help-trigger)) { margin-block-end: .25rem; }
  .product-row > td :deep(.compact-field > .product-control) { grid-row: 2; align-self: center; }
  .allocation-row > td { padding-inline: 1rem; border-bottom: 1px solid var(--p-content-border-color); }
  .lot-fields { grid-template-columns: minmax(4rem,.55fr) minmax(4.5rem,.7fr) minmax(7rem,1.2fr) minmax(9rem,1.25fr) 2.75rem; }
  .lot-fields.with-loose { grid-template-columns: minmax(4rem,.55fr) repeat(2,minmax(4.5rem,.7fr)) minmax(7rem,1.2fr) minmax(9rem,1.25fr) 2.75rem; }
  .lot-fields > .lot-field { grid-row: 1 / span 2; }
  .lot-name { grid-column: 1; grid-row: 2; align-self: center; }
  .lot-remove { grid-column: -2; grid-row: 2; align-self: center; }
  .lot-add { display: flex; justify-content: flex-end; }
}

@container reception-products (width < 46rem) {
  .products-table thead { position: absolute; width: 1px; height: 1px; overflow: hidden; clip-path: inset(50%); white-space: nowrap; }
  .product-row, .lot-fields { display: grid; grid-template-columns: repeat(2,minmax(0,1fr)); }
  .product-row { gap: .75rem; padding: .75rem .5rem; border-top: 1px solid var(--p-content-border-color); }
  .product-row > * { padding: 0; }
  .lot-name { padding-bottom: .5rem; }
  .lot-remove { grid-row: span 2; align-self: center; }
  .product-row > th, .action-cell, .lot-name { grid-column: 1 / -1; }
  .mobile-label { display: block; margin-bottom: .25rem; }
}

@container reception-products (width < 20rem) {
  .product-row, .lot-fields { grid-template-columns: minmax(0,1fr); }
}
</style>
