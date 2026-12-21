<script setup lang="ts">
defineProps<{
  id: string;
  message: string;
}>();
</script>

<template>
  <p :id="id" class="m-0 text-sm text-red-700 dark:text-red-300">
    <i class="fa fa-circle-exclamation" aria-hidden="true" /> {{ message }}
  </p>
</template>
