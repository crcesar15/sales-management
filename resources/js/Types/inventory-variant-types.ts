import type { MeasurementUnit } from "./measurement-unit-types";
import type { VariantOptionValue, ProductMedia } from "./product-types";
import type { ReplacementPricing, ActualStockCosts } from "./pricing-types";

export interface VariantLocationStore {
  store_id: number;
  store_name: string;
  store_code: string;
  location_code: string | null;
}

export interface InventoryVariantListItem {
  id: number;
  product_id: number;
  product_name: string | null;
  brand_name: string | null;
  name: string;
  identifier: string | null;
  barcode: string | null;
  price: number;
  purchase_price: number | null;
  stock: number;
  status: string;
  is_default: boolean;
  values: VariantOptionValue[];
  images: ProductMedia[];
  created_at: string;
}

export interface InventoryVariantListResponse {
  data: InventoryVariantListItem[];
  meta: {
    current_page: number;
    last_page: number;
    per_page: number;
    total: number;
  };
}

export interface InventoryFilters {
  status: string;
  filter: string;
}

export interface InventoryVariantDetail {
  pricing: ReplacementPricing | null;
  actual_costs: ActualStockCosts | null;
  id: number;
  product_id: number;
  identifier: string | null;
  barcode: string | null;
  price: number;
  purchase_price: number | null;
  margin_type: "percent" | "amount";
  margin_value: number | null;
  stock: number;
  minimum_stock_level: number | null;
  has_expiration: boolean;
  status: "active" | "inactive" | "archived";
  name: string;
  values: VariantOptionValue[];
  images: ProductMedia[];
  sale_units: VariantUnitResource[];
  purchase_units: VariantUnitResource[];
  created_at: string;
  updated_at: string;
}

export interface PricedInventoryVariantDetail extends InventoryVariantDetail {
  pricing: ReplacementPricing;
}

export interface InventoryProductDetail {
  id: number;
  name: string;
  status: string;
  brand: { id: number; name: string } | null;
  categories: { id: number; name: string }[];
  measurement_unit: MeasurementUnit | null;
  media: ProductMedia[];
  has_variants: boolean;
}

export interface VariantNavigationItem {
  id: number;
  label: string;
  status: "active" | "inactive" | "archived";
}

export interface VariantOverviewPayload {
  identifier: string | null;
  barcode: string | null;
  minimum_stock_level: number | null;
  has_expiration: boolean;
  status: "active" | "inactive" | "archived";
}

export interface VariantOverviewUpdatePayload extends VariantOverviewPayload {
  section: "overview";
  replicate_inventory_policy: boolean;
}

export interface VariantPricingPayload {
  pricing_catalog_id: number | null;
  reference_id: number | null;
  margin_type: "percent" | "amount";
  margin_value: number | null;
  price: number;
}

export interface VariantPricingUpdatePayload extends VariantPricingPayload {
  section: "pricing";
  replicate_pricing: boolean;
}

export interface VariantUnitResource {
  id: number;
  type: "sale" | "purchase";
  name: string;
  conversion_factor: number;
  price: number | null;
  status: "active" | "inactive";
  sort_order: number;
}

export interface PurchasePriceHistoryEntry {
  date: string | null;
  price: number;
  po_id: number | null;
  vendor_name: string | null;
  source: string;
  conversion_factor: number;
}

export interface PurchasePriceStats {
  latest: number | null;
  average: number | null;
  highest: number | null;
  lowest: number | null;
}

export interface PurchasePriceHistory {
  basis: "normal_replacement_cost_per_base_unit";
  latest_purchase_price: number | null;
  latest_po_date: string | null;
  latest_vendor_name: string | null;
  history: PurchasePriceHistoryEntry[];
  stats: PurchasePriceStats;
}
