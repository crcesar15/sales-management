<script setup lang="ts">
import { Checkbox, InputText, Textarea } from "primevue";
import { useId } from "vue";
import { useI18n } from "vue-i18n";
import { useCurrencyFormatter } from "@composables/useCurrencyFormatter";
import ShiftAmount from "@pages/CashRegisterShifts/Components/ShiftAmount.vue";
import type { QrClosureReceipt } from "@app-types/cash-register-types";

const props = defineProps<{
  receipts: QrClosureReceipt[];
  disabled: boolean;
  expectedTotal: string;
  totalDifference: string | null;
  totalError?: string;
}>();
const emit = defineEmits<{ "total-blur": [] }>();
const confirmedTotal = defineModel<string | undefined>("confirmedTotal", { required: true });
const attested = defineModel<boolean>("attested", { required: true });
const reasons = defineModel<Record<number, string>>("reasons", { required: true });
const showIncidentsInitially = Object.keys(reasons.value).length > 0;
const { t } = useI18n();
const { currencyCode } = useCurrencyFormatter();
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
      {{ t("Compare the expected QR total with what the account or provider confirms for this shift.") }}
    </p>
    <dl class="m-0 grid grid-cols-[minmax(0,1fr)_minmax(0,1fr)] gap-2 wrap-anywhere tabular-nums [&>dd]:m-0 [&>dd]:text-end [&>dd]:font-semibold">
      <dt>{{ t("Expected QR total") }}</dt>
      <dd><ShiftAmount :amount="props.expectedTotal" /></dd>
      <template v-if="props.totalDifference !== null">
        <dt>{{ t("QR difference") }}</dt>
        <dd><ShiftAmount :amount="props.totalDifference" /></dd>
      </template>
    </dl>
    <div class="grid min-w-0 gap-1">
      <label class="font-medium" :for="`${id}-confirmed-total`">{{ t("Confirmed QR total") }} ({{ currencyCode }}, {{ t("Optional") }})</label>
      <InputText
        :id="`${id}-confirmed-total`" v-model="confirmedTotal" class="min-h-11 w-full min-w-0 tabular-nums"
        inputmode="decimal" autocomplete="off" :disabled="props.disabled" :invalid="!!props.totalError"
        :aria-invalid="props.totalError ? true : undefined"
        :aria-describedby="props.totalError ? `${id}-total-help ${id}-total-error` : `${id}-total-help`"
        @blur="emit('total-blur')"
      />
      <small :id="`${id}-total-help`" class="text-surface-700 dark:text-surface-300">
        {{ t("Enter the confirmed total to record it without assigning any difference to a receipt.") }}
      </small>
      <small v-if="props.totalError" :id="`${id}-total-error`" class="text-red-700 dark:text-red-300">
        <i class="fa fa-circle-exclamation mr-1" aria-hidden="true" /> {{ props.totalError }}
      </small>
    </div>
    <details :open="showIncidentsInitially">
      <summary class="min-h-11 cursor-pointer py-3 font-semibold text-primary focus-visible:outline-2 focus-visible:outline-primary">
        {{ t("Review individual QR receipts") }}
      </summary>
      <p class="mb-2 mt-0 text-sm text-surface-700 dark:text-surface-300">
        {{ t("Mark a receipt only if you can identify it as unresolved.") }}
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
    </details>
    <div class="flex min-h-11 items-center gap-2 border-t border-surface-200 pt-2 dark:border-surface-700">
      <Checkbox v-model="attested" :input-id="`${id}-attested`" binary :disabled="props.disabled" />
      <label class="flex min-h-11 items-center" :for="`${id}-attested`">
        {{ t("I compared the QR receipts with the account or provider.") }}
      </label>
    </div>
  </fieldset>
</template>
