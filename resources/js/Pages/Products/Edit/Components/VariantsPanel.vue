<script setup lang="ts">
import { Button, Card, Column, ConfirmDialog, DataTable, Dialog, Tag, useConfirm } from "primevue";

import { router } from "@inertiajs/vue3";
import { computed, nextTick, ref, shallowRef, useTemplateRef, watch } from "vue";
import { useI18n } from "vue-i18n";
import { route } from "ziggy-js";
import type { ProductOption, ProductVariantInline } from "@app-types/product-types";
import type { PendingVariant } from "../variant-draft-types";
import VariantCombinationPicker from "./VariantCombinationPicker.vue";
import { useProductPrice } from "@pages/Products/List/formatProductPrice";
import { useAuth } from "@/Composables/useAuth";

const props = withDefaults(
  defineProps<{
    productId: number;
    variants: ProductVariantInline[];
    options: ProductOption[];
    pending: PendingVariant[];
    pendingErrors: Record<string, string[]>;
    disabled?: boolean;
    mutationDisabled?: boolean;
    configureDisabled?: boolean;
  }>(),
  {
    disabled: false,
    mutationDisabled: false,
    configureDisabled: false,
  },
);
const emit = defineEmits<{ toggle: [ids: number[]]; remove: [key: string]; busy: [value: boolean] }>();
const confirm = useConfirm();
const { t } = useI18n();
const { can } = useAuth();
const price = useProductPrice();
const configurationUrl = (variant: ProductVariantInline) => route("inventory.variants.show", { variant: variant.id });

const generating = ref(false);
const showPicker = ref(false);
const helpFocused = ref(false);
const helpHovered = ref(false);
const helpPinned = ref(false);
const helpDismissed = ref(false);
const helpVisible = computed(() => !helpDismissed.value && (helpFocused.value || helpHovered.value || helpPinned.value));
const dismissHelp = () => { helpDismissed.value = true; helpPinned.value = false; };
const removePending = (key: string, event: MouseEvent) => {
  const hadFocus = document.activeElement === event.currentTarget;
  emit("remove", key);
  if (hadFocus) nextTick(() => document.getElementById("variants-title")?.focus());
};
const openPicker = () => {
  showPicker.value = true;
  nextTick(() => document.getElementById("edit-picker-heading")?.focus());
};
const closePicker = () => {
  showPicker.value = false;
  restoreCreateFocus();
};
const restoreCreateFocus = () => {
  nextTick(() => {
    const opener = document.getElementById("add-variant-opener");
    if (opener instanceof HTMLButtonElement && opener.isConnected && !opener.disabled && opener.getClientRects().length > 0) opener.focus();
  });
};

const canGenerateVariants = computed(() => {
  return props.options.length > 0 && props.variants.length === 1 && (!props.variants[0].values || props.variants[0].values.length === 0);
});
type VariantRow = { kind: "saved"; variant: ProductVariantInline; key: string } | { kind: "pending"; pending: PendingVariant; key: string };
const rows = computed<VariantRow[]>(() => [
  ...props.variants.map((variant): VariantRow => ({ kind: "saved", variant, key: `saved-${variant.id}` })),
  ...props.pending.map((pending): VariantRow => ({ kind: "pending", pending, key: `pending-${pending.key}` })),
]);

const isDefaultVariant = (variant: ProductVariantInline) => !variant.values || variant.values.length === 0;
const variantIdentity = (variant: ProductVariantInline) => variant.values?.map(value => `${value.option_name}: ${value.value}`).join(", ") || t("Default");
const pendingIdentity = (pending: PendingVariant) => pending.values.map(value => `${value.optionLabel}: ${value.valueLabel}`).join(", ");
const variantActionName = (variant: ProductVariantInline) => `${variantIdentity(variant)} (#${variant.id})`;
const configurationLabel = (variant: ProductVariantInline) => t("Configure saved variant {name} (opens in a new tab)", {
  name: variantActionName(variant),
});
const moreLabel = (variant: ProductVariantInline) => t("More actions: {name}", { name: variantActionName(variant) });
const canDelete = (variant: ProductVariantInline) => !isDefaultVariant(variant) && can("product.manage");

