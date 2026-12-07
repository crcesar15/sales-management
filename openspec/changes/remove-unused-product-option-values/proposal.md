# Remove one unused product option value in Edit

## Why

Catalog editors can remove a draft value inline, but cannot remove a single saved value from the same place. Removing one unused choice should not require deleting its entire option or touching any variants.

## What Changes

**Owner-confirmed scope**

- In Product Edit, offer an accessible inline × for one saved, unused value when at least one other saved value will remain in that option. Use the existing permissions: `product.edit` to access Edit and `product.delete` for the persisted delete. Confirm only saved deletion, with a specific action label and neutral **Cancel**.
- For example, if **Presentación** contains **Día** and **Noche**, both unused, confirming removal of **Día** leaves **Presentación**, **Noche**, and every variant unchanged. Do not submit or reset unrelated edits.
- A saved reference makes the action unavailable, even for an archived variant with no operations or stock. If a reference appears after the screen loads, reject the deletion on the server, leave records and draft alone, and explain the rejection in Edit.

**Source observations, not runtime verification**

- The current Edit preview renders saved values as labels and only removes unsaved chips locally. The existing Web delete handler authorizes with `product.delete`, but its route does not explicitly scope both nested bindings. The service checks variant references outside the delete transaction and throws a different exception type than the controller catches.

**Deferred decision and acceptance gates**

- Removing the last value or allowing an empty option is a separate owner choice. Do not expose last-value removal in this Edit flow or silently change the legacy Web path's last-value behavior.
- Qualify the reused Web path before enabling the new control. Accept and seal, or explicitly reconcile, the separate uncommitted Edit visual work before implementation. Neither gate prevents review of this proposal.

## Capabilities

### New Capabilities

None.

### Modified Capabilities

- `product-catalog`: Add a distinct Edit requirement for the single saved-value operation. The existing used-option protection and the separate variant-editing proposal remain intact; neither needs to sync first.

## Non-Goals / Exclusions

No whole-option trash reuse or behavior changes, cascades through variants, option or variant rename/delete, batch removal, Create changes, map redesign, permission redesign, API migration, schema changes, operational rollout, or MariaDB dependency. Retain the existing Web route if it can be qualified within scope; no replacement endpoint is presumed. CAT-01 is related context only. This proposal authorizes no implementation, demo deletion, baseline sync, publication, or GitHub milestone changes.

## Impact

**Progressive Module Standardization acceptance:** Apply `DESIGN.md`, `PRODUCT.md`, and `.opencode/rules/vue-frontend.md` to the touched Product Edit Options area and its page integration only: accessible confirmation, aligned chips, light/dark styling, and preservation of the dedicated page, form and map. Apply `.opencode/rules/laravel-backend.md`, `.opencode/rules/routes-and-api.md`, and `.opencode/rules/authorization.md` to the existing Web route, controller, service, and Edit Inertia data only as needed for the safe operation. No list, API, schema, or unrelated module refactor.
