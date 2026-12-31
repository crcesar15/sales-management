<script setup lang="ts">
import AppLayout from "@layouts/admin.vue";
import VendorForm from "../Components/VendorForm.vue";
import { route } from "ziggy-js";
import type { VendorResponse } from "@/Types/vendor-types";

defineOptions({ layout: AppLayout });

const props = defineProps<{ vendor: VendorResponse }>();
</script>

<template>
  <VendorForm
    :key="props.vendor.id" :vendor="props.vendor" :submit-url="route('vendors.update', props.vendor.id)"
    :catalog-url="route('vendors.catalog', props.vendor.id)" method="put"
  />
</template>
