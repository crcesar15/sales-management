<script setup lang="ts">
import { Button, InputText } from "primevue";
import { useI18n } from "vue-i18n";
import type { SalesOrderLineItemForm } from "@/Types/sales-order-types";
import { formatSaleAmount, saleDecimal } from "@/Utils/salesOrderTotals";
import type { LineErrors, LineField, LineValues } from "./SalesOrderCompactLineEditor.vue";

export interface SalesLineRow {
  item: SalesOrderLineItemForm;
  description: string;
  maximum: number | null;
  values: LineValues;
  errors: LineErrors;
  total: string | null;
}

const props = defineProps<{ id: string; rows: SalesLineRow[]; currency: string; precision: number }>();
const emit = defineEmits<{
  change: [id: string, field: LineField, value: string];
  check: [id: string];
  apply: [id: string];
  step: [id: string, delta: number];
  details: [event: Event, id: string];
  remove: [id: string];
}>();
const { t } = useI18n();
const rowId = (lineId: string) => `${props.id}-wide-${lineId}`;
const money = (value: string | null) => formatSaleAmount(value, props.currency, props.precision);
const amountFields = [{ field: "price", label: "Unit Price" }, { field: "discount", label: "Line discount" }] as const;

function selectQuantity(event: FocusEvent) {
  if (event.target instanceof HTMLInputElement) event.target.select();
}

function resetPrice(item: SalesOrderLineItemForm) {
  document.getElementById(`${rowId(item.id)}-price`)?.focus();
  emit("change", item.id, "price", item.original_unit_price);
}
</script>

