# Task 01: Vendor Management — API

## Endpoints

| Method | Path                    | Description                          | Permission      |
|--------|-------------------------|--------------------------------------|-----------------|
| GET    | `/vendors`              | Paginated list (search + filter)     | `vendor.view`   |
| GET    | `/vendors/{vendor}`     | Show single vendor                   | `vendor.view`   |
| DELETE | `/vendors/{vendor}`     | Hard delete when unused              | `vendor.delete` |

## Query Parameters — GET `/vendors`

| Param    | Type   | Description                              |
|----------|--------|------------------------------------------|
| search   | string | Matches `fullname` or `email` (LIKE)     |
| status   | string | Filter by `active`, `inactive`, `archived` |
| per_page | int    | Default 15                               |

Supplier creation and updates use the Web workflow. The retired API `POST /vendors` and `PUT /vendors/{vendor}` endpoints return `405` without writing.

## Request Body — Web supplier creation and updates

```json
{
  "fullname": "Acme Supplies",
  "email": "orders@acme.com",
  "phone": "555-0100",
  "address": "123 Warehouse Rd",
  "details": "Preferred supplier for dry goods",
  "status": "active",
  "additional_contacts": [
    { "name": "Jane Doe", "phone": "555-0101", "email": "jane@acme.com", "role": "Billing" }
  ],
  "meta": {}
}
```

## Response — Vendor Resource

```json
{
  "id": 1,
  "fullname": "Acme Supplies",
  "email": "orders@acme.com",
  "phone": "555-0100",
  "status": "active",
  "additional_contacts": [...],
  "created_at": "2026-01-15T10:00:00Z"
}
```

## Error Responses

| Status | Scenario                                          |
|--------|---------------------------------------------------|
| 405    | Retired supplier create or update API action     |
| 422    | API deletion blocked — supplier has offers or saved operations, including drafts and cancellations |
| 403    | Missing the required `vendor.view` or `vendor.delete` grant |
