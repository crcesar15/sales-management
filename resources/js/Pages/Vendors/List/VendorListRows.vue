<script setup lang="ts">
import { Button, Column, DataTable, Dialog, Tag, type DataTableSortEvent } from "primevue";
import { computed, nextTick, shallowRef, useTemplateRef, watch } from "vue";
import { useI18n } from "vue-i18n";
import { useAuth } from "@composables/useAuth";
import type { VendorResponse } from "@/Types/vendor-types";
import { vendorColumns, vendorListMessages } from "./settings";

const props = defineProps<{
  rows: VendorResponse[];
  compact: boolean;
  orderBy: string;
  direction: "asc" | "desc";
  busy: boolean;
}>();
const emit = defineEmits<{
  sort: [field: string, direction: "asc" | "desc"];
  edit: [vendor: VendorResponse];
  products: [vendor: VendorResponse];
  delete: [vendor: VendorResponse];
  focusResults: [];
}>();
const { t } = useI18n({ useScope: "local", messages: vendorListMessages });
const { can } = useAuth();
const wrapper = useTemplateRef<HTMLElement>("wrapper");
const canEdit = computed(() => can("vendor.edit"));
const canDelete = (vendor: VendorResponse) => vendor.status !== "archived" && can("vendor.delete");
const hasAction = computed(() => canEdit.value || props.rows.some(canDelete));
const sheetId = shallowRef<number>();
const sheetVendor = computed(() => props.rows.find(({ id }) => id === sheetId.value));
const sheetOpen = shallowRef(false);
let selectedAction: "products" | "delete" | undefined;

const facts = vendorColumns.filter(({ field }) => field !== "fullname");
const statusLabels = { active: "Active", inactive: "Inactive", archived: "Archived" } as const;
const statusSeverity = { active: "success", inactive: "warn", archived: "secondary" } as const;
const columnWidths = {
  fullname: undefined, email: undefined, phone: "w-[14%]", status: "w-24",
  variants_count: "w-24", purchase_orders_count: "w-24",
};
const isCount = (field: (typeof vendorColumns)[number]["field"]) => field === "variants_count" || field === "purchase_orders_count";
const vendorValue = (vendor: VendorResponse, field: (typeof vendorColumns)[number]["field"]) => vendor[field] ?? (isCount(field) ? 0 : "—");

function sortTable({ sortField, sortOrder }: DataTableSortEvent) {
  if (typeof sortField === "string" && vendorColumns.some(({ field, sortable }) => field === sortField && sortable)) {
    emit("sort", sortField, sortOrder === -1 ? "desc" : "asc");
  }
}

function focusAction(id: number): boolean {
  const target = wrapper.value?.querySelector<HTMLButtonElement>(`[data-vendor-delete="${id}"]:not(:disabled)`)
    ?? wrapper.value?.querySelector<HTMLButtonElement>(`[data-vendor-return="${id}"]:not(:disabled)`);
  target?.focus();
  return !!target;
}

defineExpose({ focusAction });

function closeSheet(action: "products" | "delete") {
  selectedAction = action;
  sheetOpen.value = false;
}

async function afterSheet() {
  const id = sheetId.value;
  const vendor = sheetVendor.value;
  const action = selectedAction;
  sheetId.value = undefined;
  selectedAction = undefined;
  await nextTick();
  if (id === undefined || !focusAction(id)) emit("focusResults");
  if (!vendor || props.busy) return;
  if (action === "products" && canEdit.value) emit("products", vendor);
  if (action === "delete" && canDelete(vendor)) emit("delete", vendor);
}

watch(() => props.compact && !!sheetVendor.value && (canEdit.value || canDelete(sheetVendor.value)), (allowed) => {
  if (!allowed) {
    selectedAction = undefined;
    sheetOpen.value = false;
  }
});
</script>

