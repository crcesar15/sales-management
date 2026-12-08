<script setup lang="ts">
import { Button, Card, Column, ConfirmDialog, DataTable, Tag, useConfirm } from "primevue";

import { router } from "@inertiajs/vue3";
import { computed, nextTick, ref } from "vue";
import { useI18n } from "vue-i18n";
import { route } from "ziggy-js";
import type { ProductOption, ProductVariantInline } from "@app-types/product-types";
import type { PendingVariant } from "../variant-draft-types";
import VariantCombinationPicker from "./VariantCombinationPicker.vue";

const props = withDefaults(
  defineProps<{
    productId: number;
    variants: ProductVariantInline[];
    options: ProductOption[];
    pending: PendingVariant[];
    pendingErrors: Record<string, string[]>;
    disabled?: boolean;
    mutationDisabled?: boolean;
  }>(),
  {
    disabled: false,
    mutationDisabled: false,
  },
);
const emit = defineEmits<{ toggle: [ids: number[]]; remove: [key: string]; busy: [value: boolean] }>();
const confirm = useConfirm();
const { t } = useI18n();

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

const onDeleteVariant = (variant: ProductVariantInline) => {
  if (props.mutationDisabled) return;
  confirm.require({
    group: "variantDelete",
    message: t("This variant will be permanently deleted."),
    header: t("Delete Variant"),
    icon: "fa fa-triangle-exclamation",
    rejectProps: { label: t("Cancel"), severity: "secondary", outlined: true },
    acceptProps: { label: t("Delete Variant"), severity: "danger" },
    accept: () => {
      if (props.mutationDisabled) return;
      emit("busy", true);
      router.delete(route("variant.destroy", { product: props.productId, variant: variant.id }), {
        onFinish: () => emit("busy", false),
      });
    },
  });
};
</script>

