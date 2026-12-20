<script setup lang="ts">
import { Button, Dialog, Tag } from "primevue";
import { computed, nextTick, shallowRef, watch } from "vue";
import { useI18n } from "vue-i18n";
import { productAnchor, type DraftProduct } from "./receptionProducts";

interface ProductRow {
  item: DraftProduct;
  unit: string;
  issueFields: string[];
}

const { rows, continuous, disabled } = defineProps<{ rows: ProductRow[]; continuous: boolean; disabled: boolean }>();
const emit = defineEmits<{ check: [id: string] }>();
const { t } = useI18n();
const activeId = shallowRef<string>();
const activeIndex = computed(() => rows.findIndex(({ item }) => item.id === activeId.value));
const active = computed(() => rows[activeIndex.value]);
const omittedCount = computed(() => rows.filter(({ item }) => item.omitted).length);
const doneCount = computed(() => rows.filter(({ item, issueFields }) => item.omitted || !issueFields.length).length);
let opener: HTMLElement | null = null;
let pendingFocus: string[] = [];

const closeId = "reception-phone-product-close";
const productButtonId = (item: DraftProduct) => `${productAnchor(item)}-open`;

function focusEditor() {
  if (!active.value) return;
  const targets = pendingFocus.flatMap((field) => {
    const target = document.getElementById(field);
    return target?.getClientRects().length ? [target] : [];
  });
  pendingFocus = [];
  const controls = targets.filter((target) => target.matches("input:not(:disabled)"));
  const first = (controls.length ? controls : targets).reduce<HTMLElement | undefined>(
    (earliest, target) => !earliest || (earliest.compareDocumentPosition(target) & Node.DOCUMENT_POSITION_PRECEDING) ? target : earliest,
    undefined,
  );
  (first ?? document.getElementById(closeId))?.focus();
}

function open(id: string, fields: string[] = [], trigger?: EventTarget | null) {
  const wasOpen = !!active.value;
  if (!wasOpen) {
    const previous = trigger ?? document.activeElement;
    const row = rows.find(({ item }) => item.id === id);
    opener = previous instanceof HTMLElement && previous !== document.body
      ? previous
      : row ? document.getElementById(productButtonId(row.item)) : null;
  }
  activeId.value = id;
  pendingFocus = fields;
  if (wasOpen) nextTick(() => {
    if (!fields.length) document.getElementById(closeId)?.closest(".p-dialog")?.querySelector(".p-dialog-content")?.scrollTo(0, 0);
    focusEditor();
  });
}

function close() {
  activeId.value = undefined;
  pendingFocus = [];
}

function restoreFocus() {
  opener?.focus({ preventScroll: true });
  opener = null;
}

function handleEscape(event: KeyboardEvent) {
  const target = event.target;
  // Let an open DatePicker or field-error popover handle Escape first.
  if (event.defaultPrevented || event.isComposing || (target instanceof Element && target.closest('[aria-expanded="true"][aria-haspopup]'))) return;
  event.stopPropagation();
  close();
}

function apply() {
  if (!active.value || disabled) return;
  const { item, issueFields } = active.value;
  if (!item.omitted && issueFields.length) {
    emit("check", item.id);
    pendingFocus = issueFields;
    nextTick(focusEditor);
    return;
  }
  const next = rows[activeIndex.value + 1];
  if (next) open(next.item.id);
  else close();
}

watch(() => continuous, (enabled) => {
  if (enabled || !active.value) return;
  const anchor = productAnchor(active.value.item);
  close();
  opener = null;
  nextTick(() => document.getElementById(anchor)?.focus({ preventScroll: true }));
});

defineExpose({ open });
</script>

