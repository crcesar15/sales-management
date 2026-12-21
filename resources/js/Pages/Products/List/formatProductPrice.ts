import { useCurrencyFormatter } from "@/Composables/useCurrencyFormatter";

export function useCatalogAmount() {
  const { formatCurrency, currencyCode } = useCurrencyFormatter();
  // Keep configured precision without showing the formatter's missing-currency prefix.
  const money = (value: string | number | null | undefined) =>
    value == null ? "—" : formatCurrency(String(value)).replace(/^(?:null|undefined)? /, "");

  return { money, currencyCode };
}

export function useProductPrice() {
  const { money } = useCatalogAmount();

  return (min: number | null, max: number | null = min) => {
    if (min == null) return money(max);
    if (max == null || min === max) return money(min);
    return `${money(min)} – ${money(max)}`;
  };
}
