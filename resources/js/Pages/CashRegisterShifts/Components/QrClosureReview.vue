<script setup lang="ts">
import { Checkbox, Textarea } from "primevue";
import { useId } from "vue";
import { useI18n } from "vue-i18n";
import ShiftAmount from "@pages/CashRegisterShifts/Components/ShiftAmount.vue";
import type { QrClosureReceipt } from "@app-types/cash-register-types";

const props = defineProps<{ receipts: QrClosureReceipt[]; disabled: boolean }>();
const attested = defineModel<boolean>("attested", { required: true });
const reasons = defineModel<Record<number, string>>("reasons", { required: true });
const { t } = useI18n();
const id = useId();

function setPending(receiptId: number, pending: boolean): void {
  const draft = { ...reasons.value };
  if (pending) draft[receiptId] = "";
  else delete draft[receiptId];
  reasons.value = draft;
  attested.value = false;
}

function setReason(receiptId: number, reason?: string): void {
  reasons.value = { ...reasons.value, [receiptId]: reason ?? "" };
}
</script>

<template>
  <fieldset class="m-0 grid min-w-0 gap-2 rounded-md border border-surface-200 p-3 dark:border-surface-700" :disabled="props.disabled">
    <legend class="px-1 font-semibold">{{ t("Review QR receipts") }}</legend>
    <p class="m-0 text-sm text-surface-700 dark:text-surface-300">
      {{ t("Compare these receipts with the account and mark only those you cannot confirm.") }}
    </p>
    <ul class="m-0 grid list-none gap-3 p-0">
      <li v-for="receipt in props.receipts" :key="receipt.receipt_id" class="grid min-w-0 gap-2">
        <div class="flex flex-wrap justify-between gap-x-2">
          <span>{{ t("QR receipt #{id}", { id: receipt.receipt_id }) }}</span>
          <ShiftAmount :amount="receipt.received_amount" />
        </div>
        <div class="flex min-h-11 items-center gap-2">
          <Checkbox
            :input-id="`${id}-pending-${receipt.receipt_id}`" binary :model-value="reasons[receipt.receipt_id] !== undefined"
            :disabled="props.disabled" @update:model-value="setPending(receipt.receipt_id, $event === true)"
          />
          <label class="flex min-h-11 items-center" :for="`${id}-pending-${receipt.receipt_id}`">
            {{ t("Cannot confirm QR receipt #{id}", { id: receipt.receipt_id }) }}
          </label>
        </div>
        <div v-if="reasons[receipt.receipt_id] !== undefined" class="grid gap-1">
          <label class="text-sm font-medium" :for="`${id}-reason-${receipt.receipt_id}`">
            {{ t("Reason for pending QR receipt #{id} (required)", { id: receipt.receipt_id }) }}
          </label>
          <Textarea
            :id="`${id}-reason-${receipt.receipt_id}`" :model-value="reasons[receipt.receipt_id]" :disabled="props.disabled"
            :maxlength="1000" class="w-full" rows="2" aria-required="true" @update:model-value="setReason(receipt.receipt_id, $event)"
          />
        </div>
      </li>
    </ul>
    <div class="flex min-h-11 items-center gap-2 border-t border-surface-200 pt-2 dark:border-surface-700">
      <Checkbox v-model="attested" :input-id="`${id}-attested`" binary :disabled="props.disabled" />
      <label class="flex min-h-11 items-center" :for="`${id}-attested`">
        {{ t("I reviewed the QR receipts and marked all pending receipts.") }}
      </label>
    </div>
  </fieldset>
</template>
