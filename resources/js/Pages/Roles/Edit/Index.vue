<script setup lang="ts">
import AppLayout from "@layouts/admin.vue";
import type { RawPermission } from "@app-types/permission-types";
import type { RoleResponse } from "@app-types/role-types";
import RoleEditor, { type RoleEditorUser } from "../Components/RoleEditor.vue";

defineOptions({ layout: AppLayout });
defineProps<{
  role: RoleResponse;
  permissions: string[];
  availablePermissions: RawPermission[];
  availableUsers: RoleEditorUser[];
  assignedUsers: RoleEditorUser[];
}>();
</script>

<template>
  <RoleEditor
    :key="role.id"
    :role="role"
    :permissions="permissions"
    :available-permissions="availablePermissions"
    :available-users="availableUsers"
    :assigned-users="assignedUsers"
  />
</template>
