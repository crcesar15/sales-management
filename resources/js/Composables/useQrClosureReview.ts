import { computed, ref, watch } from "vue";
import type { QrClosureAttestation, ReviewedShiftClosing } from "@app-types/cash-register-types";

export function useQrClosureReview(review: () => ReviewedShiftClosing | null) {
  const receipts = computed(() => review()?.qr_receipts ?? []);
  const attested = ref(false);
  const reasons = ref<Record<number, string>>({});

  watch(review, (current, previous) => {
    // Never carry a confirmation into a fresh token or the other closure path.
    attested.value = false;
    const previousAmounts = new Map(previous?.qr_receipts?.map(({ receipt_id, received_amount }) => [receipt_id, received_amount]));
    reasons.value = Object.fromEntries((current?.qr_receipts ?? []).flatMap(({ receipt_id, received_amount }) => {
      const reason = reasons.value[receipt_id];
      return reason !== undefined && previousAmounts.get(receipt_id) === received_amount ? [[receipt_id, reason]] : [];
    }));
  });

  const pending = computed(() => receipts.value.flatMap(({ receipt_id }) => {
    const reason = reasons.value[receipt_id];
    return reason === undefined ? [] : [{ receipt_id, reason: reason.trim() }];
  }));
  const hasPending = computed(() => pending.value.length > 0);
  const ready = computed(() => !receipts.value.length || (attested.value && pending.value.every(({ reason }) => !!reason)));
  const payload = computed<QrClosureAttestation | undefined>(() => receipts.value.length && ready.value
    ? { attested: true, pending: pending.value } : undefined);

  return { receipts, attested, reasons, hasPending, ready, payload };
}
