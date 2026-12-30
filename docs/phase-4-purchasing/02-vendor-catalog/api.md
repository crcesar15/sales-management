# Task 02: Vendor Catalog — API

## Current offer mutation contract

The following paths are relative to `/api/v1`. The older endpoint examples below are historical and do not define authorization for these routes.

| Method | Path | Behavior |
| --- | --- | --- |
| POST | `/vendors/{vendor}/variants/{variant}` | Save one offer by supplier, variant, and unit |
| PUT | `/vendors/{vendor}/variants` | Save the submitted offers without removing omitted offers |
| DELETE | `/vendors/{vendor}/variants/{variant}` | Delete unused offers for that supplier and variant |
| PUT | `/variants/{variant}/vendors` | Synchronize variant offers, including removal of omitted suppliers |

Each actual mutation requires its own grant: `catalog.create`, `catalog.edit`, or `catalog.delete`. A request needing more than one grant must have them all. Missing grants return `403`. History and input violations return `422`. Rejected requests leave all offers and replacement references unchanged.

A saved purchase line, including one in a draft or cancelled order, prevents deletion or reassignment of its offer. Use a separate offer for a different supplier, variant, or purchase unit. Prices and terms can change for future purchases without rewriting existing orders. When an offer specifies a purchase unit, it must be an active purchase unit belonging to the offer's variant.

## Historical endpoint examples

| Method | Path                         | Description                          | Permission     |
|--------|------------------------------|--------------------------------------|----------------|
| GET    | `/vendors/{vendor}/catalog`  | List catalog entries for a vendor    | vendors.manage |
| POST   | `/vendors/{vendor}/catalog`  | Create catalog entry                 | vendors.manage |
| PUT    | `/catalog/{entry}`           | Update catalog entry                 | vendors.manage |
| DELETE | `/catalog/{entry}`           | Delete catalog entry                 | vendors.manage |
| GET    | `/catalog/variants`          | Active entries for PO builder        | purchase_orders.create |

## Request Body — POST/PUT catalog entry

```json
{
  "vendor_id": 1,
  "product_variant_id": 42,
  "price": 24.50,
  "payment_terms": "NET30",
  "details": "Sold in boxes of 12",
  "status": "active",
  "purchase_unit_id": 5,
  "conversion_factor": 12,
  "minimum_order_quantity": 2,
  "lead_time_days": 7
}
```

## Response — Catalog Entry Resource

```json
{
  "id": 10,
  "vendor": { "id": 1, "fullname": "Acme Supplies" },
  "product_variant": { "id": 42, "name": "Cola 330ml" },
  "purchase_unit": { "id": 5, "name": "Box" },
  "price": 24.50,
  "conversion_factor": 12,
  "minimum_order_quantity": 2,
  "lead_time_days": 7,
  "status": "active"
}
```

## Error Responses

| Status | Scenario                                           |
|--------|----------------------------------------------------|
| 422    | Duplicate vendor + variant, conversion_factor < 1  |
| 404    | Vendor or product variant not found                |
| 403    | Missing `vendors.manage` permission                |