<template>
  <div ref="wrapper" class="min-w-0">
    <DataTable
      v-if="!compact" :value="rows" data-key="id" lazy resizable-columns
      :sort-field="orderBy" :sort-order="direction === 'desc' ? -1 : 1"
      :pt="{ table: { class: 'w-full table-fixed', 'aria-label': t('Vendors') } }" @sort="sortTable"
    >
      <Column
        v-for="{ field, label, sortable } in vendorColumns" :key="field" :field="field" :header="t(label)"
        :sortable="sortable" :class="columnWidths[field]"
        :pt="{
          columnHeaderContent: { class: ['min-w-0 flex-wrap gap-y-1', isCount(field) ? 'justify-end text-right' : ''] },
          columnTitle: { class: 'min-w-0 whitespace-normal wrap-anywhere' }, sort: { class: 'shrink-0' },
        }"
      >
        <template #body="{ data }">
          <Tag v-if="field === 'status'" :value="t(statusLabels[(data as VendorResponse).status])" :severity="statusSeverity[(data as VendorResponse).status]" />
          <span v-else class="block whitespace-normal wrap-anywhere" :class="{ 'font-semibold': field === 'fullname', 'text-right tabular-nums': isCount(field) }">
            {{ vendorValue(data, field) }}
          </span>
        </template>
      </Column>
      <Column v-if="hasAction" :header="t('Actions')" :class="canEdit ? (can('vendor.delete') ? 'w-42' : 'w-32') : 'w-20'">
        <template #body="{ data }">
          <div class="flex items-center gap-1">
            <Button
              v-if="canEdit" v-can="'vendor.edit'" v-tooltip.top="t('Edit')"
              :aria-label="t('Edit: {name}', { name: data.fullname })" icon="fa fa-edit"
              severity="secondary" text rounded size="large" class="min-h-11 min-w-11"
              :disabled="busy" @click="emit('edit', data)"
            />
            <Button
              v-if="canEdit" v-can="'vendor.edit'" v-tooltip.top="t('Products')"
              :aria-label="t('vendorProducts', { name: data.fullname })" :data-vendor-return="data.id" icon="fa fa-table-list"
              severity="secondary" text rounded size="large" class="min-h-11 min-w-11"
              :disabled="busy" @click="emit('products', data)"
            />
            <Button
              v-if="canDelete(data)" v-can="'vendor.delete'" v-tooltip.top="t('Delete')"
              :aria-label="t('Delete: {name}', { name: data.fullname })" :data-vendor-delete="data.id" icon="fa fa-trash"
              severity="danger" text rounded size="large" class="desktop-delete min-h-11 min-w-11"
              :disabled="busy" @click="emit('delete', data)"
            />
          </div>
        </template>
      </Column>
    </DataTable>
    <ul v-else role="list" class="m-0 list-none divide-y divide-surface-300 border-y border-surface-300 p-0 dark:divide-surface-700 dark:border-surface-700">
      <li v-for="vendor in rows" :key="vendor.id" class="grid gap-2 py-3">
        <div class="flex items-center justify-between gap-2">
          <h2 class="!m-0 min-w-0 flex-1 wrap-anywhere !text-base !font-semibold">{{ vendor.fullname }}</h2>
          <div v-if="canEdit || canDelete(vendor)" class="flex shrink-0 gap-2">
            <Button
              v-if="canEdit" v-can="'vendor.edit'" v-tooltip.top="t('Edit')"
              :aria-label="t('Edit: {name}', { name: vendor.fullname })" icon="fa fa-edit"
              severity="secondary" text rounded size="large" class="min-h-11 min-w-11"
              :disabled="busy" @click="emit('edit', vendor)"
            />
            <Button
              v-can="['vendor.edit', 'vendor.delete']" v-tooltip.top="t('More actions')"
              :aria-label="t('More actions: {name}', { name: vendor.fullname })" :data-vendor-return="vendor.id"
              :aria-expanded="sheetOpen && sheetId === vendor.id"
              :aria-controls="sheetOpen && sheetId === vendor.id ? 'vendor-list-actions' : undefined"
              aria-haspopup="dialog" icon="fa fa-ellipsis" severity="secondary" text rounded size="large" class="min-h-11 min-w-11"
              :disabled="busy" @click="sheetId = vendor.id; sheetOpen = true"
            />
          </div>
        </div>
        <dl class="m-0 grid grid-cols-[minmax(0,max-content)_minmax(0,1fr)] items-start gap-x-3 gap-y-1 wrap-anywhere">
          <template v-for="{ field, label } in facts" :key="field">
            <dt class="text-sm text-surface-600 dark:text-surface-300">{{ t(label) }}</dt>
            <dd class="m-0 text-right" :class="{ 'tabular-nums': isCount(field) }">
              <Tag v-if="field === 'status'" :value="t(statusLabels[vendor.status])" :severity="statusSeverity[vendor.status]" />
              <template v-else>{{ vendorValue(vendor, field) }}</template>
            </dd>
          </template>
        </dl>
      </li>
    </ul>
    <Dialog
      v-if="sheetId !== undefined" id="vendor-list-actions" v-model:visible="sheetOpen" :header="sheetVendor?.fullname"
      :style="{ width: '100%', maxHeight: 'calc(100dvh - 1rem)', margin: '0', borderBottomLeftRadius: '0', borderBottomRightRadius: '0', paddingBottom: 'env(safe-area-inset-bottom)' }"
      :close-button-props="{ severity: 'secondary', text: true, rounded: true, class: 'min-h-11 min-w-11', 'aria-label': t('Close') }"
      :pt="{ title: { class: 'min-w-0 wrap-anywhere' } }" position="bottom" modal :draggable="false" @after-hide="afterSheet"
    >
      <template v-if="sheetVendor">
        <p class="!m-0 wrap-anywhere">{{ t('Status') }}: {{ t(statusLabels[sheetVendor.status]) }}</p>
        <div class="mt-4 flex flex-col gap-2 border-t border-surface-300 pt-4 dark:border-surface-700">
          <Button
            v-if="canEdit" v-can="'vendor.edit'" :label="t('Products')" icon="fa fa-table-list"
            severity="secondary" outlined class="min-h-12 w-full" :disabled="busy" @click="closeSheet('products')"
          />
          <Button
            v-if="canDelete(sheetVendor)" v-can="'vendor.delete'" :label="t('Delete')" icon="fa fa-trash"
            severity="danger" outlined class="min-h-12 w-full" :disabled="busy" @click="closeSheet('delete')"
          />
        </div>
      </template>
    </Dialog>
  </div>
</template>

<style scoped>
.desktop-delete:not(:hover, :focus-visible, :active) {
  color: var(--p-button-text-secondary-color);
}
</style>
