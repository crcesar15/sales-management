export interface DashboardStore {
  id: number;
  name: string;
  code: string;
  archived: boolean;
  status: string;
}

export interface DashboardFilters {
  store_id: number | null;
  preset: "today" | "last_7_days" | "last_30_days" | "month_to_date" | "custom";
  comparison: "automatic" | "off";
  from: string;
  to: string;
}

export interface Profitability {
  complete: boolean;
  gross_profit: number | null;
  margin: number | null;
  cost_of_goods: number | null;
  known_cost: number;
  known_profit: number;
  missing_lines: number;
  cost_coverage: number;
  exact: { gross_profit: string | null; cost_of_goods: string | null; known_cost: string | null; known_profit: string | null };
}

export interface SalesSummary {
  net_sales: number;
  order_count: number;
  average_sale: number | null;
  exact: { net_sales: string; average_sale: string | null };
  profitability: Profitability | null;
}

export interface ReportSegment {
  start: string;
  end: string;
  timezone: string;
}

export interface SalesTrend {
  granularity: "hour" | "day" | "week";
  points: Array<{
    at: string;
    sales: number;
    comparison: number | null;
    comparison_at: string | null;
    exact: { sales: string; comparison: string | null };
  }>;
  comparison_points: Array<{ at: string; sales: number; exact: string }>;
}

export interface ProductPerformance {
  variant_id: number;
  name: string;
  identifier: string | null;
  net_sales: number;
  exact: { net_sales: string };
  profitability: Profitability | null;
}

export interface InventoryAttention {
  stockouts: number;
  low_stock: number;
  expired: number;
  expiring: number;
  expiry_days: number;
  stock_items: Array<{
    variant_id: number;
    name: string;
    identifier: string | null;
    store_id: number;
    store_name: string;
    quantity: number;
    minimum: number | null;
  }>;
  expiry_items: Array<{
    batch_id: number;
    variant_id: number;
    product_name: string;
    store_id: number;
    store_name: string;
    quantity: number;
    expiry_date: string;
  }>;
}

export interface DashboardCollections {
  total: number;
  exact: { total: string };
  methods: Array<{ method: "cash" | "credit_card" | "qr" | "transfer"; amount: number; exact: { amount: string } }>;
}

export interface DashboardShifts {
  open_count: number;
  closed_count: number;
  shortages: number;
  overages: number;
  exact: { shortages: string; overages: string };
  open: Array<{
    id: number;
    register_name: string;
    store_name: string;
    cashier: string;
    expected_cash: number;
    opened_at: string;
    has_missing_receipt_evidence: boolean;
    exact: { expected_cash: string };
  }>;
}

export interface StorePerformance {
  data: Array<{
    id: number;
    name: string;
    code: string;
    net_sales: number;
    order_count: number;
    profitability: Profitability | null;
    exact: { net_sales: string };
  }>;
  meta: { current_page: number; last_page: number; per_page: number; total: number };
}

export interface DashboardData {
  generated_at: string;
  filters: DashboardFilters;
  period: {
    start: string;
    end: string;
    comparison_start: string | null;
    comparison_end: string | null;
    timezone: string;
    segments: ReportSegment[];
    comparison_segments: ReportSegment[];
    timezone_changed: boolean;
    elapsed_only: boolean;
    reference_before: string;
  };
  links: { sales: string | null; shifts: string | null };
  capabilities: { sales: boolean; profit: boolean; inventory: boolean; shifts: boolean; inventory_details: boolean; all_sales: boolean };
  store_count: number;
  sales: SalesSummary | null;
  comparison: SalesSummary | null;
  trend: SalesTrend | null;
  products: ProductPerformance[] | null;
  inventory: InventoryAttention | null;
  collections: DashboardCollections | null;
  shifts: DashboardShifts | null;
  stores: StorePerformance | null;
}