const compactRows = useTemplateRef<HTMLElement>("compactRows");
const rowSheetOpen = shallowRef(false);
const sheetVariantId = shallowRef<number>();
const sheetVariant = computed(() => props.variants.find(variant => variant.id === sheetVariantId.value));
let deleteChosen = false;
let confirmationVariantId: number | undefined;

function openVariantActions(variant: ProductVariantInline, event: Event) {
  if (sheetVariantId.value !== undefined || props.mutationDisabled || !canDelete(variant)) return;
  (event.currentTarget as HTMLElement).focus();
  sheetVariantId.value = variant.id;
  rowSheetOpen.value = true;
}
function closeVariantActions() {
  deleteChosen = false;
  rowSheetOpen.value = false;
}
function chooseDelete() {
  if (!rowSheetOpen.value || !sheetVariant.value || props.mutationDisabled || !canDelete(sheetVariant.value)) return;
  deleteChosen = true;
  rowSheetOpen.value = false;
}
function focusVariantAction(id: number) {
  const targets = [`variant-more-${id}`, `variant-delete-${id}`, `variant-configure-compact-${id}`, `variant-configure-wide-${id}`, "variants-title"];
  const target = targets.map(targetId => document.getElementById(targetId))
    .find(element => element?.getClientRects().length && !element.matches(":disabled"));
  if (target !== document.activeElement) target?.focus();
}
function finishVariantActions() {
  const id = sheetVariantId.value;
  const variant = sheetVariant.value;
  const shouldConfirm = deleteChosen;
  sheetVariantId.value = undefined;
  deleteChosen = false;
  if (id === undefined) return;
  focusVariantAction(id);
  // Wait for the sheet's focus trap and Escape handler to be gone before confirming.
  if (shouldConfirm && variant) onDeleteVariant(variant);
}
function restoreConfirmationFocus() {
  const id = confirmationVariantId;
  confirmationVariantId = undefined;
  if (id !== undefined && (document.activeElement === document.body || !document.activeElement?.getClientRects().length)) {
    focusVariantAction(id);
  }
}
watch(compactRows, (element, _, onCleanup) => {
  if (!element) return;
  const observer = new ResizeObserver(() => {
    // Observe the CSS-driven layout switch instead of maintaining a second breakpoint.
    if (rowSheetOpen.value && !element.getClientRects().length) closeVariantActions();
  });
  observer.observe(element);
  onCleanup(() => observer.disconnect());
});
watch(() => sheetVariant.value && canDelete(sheetVariant.value) && !props.mutationDisabled, (eligible) => {
  if (!eligible && sheetVariantId.value !== undefined) closeVariantActions();
});

const statusLabel = (status: string) => {
  const labels: Record<string, string> = {
    active: t("Active"),
    inactive: t("Inactive"),
    archived: t("Archived"),
  };

  return labels[status] ?? status;
};

const statusSeverity = (status: string): "success" | "warn" | "danger" | "info" => {
  const severities: Record<string, "success" | "warn" | "danger"> = {
    active: "success",
    inactive: "warn",
    archived: "danger",
  };

  return severities[status] ?? "info";
};

const onGenerateVariants = () => {
  if (props.mutationDisabled) return;
  generating.value = true;
  emit("busy", true);
  router.post(
    route("variant.generate", props.productId),
    {
      options: props.options.map((option) => ({
        name: option.name,
        values: option.values.map((value) => value.value),
      })),
    },
    {
      onFinish: () => {
        generating.value = false;
        emit("busy", false);
      },
    },
  );
};