<template>
  <Card>
    <template #title>
      <div class="flex flex-wrap items-center justify-between gap-2">
        <div class="relative flex items-center gap-1">
          <span id="variants-title" tabindex="-1">{{ t("Variants") }}</span>
          <div v-if="disabled" @mouseenter="helpHovered = true; helpDismissed = false" @mouseleave="helpHovered = false" @keydown.esc.stop="dismissHelp">
            <Button icon="fa fa-circle-question" text rounded severity="secondary" class="min-h-11 min-w-11 !text-surface-700 dark:!text-surface-200" :aria-label="t('Variant guidance')" :aria-expanded="helpVisible" :aria-describedby="helpVisible ? 'variant-guidance' : undefined" @focus="helpFocused = true; helpDismissed = false" @blur="helpFocused = false; helpPinned = false" @click="helpPinned = !helpPinned; helpDismissed = false" />
            <div v-if="helpVisible" id="variant-guidance" role="tooltip" class="absolute left-0 top-full z-10 w-64 max-w-[min(16rem,80vw)] rounded-md border border-surface-200 bg-surface-0 p-3 text-sm font-normal text-surface-700 dark:border-surface-700 dark:bg-surface-800 dark:text-surface-200">{{ t("Confirm options to manage variants") }}</div>
          </div>
        </div>
        <div class="flex flex-wrap gap-2">
          <Button
            v-if="canGenerateVariants"
            v-can="'product.edit'"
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
            v-can="'product.edit'"
            id="add-variant-opener"
            :label="t('Add Variant')"
            icon="fa fa-plus"
            size="small"
            :disabled="disabled || mutationDisabled"
            :aria-expanded="showPicker"
            @click="openPicker"
          />
        </div>
      </div>
    </template>
    <template #content>
      <VariantCombinationPicker v-if="showPicker" v-can="'product.edit'" :options="options" :variants="variants" :pending="pending" :disabled="disabled || mutationDisabled" @toggle="emit('toggle', $event)" @cancel="closePicker" />
      <div class="flex flex-col md:hidden">
        <ul v-if="rows.length" class="m-0 list-none divide-y divide-surface-200 p-0 dark:divide-surface-700">
        <li v-for="row in rows" :key="row.key" class="flex min-w-0 flex-col gap-1 py-3">
          <div class="flex min-w-0 items-start gap-2">
            <div class="flex min-w-0 flex-1 flex-wrap gap-1">
              <template v-if="row.kind === 'pending'">
                <span v-for="value in row.pending.values" :key="value.valueId" class="max-w-full rounded-md border border-surface-200 px-2 py-1 text-sm [overflow-wrap:anywhere] dark:border-surface-700">{{ value.optionLabel }}: {{ value.valueLabel }}</span>
              </template>
              <Tag v-else-if="isDefaultVariant(row.variant)" :value="t('Default')" severity="secondary" />
              <template v-else>
                <span v-for="value in row.variant.values" :key="value.id" class="max-w-full rounded-md border border-surface-200 px-2 py-1 text-sm [overflow-wrap:anywhere] dark:border-surface-700">{{ value.option_name }}: {{ value.value }}</span>
              </template>
            </div>
          </div>
          <div class="flex min-w-0 flex-wrap items-center gap-x-3 gap-y-1 text-sm text-surface-600 dark:text-surface-300">
            <Tag v-if="row.kind === 'pending'" :value="t('Pending save')" severity="secondary" />
            <template v-else>
              <Tag :value="statusLabel(row.variant.status)" :severity="row.variant.status === 'archived' ? 'secondary' : statusSeverity(row.variant.status)" />
              <span class="whitespace-nowrap">{{ t("Price") }}: {{ row.variant.price }}</span>
              <span class="whitespace-nowrap">{{ t("Stock") }}: {{ row.variant.stock }}</span>
            </template>
          </div>
          <template v-if="row.kind === 'pending'">
            <small v-for="(error, index) in pendingErrors[row.pending.key] || []" :key="index" role="alert" class="text-red-700 [overflow-wrap:anywhere] dark:text-red-300">{{ error }}</small>
          </template>
          <Button v-if="row.kind === 'pending'" v-can="'product.edit'" :label="t('Remove')" icon="fa fa-trash" text severity="danger" size="small" class="min-h-11 w-28 shrink-0 self-end !justify-start" :pt="{ label: { class: 'text-red-700 dark:text-red-300' } }" :disabled="mutationDisabled" :aria-label="`${t('Remove from draft')}: ${row.pending.values.map((value) => `${value.optionLabel}: ${value.valueLabel}`).join(', ')}`" @click="removePending(row.pending.key, $event)" />
          <Button v-else-if="!isDefaultVariant(row.variant)" v-can="'product.delete'" :label="t('Delete')" icon="fa fa-trash" text severity="danger" size="small" class="min-h-11 w-28 shrink-0 self-end !justify-start" :pt="{ label: { class: 'text-red-700 dark:text-red-300' } }" :disabled="mutationDisabled" :aria-label="`${t('Delete Variant')}: ${row.variant.values?.map((value) => `${value.option_name}: ${value.value}`).join(', ') || row.variant.id}`" @click="onDeleteVariant(row.variant)" />
        </li>
        </ul>
        <div v-if="!rows.length" class="py-4 text-center text-surface-500 dark:text-surface-400">{{ t("No variants yet. Add options and generate variants.") }}</div>
      </div>
      <div class="hidden md:block">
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
        <Column :header="t('Price')">
          <template #body="{ data }: { data: VariantRow }">{{ data.kind === 'saved' ? data.variant.price : '—' }}</template>
        </Column>
        <Column :header="t('Stock')">
          <template #body="{ data }: { data: VariantRow }">{{ data.kind === 'saved' ? data.variant.stock : '—' }}</template>
        </Column>
        <Column :header="t('Status')">
          <template #body="{ data }: { data: VariantRow }">
            <Tag v-if="data.kind === 'saved'" :value="statusLabel(data.variant.status)" :severity="statusSeverity(data.variant.status)" />
            <Tag v-else :value="t('Pending save')" severity="secondary" />
          </template>
        </Column>
        <Column :header="t('Actions')" class="w-40">
          <template #body="{ data }: { data: VariantRow }">
            <div class="flex items-center gap-1">
              <Button
                v-if="data.kind === 'pending'"
                v-can="'product.edit'"
                icon="fa fa-trash"
                text
                rounded
                severity="danger"
                size="large"
                :disabled="mutationDisabled"
                :aria-label="`${t('Remove from pending')}: ${data.pending.values.map((value) => `${value.optionLabel}: ${value.valueLabel}`).join(', ')}`"
                @click="removePending(data.pending.key, $event)"
              />
              <Button
                v-else-if="!isDefaultVariant(data.variant)"
                v-can="'product.delete'"
                icon="fa fa-trash"
                text
                rounded
                severity="danger"
                size="large"
                :disabled="mutationDisabled"
                :aria-label="`${t('Delete Variant')}: ${data.variant.values?.map((value) => `${value.option_name}: ${value.value}`).join(', ') || data.variant.id}`"
                @click="onDeleteVariant(data.variant)"
              />
            </div>
          </template>
        </Column>
        <template #empty>
          <div class="py-4 text-center text-surface-500 dark:text-surface-400">{{ t("No variants yet. Add options and generate variants.") }}</div>
        </template>
      </DataTable>
      </div>

      <ConfirmDialog group="variantDelete" />
    </template>
  </Card>
</template>
