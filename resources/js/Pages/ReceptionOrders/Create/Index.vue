<script setup lang="ts">
import AppLayout from "@layouts/admin.vue";
import ReceptionOrderForm from "../Components/ReceptionOrderForm.vue";
import type { ReceptionPurchase } from "../Components/receptionProducts";

defineOptions({ layout: AppLayout });

const props = defineProps<{
  purchaseOrders: ReceptionPurchase[];
  stores: Array<{ id: number; name: string }>;
}>();
</script>

<template>
  <ReceptionOrderForm v-bind="props" />
</template>
