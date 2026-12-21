<script setup lang="ts">
import Decimal from "decimal.js";
import { computed } from "vue";
import { useAuth } from "@composables/useAuth";
import { useCurrencyFormatter } from "@composables/useCurrencyFormatter";

const props = defineProps<{ amount: string | null }>();
const { currencySymbol } = useCurrencyFormatter();
const { getSetting } = useAuth();
const formatted = computed(() => {
  if (props.amount === null) return "---";
  const amount = new Decimal(props.amount);
  const precision = Number(getSetting("finance", "decimal_precision") ?? "2");
  return `${currencySymbol}${amount.toFixed(Math.max(precision, amount.decimalPlaces()))}`;
});
</script>

<template>
  <span>{{ formatted }}</span>
</template>
