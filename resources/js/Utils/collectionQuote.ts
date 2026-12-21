import Decimal from "decimal.js";

export function collectionQuote(balance: string, precision: number): string {
  const amount = Decimal.max(0, balance);
  return amount.toFixed(precision, Decimal.ROUND_CEIL);
}
