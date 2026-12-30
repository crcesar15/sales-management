import { toTypedSchema } from "@vee-validate/yup";
import Decimal from "decimal.js";
import { useForm } from "vee-validate";
import { computed, ref, watch } from "vue";
import { useI18n } from "vue-i18n";
import { object, string } from "yup";
import type { QrClosureSubmission, ReviewedShiftClosing } from "@app-types/cash-register-types";

const QrDecimal = Decimal.clone({ precision: 40 });

export function useQrClosureReview(review: () => ReviewedShiftClosing | null) {
  const { t } = useI18n();
  const receipts = computed(() => review()?.qr_receipts ?? []);
  const attested = ref(false);
  const reasons = ref<Record<number, string>>({});
  const totalSchema = string().trim().max(32, t("Enter a QR total of at most 32 characters."))
    .matches(/^(?:\d+(?:[.,]\d{1,6})?|[.,]\d{1,6})$/, {
      message: t("Enter a non-negative amount with up to six decimal places."),
      excludeEmptyString: true,
    });
  const { defineField, errors, resetForm, setFieldError, validateField } = useForm({
    validationSchema: toTypedSchema(object({ confirmed_total: totalSchema })),
    initialValues: { confirmed_total: "" },
  });
  const [confirmedTotal] = defineField("confirmed_total", { validateOnModelUpdate: false });
  const totalError = computed(() => errors.value.confirmed_total);
  const totalValid = computed(() => totalSchema.isValidSync(confirmedTotal.value));
  const enteredTotal = computed(() => (confirmedTotal.value ?? "").trim().replace(",", "."));
  const expectedTotal = computed(() => receipts.value
    .reduce((total, receipt) => total.plus(receipt.received_amount), new QrDecimal(0)));
  const totalDifference = computed(() => !enteredTotal.value || !totalValid.value
    ? null : new QrDecimal(enteredTotal.value).minus(expectedTotal.value));
  const hasTotalDifference = computed(() => totalDifference.value !== null && !totalDifference.value.isZero());

  watch(confirmedTotal, () => {
    attested.value = false;
    if (totalError.value) void validateField("confirmed_total");
  });

  function validateTotal(): void {
    void validateField("confirmed_total");
  }

  function setTotalError(message: string): void {
    setFieldError("confirmed_total", message);
  }

  let previousAmounts = new Map<number, string>();
  function resetQrReview(): void {
    previousAmounts.clear();
    attested.value = false;
    reasons.value = {};
    resetForm({ values: { confirmed_total: "" } });
  }

  watch(review, (current) => {
    // Never carry a confirmation into a fresh token or the other closure path.
    attested.value = false;
    if (!current) return;

    const nextReceipts = current.qr_receipts ?? [];
    if (nextReceipts.length !== previousAmounts.size
      || nextReceipts.some(({ receipt_id, received_amount }) => previousAmounts.get(receipt_id) !== received_amount)) {
      resetForm({ values: { confirmed_total: "" } });
    }
    reasons.value = Object.fromEntries(nextReceipts.flatMap(({ receipt_id, received_amount }) => {
      const reason = reasons.value[receipt_id];
      return reason !== undefined && previousAmounts.get(receipt_id) === received_amount ? [[receipt_id, reason]] : [];
    }));
    previousAmounts = new Map(nextReceipts.map(({ receipt_id, received_amount }) => [receipt_id, received_amount]));
  });

  const pending = computed(() => receipts.value.flatMap(({ receipt_id }) => {
    const reason = reasons.value[receipt_id];
    return reason === undefined ? [] : [{ receipt_id, reason: reason.trim() }];
  }));
  const hasPending = computed(() => pending.value.length > 0);
  const ready = computed(() => !receipts.value.length
    || (attested.value && totalValid.value && !totalError.value && pending.value.every(({ reason }) => !!reason)));
  const payload = computed<QrClosureSubmission | undefined>(() => receipts.value.length && ready.value
    ? {
      attested: true,
      pending: pending.value,
      ...(enteredTotal.value ? { confirmed_total: enteredTotal.value } : {}),
    } : undefined);

  return {
    receipts, attested, reasons, hasPending, ready, payload, confirmedTotal, totalError, validateTotal, setTotalError,
    expectedQrTotal: computed(() => expectedTotal.value.toFixed()),
    qrTotalDifference: computed(() => totalDifference.value?.toFixed() ?? null),
    hasTotalDifference, resetQrReview,
  };
}