<template>
  <template v-if="continuous">
    <div class="mb-3 grid gap-1 text-sm tabular-nums">
      <p>{{ t('{done} of {total} products reviewed', { done: doneCount, total: rows.length }, rows.length) }}</p>
      <progress class="h-2 w-full accent-[var(--p-primary-color)]" :value="doneCount" :max="rows.length" :aria-label="t('Receipt Progress')" />
      <p role="status" class="flex flex-wrap gap-x-3 text-surface-600 dark:text-surface-300">
        <span>{{ t('{count} included', rows.length - omittedCount) }}</span>
        <span>{{ t('{count} omitted', omittedCount) }}</span>
      </p>
    </div>
    <ul class="divide-y divide-surface-200 border-y border-surface-200 dark:divide-surface-700 dark:border-surface-700">
      <li v-for="{ item, unit, issueFields } in rows" :key="item.id">
        <button
          :id="productButtonId(item)" type="button" :aria-labelledby="`${productButtonId(item)}-label`"
          :aria-describedby="`${productButtonId(item)}-details`" aria-haspopup="dialog" :disabled="disabled"
          class="grid min-h-11 w-full min-w-0 grid-cols-[minmax(0,1fr)_auto] items-center gap-2 rounded-border px-2 py-3 text-left hover:bg-surface-100 focus-visible:outline-2 focus-visible:-outline-offset-2 focus-visible:outline-primary-600 disabled:opacity-60 dark:hover:bg-surface-800 dark:focus-visible:outline-primary-300"
          @click="open(item.id, [], $event.currentTarget)"
        >
          <span class="grid min-w-0 gap-1">
            <span :id="`${productButtonId(item)}-label`" class="font-semibold wrap-anywhere">{{ item.product_name }}</span>
            <span :id="`${productButtonId(item)}-details`" class="product-details flex flex-wrap items-center gap-x-2 gap-y-1 text-sm tabular-nums text-surface-600 dark:text-surface-300">
              <span v-if="item.sku" class="wrap-anywhere">{{ item.sku }}</span>
              <span class="product-amount wrap-anywhere">{{ t('{received} of {available} {unit}', { received: item.received || '—', available: item.available_quantity, unit }) }} · {{ t('Lot count', item.batches.length) }}<span class="sr-only">. </span></span>
              <span class="basis-full">
                <Tag
                  :value="t(item.omitted ? 'Omitted' : issueFields.length ? 'Pending' : 'Product complete')"
                  :severity="item.omitted ? 'secondary' : issueFields.length ? 'warn' : 'success'"
                />
              </span>
            </span>
          </span>
          <i class="fa fa-angle-right text-surface-600 dark:text-surface-300" aria-hidden="true" />
        </button>
      </li>
    </ul>
    <Dialog
      :visible="!!active" :header="active?.item.product_name" position="bottom" modal :draggable="false" :close-on-escape="false"
      class="reception-product-sheet m-0! w-full max-w-full max-h-[calc(100dvh-env(safe-area-inset-top)-0.5rem)]! rounded-b-none!"
      :close-button-props="{ id: closeId, 'aria-label': t('Close'), type: 'button', severity: 'secondary', rounded: true, text: true, class: 'min-h-11 min-w-11 shrink-0' }"
      :pt="{
        root: { onKeydown: (event: KeyboardEvent) => { if (event.key === 'Escape') handleEscape(event); } },
        title: { class: 'max-h-[25dvh] min-w-0 overflow-y-auto wrap-anywhere' },
        content: { class: 'overscroll-contain' },
        footer: { class: 'border-t border-surface-200 pb-[max(1rem,env(safe-area-inset-bottom))]! dark:border-surface-700' },
        transition: { onAfterEnter: focusEditor },
      }"
      @update:visible="close" @after-hide="restoreFocus"
    >
      <div v-if="active" :key="active.item.id" class="product-sheet">
        <div class="mb-3 grid gap-1 text-sm tabular-nums text-surface-600 dark:text-surface-300">
          <p aria-live="polite">{{ t('Product {position} of {total}', { position: activeIndex + 1, total: rows.length }) }}</p>
          <progress class="h-2 w-full accent-[var(--p-primary-color)]" :value="activeIndex + 1" :max="rows.length" :aria-label="t('Product position')" />
        </div>
        <slot :active-id="active.item.id" :close="close" />
      </div>
      <template #footer>
        <div class="grid w-full grid-cols-[minmax(0,2fr)_minmax(0,3fr)] gap-2">
          <Button type="button" :label="t('Previous')" outlined severity="secondary" class="min-h-11" :disabled="disabled || activeIndex <= 0" @click="open(rows[activeIndex - 1].item.id)" />
          <Button type="button" :label="t(activeIndex < rows.length - 1 ? 'Apply and continue' : 'Apply and finish')" class="min-h-11" :disabled="disabled" @click="apply" />
        </div>
      </template>
    </Dialog>
  </template>
  <slot v-else :active-id="undefined" :close="close" />
</template>

<style scoped>
.product-sheet { container: product-sheet / inline-size; }
@container reception-products (min-width: 18rem) {
  .product-details { display: grid; grid-template-columns: calc(50% + .5rem) minmax(0, 1fr); }
  .product-amount { grid-column: 2; justify-self: start; }
  .product-details > :last-child { grid-column: 1 / -1; }
}
@media (min-width: 768px) {
  .product-amount { justify-self: end; text-align: right; }
}
</style>
