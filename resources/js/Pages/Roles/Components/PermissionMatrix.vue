<script setup lang="ts">
import { computed } from "vue";
import { Card, Checkbox, IconField, InputIcon, InputText } from "primevue";
import { useI18n } from "vue-i18n";
import type { PermissionItem } from "@app-types/permission-types";
import type { RolePermissionCategoryRow } from "@composables/usePermissions";

const props = defineProps<{
  matrix: RolePermissionCategoryRow[];
  visibleRows: RolePermissionCategoryRow[];
  disabled: boolean;
  error?: string;
  lockedPermissions: ReadonlySet<string>;
}>();
const emit = defineEmits<{ change: [names: string[], enabled: boolean] }>();
const searchQuery = defineModel<string>("searchQuery", { required: true });
const { t } = useI18n();

const allItems = computed(() => props.matrix.flatMap(row => row.permissions));
const visibleItems = computed(() => props.visibleRows.flatMap(row => row.permissions));
const selectedCount = computed(() => allItems.value.filter(item => item.enabled).length);
const filtering = computed(() => searchQuery.value.trim() !== "");
const globalLabel = computed(() => t(filtering.value ? "All permissions (including hidden)" : "All permissions"));
const bulkActions = computed(() => [
  { id: "role-permissions-all", label: globalLabel.value, items: allItems.value },
  ...(filtering.value ? [{ id: "role-permissions-visible", label: t("Select visible permissions"), items: visibleItems.value }] : []),
]);

const editable = (items: PermissionItem[]) => items.filter(item => !props.lockedPermissions.has(item.name));
const allSelected = (items: PermissionItem[]) => items.length > 0 && items.every(item => item.enabled);
const partiallySelected = (items: PermissionItem[]) => !allSelected(items) && items.some(item => item.enabled);
const changeSelection = (items: PermissionItem[], enabled: boolean) => emit("change", editable(items).map(item => item.name), enabled);
</script>

<template>
  <Card>
    <template #title><h2 class="m-0 text-xl font-semibold">{{ t('Permissions') }}</h2></template>
    <template #content>
      <div class="grid min-w-0 gap-3">
        <div class="grid gap-2">
          <label for="role-permissions-filter" class="font-medium">{{ t('Filter permissions') }}</label>
          <IconField>
            <InputIcon class="fa fa-search" />
            <InputText
              id="role-permissions-filter" v-model="searchQuery" fluid :invalid="!!error" :aria-invalid="!!error"
              :aria-describedby="error ? 'role-permissions-error' : undefined" class="min-w-0"
            />
          </IconField>
          <p v-if="error" id="role-permissions-error" role="alert" class="m-0 flex items-baseline gap-2 text-sm text-red-700 dark:text-red-300">
            <i class="fa fa-circle-exclamation" aria-hidden="true" />{{ error }}
          </p>
        </div>
        <p class="m-0 text-sm text-surface-600 dark:text-surface-300" role="status">
          {{ t('{selected} of {total} permissions selected', { selected: selectedCount, total: allItems.length }) }}
        </p>
        <div class="flex flex-wrap gap-x-5">
          <label v-for="action in bulkActions" :key="action.id" :for="action.id" class="flex min-h-11 items-center gap-2">
            <Checkbox
              :input-id="action.id" binary :model-value="allSelected(action.items)" :indeterminate="partiallySelected(action.items)"
              :disabled="disabled || !editable(action.items).length" @update:model-value="changeSelection(action.items, $event)"
            />
            <span>{{ action.label }}</span>
          </label>
        </div>
        <p v-if="!visibleRows.length" class="m-0 text-sm text-surface-600 dark:text-surface-300">
          {{ t(filtering ? 'No permissions match the filter.' : 'No permissions available.') }}
        </p>
        <div v-else class="divide-y divide-surface-200 border-t border-surface-200 dark:divide-surface-700 dark:border-surface-700">
          <section v-for="row in visibleRows" :key="row.category" class="min-w-0 py-3" :aria-labelledby="`role-category-${row.permissions[0].id}`">
            <h3 :id="`role-category-${row.permissions[0].id}`" class="m-0 font-semibold first-letter:uppercase">{{ row.categoryLabel }}</h3>
            <label :for="`role-bulk-${row.permissions[0].id}`" class="flex min-h-11 w-fit items-center gap-2">
              <Checkbox
                :input-id="`role-bulk-${row.permissions[0].id}`" binary :model-value="allSelected(row.permissions)"
                :indeterminate="partiallySelected(row.permissions)" :disabled="disabled || !editable(row.permissions).length" @update:model-value="changeSelection(row.permissions, $event)"
              />
              {{ t(filtering ? 'Select visible permissions in {category}' : 'Select all in {category}', { category: row.categoryLabel }) }}
            </label>
            <div class="flex flex-wrap gap-x-5">
              <div v-for="permission in row.permissions" :key="permission.id" :class="{ 'w-full': permission.name === 'product.manage' }">
                <label :for="`perm-${permission.name}`" class="flex min-h-11 w-fit items-center gap-2">
                  <Checkbox
                    :input-id="`perm-${permission.name}`" binary :model-value="permission.enabled" :disabled="disabled || lockedPermissions.has(permission.name)"
                    :pt="permission.name === 'product.manage' ? { input: { 'aria-describedby': 'product-manage-description' } } : undefined"
                    @update:model-value="emit('change', [permission.name], $event)"
                  />
                  <span class="wrap-anywhere">{{ permission.displayName }}</span>
                  <i v-if="lockedPermissions.has(permission.name)" class="fa fa-lock" aria-hidden="true" />
                </label>
                <p v-if="permission.name === 'product.manage'" id="product-manage-description" class="mb-2 mt-0 text-sm text-surface-600 dark:text-surface-300">
                  {{ t('Product management permission explanation') }}
                </p>
              </div>
            </div>
          </section>
        </div>
      </div>
    </template>
  </Card>
</template>