<template>
  <div class="rounded-border border border-surface-200 dark:border-surface-700">
    <div class="sales-line-grid border-b border-surface-200 text-sm font-semibold text-surface-600 dark:border-surface-700 dark:text-surface-300" aria-hidden="true">
      <span>{{ t('Product') }}</span>
      <span>{{ t('Quantity') }}</span>
      <span>{{ t('Unit Price') }}</span>
      <span>{{ t('Line discount') }}</span>
      <span class="text-right">{{ t('Line total') }}</span>
      <span class="text-center">{{ t('Actions') }}</span>
    </div>
    <ul role="list" class="m-0 list-none divide-y divide-surface-200 p-0 dark:divide-surface-700">
      <li v-for="row in rows" :key="row.item.id" class="sales-line-grid" :data-line-id="row.item.id">
        <div class="min-w-0">
          <button
            type="button" class="min-h-11 rounded-border text-left font-semibold wrap-anywhere hover:underline focus-visible:outline-2 focus-visible:outline-primary"
            :aria-label="`${t('Product Details')}: ${row.item.product_name}`" @click="emit('details', $event, row.item.id)"
          >
            {{ row.item.product_name }}
          </button>
          <p v-if="row.description" class="m-0 text-sm wrap-anywhere text-surface-600 dark:text-surface-300">{{ row.description }}</p>
        </div>

        <div class="min-w-0">
          <div class="flex items-center">
            <Button
              type="button" icon="fa fa-minus" severity="secondary" outlined class="h-11 min-w-11 rounded-r-none!"
              :aria-label="t('Decrease quantity of {product}', { product: row.item.product_name })" @click="emit('step', row.item.id, -1)"
            />
            <!-- Keep a text selection while retaining the spinbutton keyboard contract. -->
            <InputText
              :id="`${rowId(row.item.id)}-quantity`" :model-value="row.values.quantity" :invalid="!!row.errors.quantity"
              type="text" inputmode="numeric" autocomplete="off" role="spinbutton" required
              class="h-11 w-full min-w-0 rounded-none! px-1! text-center tabular-nums"
              :aria-label="`${t('Quantity')}: ${row.item.product_name}`"
              :aria-valuemin="1" :aria-valuemax="row.maximum === null ? undefined : Math.max(1, row.maximum)" :aria-valuenow="row.item.quantity"
              :aria-invalid="!!row.errors.quantity"
              :aria-describedby="row.errors.quantity ? `${rowId(row.item.id)}-quantity-error` : row.maximum !== null ? `${rowId(row.item.id)}-stock` : undefined"
              data-line-field="quantity"
              @update:model-value="emit('change', row.item.id, 'quantity', $event ?? '')"
              @keydown.up.prevent="emit('step', row.item.id, 1)" @keydown.down.prevent="emit('step', row.item.id, -1)"
              @keydown.enter.prevent="emit('apply', row.item.id)" @focus="selectQuantity" @blur="emit('check', row.item.id)"
            />
            <Button
              type="button" icon="fa fa-plus" severity="secondary" outlined class="h-11 min-w-11 rounded-l-none!"
              :aria-label="t('Increase quantity of {product}', { product: row.item.product_name })" @click="emit('step', row.item.id, 1)"
            />
          </div>
          <small v-if="row.errors.quantity" :id="`${rowId(row.item.id)}-quantity-error`" class="block text-red-700 dark:text-red-300">{{ row.errors.quantity }}</small>
          <small v-else-if="row.maximum !== null" :id="`${rowId(row.item.id)}-stock`" class="block text-surface-600 dark:text-surface-300">{{ t('Max') }}: {{ row.maximum }}</small>
        </div>

        <div v-for="{ field, label } in amountFields" :key="field" class="min-w-0">
          <!-- Keep exact decimal strings and the same raw text as in the sheet. -->
          <InputText
            :id="`${rowId(row.item.id)}-${field}`" :model-value="row.values[field]" :invalid="!!row.errors[field]"
            type="text" inputmode="decimal" autocomplete="off" :required="field === 'price'" class="min-h-11 w-full min-w-0 tabular-nums"
            :aria-label="`${t(label)}: ${row.item.product_name}`" :data-line-field="field"
            :aria-invalid="!!row.errors[field]" :aria-describedby="row.errors[field] ? `${rowId(row.item.id)}-${field}-error` : undefined"
            @update:model-value="emit('change', row.item.id, field, $event ?? '')"
            @keydown.enter.prevent="emit('apply', row.item.id)" @blur="emit('check', row.item.id)"
          />
          <small v-if="row.errors[field]" :id="`${rowId(row.item.id)}-${field}-error`" class="block wrap-anywhere text-red-700 dark:text-red-300">{{ row.errors[field] }}</small>
          <template v-if="field === 'price'">
            <small class="block wrap-anywhere tabular-nums text-surface-600 dark:text-surface-300">{{ money(row.item.unit_price) }}</small>
            <template v-if="!saleDecimal(row.item.unit_price).eq(row.item.original_unit_price)">
              <small class="block wrap-anywhere text-surface-600 dark:text-surface-300">{{ t('Changed from') }} {{ money(row.item.original_unit_price) }}</small>
              <Button type="button" :label="t('Reset price')" severity="secondary" text size="small" class="min-h-11" @click="resetPrice(row.item)" />
            </template>
          </template>
        </div>

        <strong class="min-w-0 pt-2 text-right wrap-anywhere tabular-nums">{{ money(row.total) }}</strong>
        <div class="flex justify-center gap-1">
          <Button
            :id="`${rowId(row.item.id)}-remove`" v-tooltip.top="t('Remove')" type="button" icon="fa fa-trash-can" severity="secondary" text rounded
            class="h-11 min-w-11 hover:text-red-700! focus-visible:text-red-700! dark:hover:text-red-300! dark:focus-visible:text-red-300!"
            :aria-label="`${t('Remove')}: ${row.item.product_name}`" @click="emit('remove', row.item.id)"
          />
        </div>
      </li>
    </ul>
  </div>
</template>

<style scoped>
.sales-line-grid {
  display: grid;
  grid-template-columns: minmax(0, 1.2fr) 9.5rem minmax(0, 1fr) minmax(0, 1fr) minmax(0, 1fr) 3rem;
  align-items: start;
  gap: 0.75rem;
  padding: 0.75rem;
}
</style>
