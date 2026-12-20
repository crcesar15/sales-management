import Decimal from "decimal.js";
import { computed, type ComputedRef, type Ref } from "vue";
import type { SalesOrderPaymentForm } from "@/Types/sales-order-types";

export function usePaymentsTotals(
  payments: Ref<SalesOrderPaymentForm[]>,
  totalAmount: Ref<number> | ComputedRef<number>,
) {
  const total = computed(() => payments.value.reduce((sum, payment) => sum.plus(payment.amount), new Decimal(0)));
  const paymentsTotal = computed(() => total.value.toNumber());
  const shortfall = computed(() => new Decimal(totalAmount.value).minus(total.value));
  const paymentsShortfall = computed(() => shortfall.value.toNumber());
  const paymentsDifference = computed(() => shortfall.value.abs().toNumber());
  const isShortfall = computed(() => paymentsShortfall.value > 0);
  const isBalanced = computed(() => shortfall.value.isZero());

  function maximumPaymentAmount(index: number): number {
    // Add this row back to the difference to cap it against all other payments.
    return Decimal.max(0, shortfall.value.plus(payments.value[index].amount)).toNumber();
  }

  return { paymentsTotal, paymentsDifference, paymentsShortfall, isShortfall, isBalanced, maximumPaymentAmount };
}
