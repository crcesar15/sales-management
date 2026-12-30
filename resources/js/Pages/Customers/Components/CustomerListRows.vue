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
  archived: boolean;
  busy: boolean;
  columns: readonly { field: keyof CustomerResponse; label: string }[];
}>();
const emit = defineEmits<{
  sort: [field: string, direction: string];
  edit: [customer: CustomerResponse];
  archive: [customer: CustomerResponse];
  restore: [customer: CustomerResponse];
  focusResults: [];
}>();
const { t } = useI18n();
const { can } = useAuth();
const wrapper = useTemplateRef<HTMLElement>("wrapper");
const canEdit = computed(() => !props.archived && can("customer.edit"));
const canArchive = computed(() => !props.archived && can("customer.delete"));
const canRestore = computed(() => props.archived && can("customer.edit"));
const customerIdentity = (customer: CustomerResponse) => `${customer.tax_id_name} · ${customer.tax_id}`;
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

function chooseArchive() {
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
    if (id === undefined || !focusAction(id)) emit("focusResults");
    if (confirm && customer && canArchive.value && !props.busy) emit("archive", customer);
  });
}

function focusAction(id: number): boolean {
  const action = props.archived ? "restore" : props.compact ? "more" : "archive";
  const trigger = wrapper.value?.querySelector<HTMLButtonElement>(`#customer-list-${action}-${id}`);
  if (!trigger || trigger.disabled) return false;
  trigger.focus();
  return true;
}
defineExpose({ focusAction });

watch([() => props.compact, sheetCustomer, canArchive], ([compact, customer, allowed]) => {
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
      <Column v-if="canEdit || canArchive || canRestore" :header="t('Actions')" :class="canEdit && canArchive ? 'w-32' : 'w-24'">
        <template #body="{ data }">
          <div class="flex items-center gap-1">
            <Button
              v-if="canEdit" v-can="'customer.edit'" v-tooltip.top="t('Edit')" :aria-label="t('Edit: {name}', { name: data.tax_id_name })"
              icon="fa fa-edit" severity="secondary" text rounded size="large" class="min-h-11 min-w-11"
              :disabled="busy" @click="emit('edit', data)"
            />
            <Button
              v-if="canArchive" v-can="'customer.delete'" v-tooltip.top="t('Archive')" :id="`customer-list-archive-${data.id}`"
              :aria-label="t('Archive customer: {name}', { name: customerIdentity(data) })" icon="fa fa-box-archive"
              severity="danger" text rounded size="large" class="desktop-archive min-h-11 min-w-11"
              :disabled="busy" @click="emit('archive', data)"
            />
            <Button
              v-if="canRestore" v-can="'customer.edit'" :id="`customer-list-restore-${data.id}`" :label="t('Restore')"
              :aria-label="t('Restore customer: {name}', { name: customerIdentity(data) })"
              severity="secondary" text class="min-h-11 max-w-full wrap-anywhere" :disabled="busy" @click="emit('restore', data)"
            />
          </div>
        </template>
      </Column>
    </DataTable>
    <ul v-else role="list" class="m-0 list-none divide-y divide-surface-300 border-y border-surface-300 p-0 dark:divide-surface-700 dark:border-surface-700">
      <li v-for="customer in rows" :key="customer.id" class="grid gap-2 py-3">
        <div class="flex items-center justify-between gap-2">
          <h2 class="!m-0 min-w-0 flex-1 wrap-anywhere !text-base !font-semibold">{{ customer.tax_id_name }}</h2>
          <div v-if="canEdit || canArchive || canRestore" class="flex shrink-0 gap-1">
            <Button
              v-if="canEdit" v-can="'customer.edit'" v-tooltip.top="t('Edit')" :aria-label="t('Edit: {name}', { name: customer.tax_id_name })"
              icon="fa fa-edit" severity="secondary" text rounded size="large" class="min-h-11 min-w-11"
              :disabled="busy" @click="emit('edit', customer)"
            />
            <Button
              v-if="canArchive" v-can="'customer.delete'" v-tooltip.top="t('More actions')" :id="`customer-list-more-${customer.id}`"
              :aria-label="t('More actions: {name}', { name: customer.tax_id_name })" :aria-expanded="sheetOpen && sheetCustomerId === customer.id"
              :aria-controls="sheetOpen && sheetCustomerId === customer.id ? 'customer-list-actions' : undefined"
              aria-haspopup="dialog" icon="fa fa-ellipsis" severity="secondary" text rounded size="large" class="min-h-11 min-w-11"
              :disabled="busy" @click="showActions(customer)"
            />
            <Button
              v-if="canRestore" v-can="'customer.edit'" :id="`customer-list-restore-${customer.id}`" :label="t('Restore')"
              :aria-label="t('Restore customer: {name}', { name: customerIdentity(customer) })"
              severity="secondary" text class="min-h-11" :disabled="busy" @click="emit('restore', customer)"
            />
          </div>
        </div>
        <dl class="m-0 grid grid-cols-[auto_minmax(0,1fr)] items-start gap-x-3 gap-y-1 wrap-anywhere text-sm">
          <template v-for="{ field, label } in supportingFacts" :key="field">
            <dt class="text-surface-600 dark:text-surface-300">{{ t(label) }}</dt>
            <dd class="m-0 text-right">{{ customer[field] || '—' }}</dd>
          </template>
          <dt class="text-surface-600 dark:text-surface-300">{{ t(archived ? 'Previous status' : 'Status') }}</dt>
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
      <div v-if="sheetCustomer && canArchive" class="mt-4 flex flex-col gap-2 border-t border-surface-300 pt-4 dark:border-surface-700">
        <Button
          v-can="'customer.delete'" :label="t('Archive')" icon="fa fa-box-archive" severity="danger" outlined class="min-h-12 w-full"
          :disabled="busy" @click="chooseArchive"
        />
      </div>
    </Dialog>
  </div>
</template>

<style scoped>
.desktop-archive:not(:hover, :focus-visible, :active) {
  color: var(--p-button-text-secondary-color);
}
</style>
