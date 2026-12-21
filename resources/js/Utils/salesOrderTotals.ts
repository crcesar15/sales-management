import Decimal from "decimal.js";
import type { DiscountType, SalesOrderResponse } from "../Types/sales-order-types";

// Match SalesOrderTotalsService: no rounding until the stated commercial stage.
const Money = Decimal.clone({ precision: 48, rounding: Decimal.ROUND_HALF_UP });
export const MAX_AMOUNT = "9999999999.999999";
const MAX_DISCOUNT = "99999999.999999";
const decimalInput = /^(?:\d+(?:\.\d*)?|\.\d+)$/;

export interface CommercialLine {
  product_variant_id: number;
  sale_unit_id: number | null;
  quantity: number;
  unit_price: string;
  line_discount?: string;
}

interface CommercialInputs {
  lines: readonly CommercialLine[];
  discountType: DiscountType;
  discountValue: string;
  maximumPercentage?: number;
}

export interface CommercialTotals {
  lineTotals: string[];
  subTotal: string;
  discount: string;
  taxAmount: string;
  total: string;
}

interface SavedSale {
  inputs: CommercialInputs;
  taxRate: string | null;
  totals: CommercialTotals;
}

export const commercialErrors = {
  amount: "Sale amounts must be non-negative, within the supported range, and have at most six decimal places.",
  fixedDiscount: "A fixed discount must fit the current monetary precision (:precision decimal places).",
  lineDiscount: "The line discount must be between zero and the unrounded line amount.",
  missingTaxRate: "This order cannot be recalculated because its original tax rate is unknown.",
  overflow: "The calculated amounts exceed the maximum supported sale amount.",
  percentage: "The discount percentage may not be greater than 100.",
} as const;

interface CommercialError { kind: keyof typeof commercialErrors }

export function salePrecision(value: string | number | null | undefined): number {
  return value != null && /^[0-6]$/.test(String(value)) ? Number(value) : 2;
}

export function saleAmount(value: string, maximum = MAX_AMOUNT): Decimal | null {
  if (!decimalInput.test(value)) return null;
  const amount = new Money(value);
  return amount.decimalPlaces() <= 6 && amount.lte(maximum) ? amount : null;
}

export function saleDecimal(value: string | number): Decimal {
  return new Money(value);
}

export function formatSaleAmount(value: string | number | null, currency: string, precision: number): string {
  if (value === null) return "—";
  const amount = saleDecimal(value);
  return `${currency} ${amount.toFixed(Math.max(precision, amount.decimalPlaces()))}`;
}

export function linePreview(line: Pick<CommercialLine, "quantity" | "unit_price" | "line_discount">, precision: number): string | null {
  const price = saleAmount(line.unit_price);
  const discount = saleAmount(line.line_discount ?? "0");
  if (price === null || discount === null) return null;
  const net = price.times(line.quantity).minus(discount);
  return net.isNegative() ? null : net.toFixed(precision);
}

export function savedOrderLine(item: NonNullable<SalesOrderResponse["items"]>[number]) {
  const unitPrice = item.exact?.unit_price ?? String(item.unit_price);
  return {
    unit_price: unitPrice,
    line_discount: item.exact?.line_discount ?? String(item.line_discount ?? 0),
    // This catalog comparison field is still a legacy numeric response field.
    original_unit_price: item.original_unit_price == null ? unitPrice : String(item.original_unit_price),
  };
}

export function savedSale(order: SalesOrderResponse): SavedSale {
  const items = [...(order.items ?? [])].sort((left, right) => left.id - right.id);
  const lines = items.map((item) => ({ ...item, ...savedOrderLine(item) }));
  return {
    inputs: { lines, discountType: order.discount_type, discountValue: order.exact?.discount_value ?? String(order.discount_value) },
    taxRate: order.exact?.tax_rate_snapshot ?? null,
    totals: {
      lineTotals: items.map((item) => item.exact?.line_total ?? String(item.line_total)),
      subTotal: order.exact?.sub_total ?? String(order.sub_total),
      discount: order.exact?.discount ?? String(order.discount),
      taxAmount: order.exact?.tax_amount ?? String(order.tax_amount),
      total: order.exact?.total ?? String(order.total),
    },
  };
}

function lineKey(line: CommercialLine): string {
  return `${line.product_variant_id}:${line.sale_unit_id ?? "base"}`;
}

function lineSignature(line: CommercialLine): string {
  return `${lineKey(line)}:${line.quantity}:${saleDecimal(line.unit_price).toFixed()}:${saleDecimal(line.line_discount ?? "0").toFixed()}`;
}

