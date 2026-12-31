export const vendorColumns = [
  { field: "fullname", label: "Full Name", sortable: true },
  { field: "email", label: "Email", sortable: true },
  { field: "phone", label: "Phone", sortable: false },
  { field: "status", label: "Status", sortable: true },
  { field: "variants_count", label: "Catalog Items", sortable: false },
  { field: "purchase_orders_count", label: "Purchase Orders", sortable: false },
] as const;

// The server also accepts these legacy sort keys through the URL.
export const vendorSortOptions = [
  ...vendorColumns.filter(({ sortable }) => sortable),
  { field: "created_at", label: "Created At" },
  { field: "updated_at", label: "Updated At" },
] as const;

export interface VendorSettings {
  status: string;
  order_by: string;
  order_direction: "asc" | "desc";
  per_page: number;
}

export const vendorDefaults: VendorSettings = {
  status: "all",
  order_by: "fullname",
  order_direction: "asc",
  per_page: 20,
};

export const vendorListMessages = {
  en: {
    searchVendors: "Search vendors",
    loadFailed: "Could not load vendors.",
    deleteVendor: "Permanently delete {name}? This action cannot be undone.",
    vendorProducts: "Products: {name}",
  },
  es: {
    searchVendors: "Buscar proveedores",
    loadFailed: "No se pudieron cargar los proveedores.",
    deleteVendor: "¿Eliminar permanentemente a {name}? Esta acción no se puede deshacer.",
    vendorProducts: "Productos: {name}",
  },
};
