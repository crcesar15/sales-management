<script setup lang="ts">
import { Button, Column, DataTable, Dialog, Tag, type DataTableSortEvent } from "primevue";
import { computed, nextTick, shallowRef, useTemplateRef, watch } from "vue";
import { useI18n } from "vue-i18n";
import { useAuth } from "@composables/useAuth";
import type { CustomerResponse } from "@/Types/customer-types";

const props = defineProps<{
  rows: CustomerResponse[];
  compact: boolean;
  orderBy: string;
  direction: string;
  deleting: boolean;
  columns: readonly { field: keyof CustomerResponse; label: string }[];
}>();
const emit = defineEmits<{
  sort: [field: string, direction: string];
  edit: [customer: CustomerResponse];
  delete: [customer: CustomerResponse];
  focusResults: [];
}>();
const { t } = useI18n();
const { can } = useAuth();
const wrapper = useTemplateRef<HTMLElement>("wrapper");
const canEdit = computed(() => can("customer.edit"));
const canDelete = computed(() => can("customer.delete"));
const supportingFacts = computed(() => props.columns.filter(({ field }) => field !== "tax_id_name" && field !== "status"));
const sheetCustomerId = shallowRef<number>();
const sheetCustomer = computed(() => props.rows.find(row => row.id === sheetCustomerId.value));
const sheetOpen = shallowRef(false);
let confirmAfterClose = false;
const sheetStyle = { width: "100%", maxHeight: "calc(100dvh - 1rem)", margin: "0", borderBottomLeftRadius: "0", borderBottomRightRadius: "0" };
const closeButtonProps = computed(() => ({ severity: "secondary", text: true, rounded: true, class: "min-h-11 min-w-11", "aria-label": t("Close") }));

function sortTable({ sortField, sortOrder }: DataTableSortEvent) {
  if (typeof sortField === "string" && props.columns.some(({ field }) => field === sortField)) {
    emit("sort", sortField, sortOrder === -1 ? "desc" : "asc");
  }
}

function showActions(customer: CustomerResponse) {
  sheetCustomerId.value = customer.id;
  sheetOpen.value = true;
}

function chooseDelete() {
  confirmAfterClose = true;
  sheetOpen.value = false;
}

function dismissActions() {
  const id = sheetCustomerId.value;
  const customer = sheetCustomer.value;
  const confirm = confirmAfterClose;
  confirmAfterClose = false;
  sheetCustomerId.value = undefined;
  nextTick(() => {
    const trigger = wrapper.value?.querySelector<HTMLButtonElement>(`#customer-list-${props.compact ? 'more' : 'delete'}-${id}`);
    if (trigger) trigger.focus();
    else emit("focusResults");
    if (confirm && customer && canDelete.value) emit("delete", customer);
  });
}

watch([() => props.compact, sheetCustomer, canDelete], ([compact, customer, allowed]) => {
  if (!compact || !customer || !allowed) {
    confirmAfterClose = false;
    sheetOpen.value = false;
  }
});
</script>

