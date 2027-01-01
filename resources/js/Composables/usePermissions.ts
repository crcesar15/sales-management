import { computed, shallowRef } from "vue";
import { useI18n } from "vue-i18n";
import type { RawPermission, PermissionItem, PermissionCategoryRow } from "@app-types/permission-types";

export type RolePermissionCategoryRow = PermissionCategoryRow & { categoryLabel: string };

export function usePermissions(rawPermissions: RawPermission[], initiallyEnabled: string[] = []) {
  const { t, te } = useI18n();
  const roleLabel = (kind: "category" | "action", value: string, fallback: string) => {
    const key = `Role permission ${kind}: ${value}`;
    return t(te(key) ? key : fallback);
  };
  const searchQuery = shallowRef("");
  const initial = new Set(initiallyEnabled);
  const selected = shallowRef(initial);

  const matrix = computed(() => {
    const grouped = new Map<string, PermissionItem[]>();
    for (const permission of rawPermissions) {
      const action = permission.name.split(".").slice(1).join(".") || permission.name;
      const displayName = permission.name === "product.manage"
        ? t("Manage product catalog")
        : roleLabel("action", action, action.charAt(0).toUpperCase() + action.slice(1));
      const items = grouped.get(permission.category) ?? [];
      items.push({ ...permission, displayName, enabled: selected.value.has(permission.name) });
      grouped.set(permission.category, items);
    }
    return Array.from(grouped, ([category, permissions]): RolePermissionCategoryRow => ({
      category, categoryLabel: roleLabel("category", category, category), permissions,
    }));
  });
  const filteredMatrix = computed(() => {
    const query = searchQuery.value.trim().toLocaleLowerCase();
    if (!query) return matrix.value;
    const matches = (value: string) => value.toLocaleLowerCase().includes(query);
    return matrix.value.flatMap(row => {
      if (matches(row.category) || matches(row.categoryLabel)) return [row];
      const permissions = row.permissions.filter(item => matches(item.name) || matches(item.displayName));
      return permissions.length ? [{ ...row, permissions }] : [];
    });
  });

  const enabledPermissionNames = computed(() => rawPermissions.filter(item => selected.value.has(item.name)).map(item => item.name));
  const changed = computed(() => selected.value.size !== initial.size || [...selected.value].some(name => !initial.has(name)));

  function setPermissions(names: string[], enabled: boolean) {
    const next = new Set(selected.value);
    for (const name of names) {
      if (enabled) next.add(name);
      else next.delete(name);
    }
    selected.value = next;
  }

  return { searchQuery, matrix, filteredMatrix, enabledPermissionNames, changed, setPermissions };
}
