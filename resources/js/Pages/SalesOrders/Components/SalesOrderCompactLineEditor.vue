<script setup lang="ts">
import { Button, Dialog, InputText } from "primevue";
import { computed, nextTick } from "vue";
import { useI18n } from "vue-i18n";
import type { SalesOrderLineItemForm } from "@/Types/sales-order-types";
import { formatSaleAmount, saleAmount } from "@/Utils/salesOrderTotals";

export type LineField = "quantity" | "price" | "discount";
export type LineValues = Record<LineField, string>;
export type LineErrors = Partial<LineValues>;

const props = defineProps<{
  id: string;
  visible: boolean;
  item: SalesOrderLineItemForm;
  description: string;
  values: LineValues;
  errors: LineErrors;
  maximum: number | null;
  total: string | null;
  precision: number;
  currency: string;
  index: number;
  count: number;
}>();

const emit = defineEmits<{
  change: [field: LineField, value: string];
  apply: [];
  previous: [];
  dismiss: [];
  remove: [];
  step: [delta: number];
  check: [];
  ready: [];
  hidden: [];
}>();

const { t } = useI18n();
const quantityHelp = computed(() => props.errors.quantity
  ? `${props.id}-quantity-error`
  : props.maximum === null ? undefined : `${props.id}-stock`);
const priceModified = computed(() => !saleAmount(props.values.price)?.eq(props.item.original_unit_price));
const quantityNumber = computed(() => {
  const value = Number(props.values.quantity);
  return /^\d+$/.test(props.values.quantity) && Number.isSafeInteger(value) ? value : undefined;
});

function resetPrice() {
  emit("change", "price", props.item.original_unit_price);
  void nextTick(() => document.getElementById(`${props.id}-price`)?.focus());
}

function selectQuantity(event: FocusEvent) {
  if (event.target instanceof HTMLInputElement) event.target.select();
}

function enter(event: KeyboardEvent) {
  if (event.isComposing) return;
  event.preventDefault();
  emit("apply");
}
</script>

