import type Decimal from "decimal.js";
import { computed, type Ref } from "vue";
import type { SalesOrderPaymentForm } from "@/Types/sales-order-types";
import { MAX_AMOUNT, saleAmount, saleDecimal } from "@/Utils/salesOrderTotals";
import { collectionQuote } from "@/Utils/collectionQuote";

export function usePaymentsTotals(payments: Ref<SalesOrderPaymentForm[]>, balance: Ref<string>, precision: Ref<number>) {
  return computed(() => {
    const debt = saleDecimal(balance.value);
    const quote = saleDecimal(collectionQuote(balance.value, precision.value));
    const amounts = payments.value.map(({ amount }) => saleAmount(amount.trim().replace(",", ".")));
    const total = amounts.reduce<Decimal>((sum, amount) => sum.plus(amount ?? 0), saleDecimal("0"));
    const difference = quote.minus(total);
    const rows = amounts.map(amount => ({
      invalid: !amount || !amount.gt(0) || amount.decimalPlaces() > precision.value || difference.lt(0),
      remaining: difference.plus(amount ?? 0),
    }));
    const valid = rows.length > 0 && rows.every(row => !row.invalid);
    return {
      rows,
      total,
      valid,
      excess: difference.lt(0),
      requiresSplit: quote.gt(MAX_AMOUNT),
      outstanding: total.lt(debt) ? debt.minus(total) : saleDecimal("0"),
      rounding: valid && total.gt(debt) ? total.minus(debt) : saleDecimal("0"),
    };
  });
}
