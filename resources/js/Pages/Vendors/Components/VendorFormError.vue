<script setup lang="ts">
defineProps<{ id: string; message?: string }>();
</script>

<template>
  <p v-if="message" :id="id" class="m-0 flex items-baseline gap-2 text-sm text-red-700 dark:text-red-300">
    <i class="fa fa-circle-exclamation" aria-hidden="true" />
    <span class="min-w-0 wrap-anywhere">{{ message }}</span>
  </p>
</template>
