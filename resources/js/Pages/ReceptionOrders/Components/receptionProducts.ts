import type { ReceptionOrderPayload, ReceptionOrderResponse } from "@/Types/reception-order-types";
import type { PurchaseOrderResponse, ReceptionPurchaseLineItem } from "@/Types/purchase-order-types";

export type ReceptionPurchase = Pick<PurchaseOrderResponse, "id" | "status" | "order_date" | "vendor" | "total"> & {
  line_items: ReceptionPurchaseLineItem[];
};

export interface DraftLot {
  id: string;
  purchase_unit_quantity: string;
  loose_unit_quantity: string;
  batch_identifier: string;
  expiry_date: string;
  invalidExpiry: boolean;
}

export interface DraftProduct {
  id: string;
  purchase_order_item_id: number;
  product_variant_id: number;
  product_name: string;
  brand_name: string | null;
  variant_label: string;
  available_quantity: number;
  has_expiration: boolean;
  purchase_unit?: { id: number; name: string; conversion_factor: number } | null;
  base_unit?: { id: number; name: string; abbreviation: string } | null;
  sku: string | null;
  received: string;
  omitted: boolean;
  split: boolean;
  batches: DraftLot[];
}

export interface ProductIssue {
  field: string;
  message: string;
  missingLabel?: string;
}

type Translate = (key: string, values?: Record<string, string | number>, plural?: number) => string;
export type LotField = "purchase_unit_quantity" | "loose_unit_quantity" | "batch_identifier" | "expiry_date";

export const productAnchor = (item: DraftProduct) => `reception-product-${item.id}`;
export const receivedAnchor = (item: DraftProduct) => `${productAnchor(item)}-received`;
export const lotAnchor = (lot: DraftLot) => `reception-lot-${lot.id}`;
export const lotFieldAnchor = (lot: DraftLot, field: LotField) => `${lotAnchor(lot)}-${field}`;
export const conversion = (item: DraftProduct) => item.purchase_unit?.conversion_factor ?? 1;
export const purchaseUnit = (item: DraftProduct) => item.purchase_unit?.name ?? item.base_unit?.name ?? "—";
export const baseUnit = (item: DraftProduct, t: Translate) => item.base_unit?.name ?? (conversion(item) > 1 ? t("Units") : purchaseUnit(item));

export function newLot(): DraftLot {
  return { id: crypto.randomUUID(), purchase_unit_quantity: "0", loose_unit_quantity: "0", batch_identifier: "", expiry_date: "", invalidExpiry: false };
}

// A PUT replaces all allocations. Never preselect an available line absent from the saved receipt.
export function draftProductsFor(lines: ReceptionPurchaseLineItem[], receipt?: ReceptionOrderResponse): DraftProduct[] {
  const saved = new Map(receipt?.line_items.map((item) => [item.purchase_order_item_id, item]));
  return lines.flatMap((line) => {
    const existing = saved.get(line.id);
    const available = Number(line.available_quantity);
    if (!existing && !(available > 0)) return [];

    const variant = existing?.product_variant ?? line.product_variant;
    const batches = existing?.batch_allocations.map((batch) => ({
      id: crypto.randomUUID(),
      purchase_unit_quantity: String(batch.purchase_unit_quantity),
      loose_unit_quantity: String(batch.loose_unit_quantity),
      expiry_date: batch.expiry_date?.slice(0, 10) ?? "",
      invalidExpiry: false,
      batch_identifier: batch.batch_identifier ?? "",
    })) ?? [];
    return [{
      id: crypto.randomUUID(),
      purchase_order_item_id: line.id,
      product_variant_id: line.product_variant_id,
      product_name: variant?.product?.name ?? "—",
      brand_name: variant?.product?.brand?.name ?? null,
      variant_label: variant?.name ?? variant?.identifier ?? "",
      sku: variant?.identifier ?? null,
      available_quantity: available,
      // The persisted quantity is already expressed in purchase units, not base units.
      received: String(existing ? Number(existing.quantity) : Math.floor(available)),
      omitted: !!receipt && !existing,
      split: batches.length > 1 || batches.some((lot) => Number(lot.loose_unit_quantity) > 0),
      has_expiration: variant?.has_expiration ?? false,
      purchase_unit: existing?.purchase_order_item?.unit ?? existing?.purchase_unit ?? line.unit ?? line.catalog_entry?.unit ?? null,
      base_unit: variant?.product?.measurement_unit ?? null,
      batches: batches.length ? batches : [newLot()],
    }];
  });
}

function inRange(value: string, min: number, max: number) {
  return value.trim() !== "" && Number.isSafeInteger(Number(value)) && Number(value) >= min && Number(value) <= max;
}

