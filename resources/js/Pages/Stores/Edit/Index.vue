<script setup lang="ts">
import AppLayout from "@layouts/admin.vue";
import StoreEditor from "../Form/StoreEditor.vue";
import type { EditableStore, StoreEditorUser } from "../Form/storeEditorFields";

defineOptions({ layout: AppLayout });
defineProps<{ store: EditableStore; availableUsers: StoreEditorUser[] }>();
</script>

<template>
  <StoreEditor :store="store" :available-users="availableUsers" />
</template>
