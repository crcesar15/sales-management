<script setup lang="ts">
import AppLayout from "@layouts/admin.vue";
import VendorForm from "../Components/VendorForm.vue";
import { route } from "ziggy-js";

defineOptions({ layout: AppLayout });
</script>

<template>
  <VendorForm :submit-url="route('vendors.store')" method="post" />
</template>