// As in PHP, preserve an unchanged price/discount pair before matching by quantity.
function matchSavedLines(lines: readonly CommercialLine[], savedLines: readonly CommercialLine[]): Map<number, CommercialLine> {
  const remaining = new Set(savedLines);
  const matches = new Map<number, CommercialLine>();
  for (const pass of ["unchanged", "amounts", "quantity", "variant"]) {
    lines.forEach((line, index) => {
      if (matches.has(index)) return;
      for (const saved of remaining) {
        if (lineKey(saved) !== lineKey(line)) continue;
        if ((pass === "unchanged" || pass === "quantity") && saved.quantity !== line.quantity) continue;
        if ((pass === "unchanged" || pass === "amounts") &&
            (!saleDecimal(saved.unit_price).eq(line.unit_price) || !saleDecimal(saved.line_discount ?? "0").eq(line.line_discount ?? "0"))) continue;
        matches.set(index, saved);
        remaining.delete(saved);
        break;
      }
    });
  }
  return matches;
}

export function retainsLineDiscount(lines: readonly CommercialLine[], index: number, savedLines: readonly CommercialLine[]): boolean {
  const saved = matchSavedLines(lines, savedLines).get(index);
  return saved !== undefined && saleDecimal(lines[index].line_discount ?? "0").eq(saved.line_discount ?? "0");
}

export function previewSale(inputs: CommercialInputs, precision: number, currentTax: string, saved?: SavedSale | null):
  { totals: CommercialTotals; error: null; historical: boolean; lineTotals: string[]; subTotal: string } |
  { totals: null; error: CommercialError; historical: false; lineTotals?: string[]; subTotal?: string } {
  const fail = (kind: CommercialError["kind"], lines?: { lineTotals: string[]; subTotal: string }) =>
    ({ totals: null, error: { kind }, historical: false as const, ...lines });
  const { lines, discountType } = inputs;
  const value = saleAmount(inputs.discountValue, MAX_DISCOUNT);
  if (lines.some((line) => saleAmount(line.unit_price) === null || saleAmount(line.line_discount ?? "0") === null)) return fail("amount");

  if (saved && value?.eq(saved.inputs.discountValue) && saved.inputs.discountType === discountType) {
    // Compare as a multiset, but return historical totals in the current row order.
    const historicalLines = new Map<string, string[]>();
    saved.inputs.lines.forEach((line, index) => {
      const signature = lineSignature(line);
      const totals = historicalLines.get(signature) ?? [];
      totals.push(saved.totals.lineTotals[index]);
      historicalLines.set(signature, totals);
    });
    const lineTotals = lines.map((line) => historicalLines.get(lineSignature(line))?.shift());
    if (lines.length === saved.inputs.lines.length && lineTotals.every((total) => total !== undefined)) {
      return { totals: { ...saved.totals, lineTotals }, error: null, historical: true, lineTotals, subTotal: saved.totals.subTotal };
    }
  }

  const matches = matchSavedLines(lines, saved?.inputs.lines ?? []);
  const lineTotals: string[] = [];
  let subTotal = new Money(0);
  for (const [index, line] of lines.entries()) {
    const discount = saleDecimal(line.line_discount ?? "0");
    const savedLine = matches.get(index);
    if (discount.decimalPlaces() > precision && !(savedLine && discount.eq(savedLine.line_discount ?? "0"))) {
      return fail("fixedDiscount");
    }
    const total = linePreview(line, precision);
    if (total === null) return fail("lineDiscount");
    lineTotals.push(total);
    subTotal = subTotal.plus(total);
  }

  const calculatedLines = { lineTotals, subTotal: subTotal.toFixed(precision) };
  if (value === null) return fail("amount", calculatedLines);
  if (discountType === "percentage" && inputs.maximumPercentage !== undefined && value.gt(inputs.maximumPercentage)) {
    return fail("percentage", calculatedLines);
  }
  if (discountType === "flat" && value.decimalPlaces() > precision &&
      !(saved?.inputs.discountType === "flat" && value.eq(saved.inputs.discountValue))) return fail("fixedDiscount", calculatedLines);

  const taxRate = saved ? saved.taxRate : currentTax;
  if (taxRate === null) return fail("missingTaxRate");

  const discount = (discountType === "flat" ? Money.min(value, subTotal) : subTotal.times(Money.min(value, 100)).times("0.01")).toDecimalPlaces(precision, Decimal.ROUND_HALF_UP);
  const net = subTotal.minus(discount);
  const taxAmount = net.times(taxRate).times("0.01").toDecimalPlaces(precision, Decimal.ROUND_HALF_UP);
  const total = net.plus(taxAmount).toDecimalPlaces(precision, Decimal.ROUND_HALF_UP);
  if ([subTotal, taxAmount, total].some((amount) => amount.gt(MAX_AMOUNT))) return fail("overflow");

  return {
    ...calculatedLines,
    totals: { ...calculatedLines, discount: discount.toFixed(precision), taxAmount: taxAmount.toFixed(precision), total: total.toFixed(precision) },
    error: null,
    historical: false,
  };
}