<template>
  <Dialog
    :visible="visible"
    :header="item.product_name"
    position="bottom"
    modal
    block-scroll
    :draggable="false"
    class="m-0! w-full max-w-2xl max-h-[calc(100dvh-max(1rem,env(safe-area-inset-top)))]! rounded-b-none!"
    :close-button-props="{
      id: `${id}-close`, 'aria-label': t('Close product editor'), type: 'button', severity: 'secondary',
      rounded: true, text: true, class: 'min-h-11 min-w-11 shrink-0',
      // Keep blur validation from moving the sheet under the pointer before the close click.
      onPointerdown: (event: PointerEvent) => event.preventDefault(),
    }"
    :pt="{
      title: { class: 'min-w-0 wrap-anywhere' },
      content: { class: 'overscroll-contain' },
      footer: { class: 'border-t border-surface-200 pb-[max(1rem,env(safe-area-inset-bottom))]! dark:border-surface-700' },
      transition: { css: false, onAfterEnter: () => emit('ready') },
    }"
    @update:visible="emit('dismiss')"
    @after-hide="emit('hidden')"
  >
    <div class="grid gap-4">
      <div class="text-surface-600 dark:text-surface-300">
        <p v-if="description" class="m-0 wrap-anywhere">{{ description }}</p>
        <p class="mt-1 mb-0 text-sm" aria-live="polite">{{ t('Product {position} of {total}', { position: index + 1, total: count }) }}</p>
      </div>

      <div class="grid gap-1">
        <label :for="`${id}-quantity`">{{ t('Quantity') }}</label>
        <!-- InputNumber normalizes on blur and cannot carry a raw invalid string across layouts. -->
        <InputText
          :id="`${id}-quantity`" :model-value="values.quantity" :invalid="!!errors.quantity"
          inputmode="numeric" autocomplete="off" class="min-h-11 w-full tabular-nums"
          required role="spinbutton" :aria-valuemin="1" :aria-valuemax="maximum === null ? undefined : Math.max(1, maximum)"
          :aria-valuenow="quantityNumber" :aria-invalid="!!errors.quantity" :aria-describedby="quantityHelp" data-line-field="quantity"
          @update:model-value="emit('change', 'quantity', $event ?? '')"
          @keydown.up.prevent="emit('step', 1)" @keydown.down.prevent="emit('step', -1)" @keydown.enter="enter" @focus="selectQuantity" @blur="emit('check')"
        />
        <small v-if="errors.quantity" :id="`${id}-quantity-error`" class="text-red-700 dark:text-red-300">{{ errors.quantity }}</small>
        <small v-else-if="maximum !== null" :id="`${id}-stock`" class="text-surface-600 dark:text-surface-300">{{ t('Max') }}: {{ maximum }}</small>
      </div>

      <div class="grid gap-1">
        <label :for="`${id}-price`">{{ t('Unit Price') }}</label>
        <InputText
          :id="`${id}-price`" :model-value="values.price" :invalid="!!errors.price"
          inputmode="decimal" autocomplete="off" required class="min-h-11 w-full tabular-nums"
          :aria-invalid="!!errors.price" :aria-describedby="errors.price ? `${id}-price-error` : undefined" data-line-field="price"
          @update:model-value="emit('change', 'price', $event ?? '')" @keydown.enter="enter" @blur="emit('check')"
        />
        <small v-if="errors.price" :id="`${id}-price-error`" class="text-red-700 dark:text-red-300">{{ errors.price }}</small>
        <div class="flex flex-wrap items-center justify-between gap-x-2 text-sm text-surface-600 dark:text-surface-300">
          <span>{{ t('Original price') }}: {{ formatSaleAmount(item.original_unit_price, currency, precision) }}</span>
          <Button
            v-if="priceModified" type="button" :label="t('Reset price')" severity="secondary" text class="min-h-11"
            @click="resetPrice"
          />
        </div>
      </div>

      <div class="grid gap-1">
        <label :for="`${id}-discount`">{{ t('Line discount') }}</label>
        <InputText
          :id="`${id}-discount`" :model-value="values.discount" :invalid="!!errors.discount"
          inputmode="decimal" autocomplete="off" class="min-h-11 w-full tabular-nums"
          :aria-invalid="!!errors.discount" :aria-describedby="errors.discount ? `${id}-discount-error` : undefined" data-line-field="discount"
          @update:model-value="emit('change', 'discount', $event ?? '')" @keydown.enter="enter" @blur="emit('check')"
        />
        <small v-if="errors.discount" :id="`${id}-discount-error`" class="text-red-700 dark:text-red-300">{{ errors.discount }}</small>
      </div>

      <div class="flex flex-wrap items-baseline justify-between gap-2 border-y border-surface-200 py-3 dark:border-surface-700" aria-live="polite">
        <span class="font-semibold">{{ t('Line total') }}</span>
        <strong class="text-xl tabular-nums">{{ formatSaleAmount(total, currency, precision) }}</strong>
      </div>
      <p class="m-0 text-sm text-surface-600 dark:text-surface-300">{{ t('Line changes stay in this draft. Save records the order.') }}</p>
      <div>
        <Button
          type="button" severity="danger" outlined class="min-h-11" icon="fa fa-trash-can"
          :label="t('Remove product')" :aria-label="t('Remove {product} from the order', { product: item.product_name })"
          @click="emit('remove')"
        />
      </div>
    </div>
    <template #footer>
      <div class="grid w-full grid-cols-[minmax(0,2fr)_minmax(0,3fr)] gap-2">
        <Button type="button" :label="t('Previous')" severity="secondary" outlined class="min-h-12" :disabled="index === 0" @click="emit('previous')" />
        <Button
          type="button" class="min-h-12"
          :label="t(index === count - 1 ? 'Apply and finish' : 'Apply and continue to the next line')"
          @click="emit('apply')"
        />
      </div>
    </template>
  </Dialog>
</template>