function onDeleteVariant(variant: ProductVariantInline) {
  if (props.mutationDisabled || !canDelete(variant)) return;
  confirmationVariantId = variant.id;
  focusVariantAction(variant.id);
  confirm.require({
    group: "variantDelete",
    message: [variantIdentity(variant), t("This variant will be permanently deleted.")].join("\n"),
    header: t("Delete Variant"),
    icon: "fa fa-triangle-exclamation",
    defaultFocus: "reject",
    rejectProps: { label: t("Cancel"), severity: "secondary", outlined: true },
    acceptProps: { label: t("Delete Variant"), severity: "danger" },
    accept: () => {
      const current = props.variants.find(row => row.id === variant.id);
      if (props.mutationDisabled || !current || !canDelete(current)) return;
      emit("busy", true);
      router.delete(route("variant.destroy", { product: props.productId, variant: variant.id }), {
        onFinish: () => emit("busy", false),
      });
    },
  });
}
</script>

<template>
  <Card>
    <template #title>
      <div class="flex flex-wrap items-center justify-between gap-2">
        <div class="relative flex items-center gap-1">
          <h2 id="variants-title" tabindex="-1" class="!m-0 text-xl font-semibold">{{ t("Variants") }}</h2>
          <div v-if="disabled" @mouseenter="helpHovered = true; helpDismissed = false" @mouseleave="helpHovered = false" @keydown.esc.stop="dismissHelp">
            <Button icon="fa fa-circle-question" text rounded severity="secondary" class="min-h-11 min-w-11 !text-surface-700 dark:!text-surface-200" :aria-label="t('Variant guidance')" :aria-expanded="helpVisible" :aria-describedby="helpVisible ? 'variant-guidance' : undefined" @focus="helpFocused = true; helpDismissed = false" @blur="helpFocused = false; helpPinned = false" @click="helpPinned = !helpPinned; helpDismissed = false" />
            <div v-if="helpVisible" id="variant-guidance" role="tooltip" class="absolute left-0 top-full z-10 w-64 max-w-[min(16rem,80vw)] rounded-md border border-surface-200 bg-surface-0 p-3 text-sm font-normal text-surface-700 dark:border-surface-700 dark:bg-surface-800 dark:text-surface-200">{{ t("Confirm options to manage variants") }}</div>
          </div>
        </div>
        <div class="flex flex-wrap gap-2">
          <Button
            v-if="canGenerateVariants"
            v-can="'product.manage'"
            :label="t('Generate Variants')"
            icon="fa fa-wand-magic-sparkles"
            size="small"
            outlined
            :loading="generating"
            :disabled="disabled || mutationDisabled"
            @click="onGenerateVariants"
          />
          <Button
            v-if="options.length > 0"
            v-can="'product.manage'"
            id="add-variant-opener"
            :label="t('Add Variant')"
            icon="fa fa-plus"
            size="small"
            :disabled="disabled || mutationDisabled"
            :aria-expanded="showPicker"
            :aria-controls="showPicker ? 'edit-variant-picker' : undefined"
            @click="openPicker"
          />
        </div>
      </div>
    </template>
    <template #content>
      <VariantCombinationPicker v-if="showPicker" id="edit-variant-picker" v-can="'product.manage'" :options="options" :variants="variants" :pending="pending" :disabled="disabled || mutationDisabled" @toggle="emit('toggle', $event)" @cancel="closePicker" />
      <div class="@container">
      <div ref="compactRows" class="flex flex-col @3xl:hidden">
        <ul v-if="rows.length" class="m-0 list-none divide-y divide-surface-200 p-0 dark:divide-surface-700">
          <li v-for="row in rows" :key="row.key" class="flex min-w-0 flex-col gap-1 py-3">
            <div class="flex min-w-0 items-center justify-between gap-2">
              <h3 class="!m-0 min-w-0 wrap-anywhere text-base font-bold">{{ row.kind === 'pending' ? pendingIdentity(row.pending) : variantIdentity(row.variant) }}</h3>
              <div v-if="row.kind === 'saved'" class="flex shrink-0 items-center gap-1">
                <Button
                  v-can="'product.manage'"
                  :id="`variant-configure-compact-${row.variant.id}`"
                  v-tooltip.top="t('Configure')"
                  :as="configureDisabled ? 'BUTTON' : 'a'"
                  :href="configureDisabled ? undefined : configurationUrl(row.variant)"
                  :disabled="configureDisabled"
                  target="_blank"
                  rel="noopener"
                  :aria-label="configurationLabel(row.variant)"
                  icon="fa fa-sliders"
                  text rounded size="large" severity="secondary"
                  class="!size-11 !p-0"
                />
                <Button
                  v-if="canDelete(row.variant)"
                  :id="`variant-more-${row.variant.id}`"
                  v-tooltip.top="moreLabel(row.variant)"
                  :aria-label="moreLabel(row.variant)"
                  aria-haspopup="dialog"
                  :aria-expanded="rowSheetOpen && sheetVariantId === row.variant.id"
                  :aria-controls="rowSheetOpen && sheetVariantId === row.variant.id ? 'variant-row-actions' : undefined"
                  :disabled="mutationDisabled"
                  icon="fa fa-ellipsis"
                  text rounded size="large" severity="secondary"
                  class="!size-11 !p-0"
                  @click="openVariantActions(row.variant, $event)"
                />
              </div>
            </div>
            <Tag v-if="row.kind === 'pending'" class="self-start" :value="t('Pending save')" severity="secondary" />
            <dl v-else class="m-0 grid grid-cols-[auto_minmax(0,1fr)] items-baseline gap-x-2 gap-y-1 wrap-anywhere [&>dd]:text-right [&>dt]:text-surface-600 dark:[&>dt]:text-surface-300">
              <dt>{{ t("Status") }}</dt><dd><Tag :value="statusLabel(row.variant.status)" :severity="statusSeverity(row.variant.status)" /></dd>
              <dt>{{ t("Price") }}</dt><dd class="tabular-nums">{{ price(row.variant.price) }}</dd>
              <dt>{{ t("Stock") }}</dt><dd class="tabular-nums">{{ row.variant.stock }}</dd>
            </dl>
            <template v-if="row.kind === 'pending'">
              <small v-for="(error, index) in pendingErrors[row.pending.key] || []" :key="index" role="alert" class="text-red-700 wrap-anywhere dark:text-red-300">{{ error }}</small>
              <Button v-can="'product.manage'" :label="t('Remove')" icon="fa fa-trash" text severity="danger" class="variant-delete !min-h-11 !min-w-11 self-end" :disabled="mutationDisabled" :aria-label="`${t('Remove from draft')}: ${pendingIdentity(row.pending)}`" @click="removePending(row.pending.key, $event)" />
            </template>
          </li>
        </ul>
        <div v-if="!rows.length" class="py-4 text-center text-surface-500 dark:text-surface-400">{{ t("No variants yet. Add options and generate variants.") }}</div>
      </div>
      <div class="hidden @3xl:block">
      <DataTable :value="rows" data-key="key">
        <Column :header="t('Options')">
          <template #body="{ data }: { data: VariantRow }">
            <div v-if="data.kind === 'pending'" class="flex flex-col gap-1">
              <div class="flex flex-wrap gap-1">
                <Tag v-for="value in data.pending.values" :key="value.valueId" :value="`${value.optionLabel}: ${value.valueLabel}`" severity="secondary" />
              </div>
              <small v-for="(error, index) in pendingErrors[data.pending.key] || []" :key="index" role="alert" class="text-red-700 dark:text-red-300">{{ error }}</small>
            </div>
            <Tag v-else-if="isDefaultVariant(data.variant)" :value="t('Default')" severity="secondary" />
            <div v-else class="flex flex-wrap gap-1">
              <Tag v-for="value in data.variant.values" :key="value.id" :value="`${value.option_name}: ${value.value}`" severity="secondary" />
            </div>
          </template>
        </Column>
        <Column :header="t('Price')" :pt="{ columnHeaderContent: { class: 'justify-end' } }">
          <template #body="{ data }: { data: VariantRow }"><span class="block text-right tabular-nums">{{ data.kind === 'saved' ? price(data.variant.price) : '—' }}</span></template>
        </Column>
        <Column :header="t('Stock')" :pt="{ columnHeaderContent: { class: 'justify-end' } }">
          <template #body="{ data }: { data: VariantRow }"><span class="block text-right tabular-nums">{{ data.kind === 'saved' ? data.variant.stock : '—' }}</span></template>
        </Column>
        <Column :header="t('Status')">
          <template #body="{ data }: { data: VariantRow }">
            <Tag v-if="data.kind === 'saved'" :value="statusLabel(data.variant.status)" :severity="statusSeverity(data.variant.status)" />
            <Tag v-else :value="t('Pending save')" severity="secondary" />
          </template>
        </Column>
        <Column :header="t('Actions')" class="w-28">
          <template #body="{ data }: { data: VariantRow }">
            <div class="flex items-center gap-1">
              <Button
                v-if="data.kind === 'pending'"
                v-can="'product.manage'"
                v-tooltip.top="t('Remove from pending')"
                icon="fa fa-trash"
                text rounded size="large" severity="danger"
                class="variant-delete !min-h-11 !min-w-11"
                :disabled="mutationDisabled"
                :aria-label="`${t('Remove from pending')}: ${pendingIdentity(data.pending)}`"
                @click="removePending(data.pending.key, $event)"
              />
              <template v-else>
                <Button
                  v-can="'product.manage'"
                  :id="`variant-configure-wide-${data.variant.id}`"
                  v-tooltip.top="t('Configure')"
                  :as="configureDisabled ? 'BUTTON' : 'a'"
                  :href="configureDisabled ? undefined : configurationUrl(data.variant)"
                  :disabled="configureDisabled"
                  target="_blank"
                  rel="noopener"
                  :aria-label="configurationLabel(data.variant)"
                  icon="fa fa-sliders"
                  text rounded size="large" severity="secondary"
                  class="!min-h-11 !min-w-11"
                />
                <Button
                  v-if="canDelete(data.variant)"
                  :id="`variant-delete-${data.variant.id}`"
                  v-tooltip.top="t('Delete')"
                  icon="fa fa-trash"
                  text rounded size="large" severity="danger"
                  class="variant-delete !min-h-11 !min-w-11"
                  :disabled="mutationDisabled"
                  :aria-label="`${t('Delete Variant')}: ${variantActionName(data.variant)}`"
                  @click="onDeleteVariant(data.variant)"
                />
              </template>
            </div>
          </template>
        </Column>
        <template #empty>
          <div class="py-4 text-center text-surface-500 dark:text-surface-400">{{ t("No variants yet. Add options and generate variants.") }}</div>
        </template>
      </DataTable>
      </div>

      </div>
      <Dialog
        id="variant-row-actions"
        v-model:visible="rowSheetOpen"
        :header="sheetVariant ? moreLabel(sheetVariant) : undefined"
        position="bottom"
        modal
        :draggable="false"
        :style="{ width: '100%', maxHeight: 'calc(100dvh - 1rem)', margin: '0', borderBottomLeftRadius: '0', borderBottomRightRadius: '0' }"
        :pt="{ title: { class: 'min-w-0 wrap-anywhere' } }"
        :close-button-props="{ severity: 'secondary', text: true, rounded: true, 'aria-label': t('Close'), class: '!min-h-11 !min-w-11' }"
        @after-hide="finishVariantActions"
      >
        <template v-if="sheetVariant">
          <p class="m-0 text-surface-600 dark:text-surface-300">{{ t("Status") }}: {{ statusLabel(sheetVariant.status) }}</p>
          <div class="mt-4 flex flex-col gap-2 border-t border-surface-300 pt-4 dark:border-surface-700">
            <Button v-if="canDelete(sheetVariant)" :label="t('Delete')" icon="fa fa-trash" severity="danger" outlined class="!min-h-12 w-full" :disabled="mutationDisabled" @click="chooseDelete" />
          </div>
        </template>
      </Dialog>
      <ConfirmDialog group="variantDelete" :draggable="false" :pt="{ transition: { onAfterLeave: restoreConfirmationFocus }, message: { class: 'whitespace-pre-line wrap-anywhere' } }" />
    </template>
  </Card>
</template>

<style scoped>
.variant-delete:not(:hover, :focus-visible, :active) {
  color: var(--p-button-text-secondary-color);
}

.variant-delete:focus-visible {
  outline-color: var(--p-button-text-danger-color);
}
</style>