<template>
  <div ref="wrapper" class="min-w-0">
    <DataTable
      v-if="!compact" :value="rows" data-key="id" lazy resizable-columns
      :sort-field="orderBy" :sort-order="direction === 'desc' ? -1 : 1"
      :pt="{ table: { class: 'w-full table-fixed' } }" @sort="sortTable"
    >
      <Column
        v-for="{ field, label } in columns" :key="field" :field="field" :header="t(label)" sortable
        class="wrap-anywhere" :class="field === 'tax_id_name' || field === 'email' ? 'w-[16%]' : field === 'status' ? 'w-24' : undefined"
        :pt="{ columnHeaderContent: { class: 'min-w-0 flex-wrap gap-y-1' }, columnTitle: { class: 'min-w-0 whitespace-normal wrap-anywhere' }, sort: { class: 'shrink-0' } }"
      >
        <template #body="{ data }">
          <Tag v-if="field === 'status'" :value="t(data.status === 'active' ? 'Active' : 'Inactive')" :severity="data.status === 'active' ? 'success' : 'warn'" />
          <span v-else class="block whitespace-normal wrap-anywhere" :class="{ 'font-semibold': field === 'tax_id_name' }">{{ data[field] || '—' }}</span>
        </template>
      </Column>
      <Column :header="t('Sales Orders')" class="w-24" :pt="{ columnHeaderContent: 'justify-end text-right', columnTitle: 'min-w-0 whitespace-normal wrap-anywhere' }">
        <template #body="{ data }"><div class="text-right tabular-nums">{{ data.sales_orders_count ?? 0 }}</div></template>
      </Column>
      <Column v-if="canEdit || canDelete" :header="t('Actions')" :class="canEdit && canDelete ? 'w-32' : 'w-24'">
        <template #body="{ data }">
          <div class="flex items-center gap-1">
            <Button
              v-can="'customer.edit'" v-tooltip.top="t('Edit')" :aria-label="t('Edit: {name}', { name: data.tax_id_name })"
              icon="fa fa-edit" severity="secondary" text rounded size="large" class="min-h-11 min-w-11"
              :disabled="deleting" @click="emit('edit', data)"
            />
            <Button
              v-can="'customer.delete'" v-tooltip.top="t('Delete')" :id="`customer-list-delete-${data.id}`"
              :aria-label="t('Delete: {name}', { name: data.tax_id_name })" icon="fa fa-trash"
              severity="danger" text rounded size="large" class="desktop-delete min-h-11 min-w-11"
              :disabled="deleting" @click="emit('delete', data)"
            />
          </div>
        </template>
      </Column>
    </DataTable>
    <ul v-else role="list" class="m-0 list-none divide-y divide-surface-300 border-y border-surface-300 p-0 dark:divide-surface-700 dark:border-surface-700">
      <li v-for="customer in rows" :key="customer.id" class="grid gap-2 py-3">
        <div class="flex items-center justify-between gap-2">
          <h2 class="!m-0 min-w-0 flex-1 wrap-anywhere !text-base !font-semibold">{{ customer.tax_id_name }}</h2>
          <div v-if="canEdit || canDelete" class="flex shrink-0 gap-1">
            <Button
              v-can="'customer.edit'" v-tooltip.top="t('Edit')" :aria-label="t('Edit: {name}', { name: customer.tax_id_name })"
              icon="fa fa-edit" severity="secondary" text rounded size="large" class="min-h-11 min-w-11"
              :disabled="deleting" @click="emit('edit', customer)"
            />
            <Button
              v-if="canDelete" v-can="'customer.delete'" v-tooltip.top="t('More actions')" :id="`customer-list-more-${customer.id}`"
              :aria-label="t('More actions: {name}', { name: customer.tax_id_name })" :aria-expanded="sheetOpen && sheetCustomerId === customer.id"
              :aria-controls="sheetOpen && sheetCustomerId === customer.id ? 'customer-list-actions' : undefined"
              aria-haspopup="dialog" icon="fa fa-ellipsis" severity="secondary" text rounded size="large" class="min-h-11 min-w-11"
              :disabled="deleting" @click="showActions(customer)"
            />
          </div>
        </div>
        <dl class="m-0 grid grid-cols-[auto_minmax(0,1fr)] items-start gap-x-3 gap-y-1 wrap-anywhere text-sm">
          <template v-for="{ field, label } in supportingFacts" :key="field">
            <dt class="text-surface-600 dark:text-surface-300">{{ t(label) }}</dt>
            <dd class="m-0 text-right">{{ customer[field] || '—' }}</dd>
          </template>
          <dt class="text-surface-600 dark:text-surface-300">{{ t('Status') }}</dt>
          <dd class="m-0 text-right">
            <Tag :value="t(customer.status === 'active' ? 'Active' : 'Inactive')" :severity="customer.status === 'active' ? 'success' : 'warn'" />
          </dd>
          <dt class="text-surface-600 dark:text-surface-300">{{ t('Sales Orders') }}</dt>
          <dd class="m-0 text-right tabular-nums">{{ customer.sales_orders_count ?? 0 }}</dd>
        </dl>
      </li>
    </ul>
    <Dialog
      v-if="sheetCustomerId !== undefined" id="customer-list-actions" v-model:visible="sheetOpen" :header="sheetCustomer?.tax_id_name"
      :style="sheetStyle" :close-button-props="closeButtonProps" :pt="{ title: { class: 'min-w-0 wrap-anywhere' } }"
      position="bottom" modal :draggable="false" @after-hide="dismissActions"
    >
      <p v-if="sheetCustomer" class="!m-0 wrap-anywhere">{{ t('Tax ID') }}: {{ sheetCustomer.tax_id }}</p>
      <div v-if="sheetCustomer && canDelete" class="mt-4 flex flex-col gap-2 border-t border-surface-300 pt-4 dark:border-surface-700">
        <Button
          v-can="'customer.delete'" :label="t('Delete')" icon="fa fa-trash" severity="danger" outlined class="min-h-12 w-full"
          @click="chooseDelete"
        />
      </div>
    </Dialog>
  </div>
</template>

<style scoped>
.desktop-delete:not(:hover, :focus-visible, :active) {
  color: var(--p-button-text-secondary-color);
}
</style>