export function receivedQuantity(item: DraftProduct): number | null {
  return inRange(item.received, 1, item.available_quantity) ? Number(item.received) : null;
}

function baseQuantity(item: DraftProduct, lot: DraftLot) {
  return Number(lot.purchase_unit_quantity) * conversion(item) + Number(lot.loose_unit_quantity);
}

export function allocation(item: DraftProduct) {
  const factor = conversion(item);
  const received = receivedQuantity(item);
  const expected = received === null ? null : received * factor;
  const allocated = item.batches.every((lot) => inRange(lot.purchase_unit_quantity, 0, item.available_quantity) &&
    inRange(lot.loose_unit_quantity, 0, factor - 1))
    ? item.batches.reduce((total, lot) => total + baseQuantity(item, lot), 0) : null;
  return { expected, allocated, remainder: expected === null || allocated === null ? null : expected - allocated };
}

export function productIssues(item: DraftProduct, t: Translate): ProductIssue[] {
  if (item.omitted) return [];
  const issues: ProductIssue[] = [];
  const max = Math.floor(item.available_quantity);
  function range(value: string, min: number, max: number, field: string, label: string) {
    if (inRange(value, min, max)) return true;
    issues.push(value.trim()
      ? { field, message: t("Enter a whole number from {min} to {max}.", { min, max }) }
      : { field, message: t("Required"), missingLabel: label });
    return false;
  }
  if (max < 1) issues.push({ field: receivedAnchor(item), message: t("No whole purchase units are available. Omit this product.") });
  else range(item.received, 1, max, receivedAnchor(item), `${t("Received")} · ${item.product_name}`);
  for (const [index, lot] of item.batches.entries()) {
    const context = item.split ? ` · ${t("Lot {number}", { number: index + 1 })} · ${item.product_name}` : ` · ${item.product_name}`;
    if (item.split) {
      const wholeField = lotFieldAnchor(lot, "purchase_unit_quantity");
      const hasWhole = range(lot.purchase_unit_quantity, 0, max, wholeField, `${purchaseUnit(item)}${context}`);
      const factor = conversion(item);
      const hasLoose = factor === 1 || range(lot.loose_unit_quantity, 0, factor - 1, lotFieldAnchor(lot, "loose_unit_quantity"), `${t("Loose Units")}${context}`);
      if (hasWhole && hasLoose && baseQuantity(item, lot) === 0) {
        issues.push({ field: wholeField, message: t("Assign a positive quantity or remove this lot.") });
      }
    }
    if (lot.invalidExpiry) {
      issues.push({ field: lotFieldAnchor(lot, "expiry_date"), message: t("Enter a valid expiration date.") });
    } else if (item.has_expiration && !lot.expiry_date) {
      issues.push({ field: lotFieldAnchor(lot, "expiry_date"), message: t("Required"), missingLabel: `${t("Expiry Date")}${context}` });
    }
  }
  if (item.split) {
    const { remainder } = allocation(item);
    if (remainder !== null && remainder !== 0) issues.push({ field: productAnchor(item), message: remainderText(item, remainder, t) });
  }
  return issues;
}

export function remainderText(item: DraftProduct, remainder: number, t: Translate) {
  const quantity = Math.abs(remainder);
  return t(remainder > 0 ? "{quantity} {unit} still to assign" : "{quantity} {unit} over the received quantity",
    { quantity, unit: baseUnit(item, t) }, quantity);
}

export function itemPayload(item: DraftProduct): ReceptionOrderPayload["items"][number] {
  return {
    purchase_order_item_id: item.purchase_order_item_id,
    batches: item.batches.map((lot) => ({
      purchase_unit_quantity: Number(item.split ? lot.purchase_unit_quantity : item.received),
      loose_unit_quantity: item.split ? Number(lot.loose_unit_quantity) : 0,
      expiry_date: lot.expiry_date || null,
      batch_identifier: lot.batch_identifier || null,
    })),
  };
}

export function serverIssueTarget(items: DraftProduct[], path: string) {
  const match = /^items\.(\d+)(?:\.batches\.(\d+)(?:\.(\w+))?)?/.exec(path);
  const item = match && items[Number(match[1])];
  if (!item) return "products-section";
  const lot = item.batches[Number(match[2])];
  if (!lot) return productAnchor(item);
  switch (match[3]) {
    case "purchase_unit_quantity": return item.split ? lotFieldAnchor(lot, match[3]) : receivedAnchor(item);
    case "loose_unit_quantity": return item.split && conversion(item) > 1 ? lotFieldAnchor(lot, match[3]) : productAnchor(item);
    case "batch_identifier":
    case "expiry_date": return lotFieldAnchor(lot, match[3]);
    default: return item.split ? lotAnchor(lot) : productAnchor(item);
  }
}
