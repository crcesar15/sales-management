<script setup lang="ts">
import AppLayout from "@layouts/admin.vue";
import ReceptionOrderForm from "../Components/ReceptionOrderForm.vue";
import type { ReceptionOrderResponse } from "@/Types/reception-order-types";

defineOptions({ layout: AppLayout });

const props = defineProps<{
  receptionOrder: ReceptionOrderResponse;
  stores: Array<{ id: number; name: string }>;
}>();
</script>

<template>
  <ReceptionOrderForm v-bind="props" />
</template>
