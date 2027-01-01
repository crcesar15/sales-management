<script setup lang="ts">
import AppLayout from "@layouts/admin.vue";
import type { RawPermission } from "@app-types/permission-types";
import RoleEditor, { type RoleEditorUser } from "../Components/RoleEditor.vue";

defineOptions({ layout: AppLayout });
defineProps<{ availablePermissions: RawPermission[]; availableUsers: RoleEditorUser[] }>();
</script>

<template>
  <RoleEditor :available-permissions="availablePermissions" :available-users="availableUsers" />
</template>
