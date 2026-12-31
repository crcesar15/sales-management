# Application permissions

[Español](permissions.es.md)

A permission authorizes a capability. A role groups permissions; the role's name does not replace checking the capability. A permission also does not override rules about records, history, or access to a store.

## Assign and verify access

1. Identify the action in [`PermissionsEnum`](../app/Enums/PermissionsEnum.php) and confirm it matches the user's duties.
2. Grant only the required permissions through the authorized role-management process. Review the role's current grants before changing it; do not infer live assignments from seeders or sample users.
3. In a disposable environment, verify the intended action with a representative role and verify denial with an account without the grant. Check direct Web and API requests, not just button visibility.

Laravel and Spatie enforce permissions in controllers, requests, and policies. Vue uses the granted permissions to show available actions. Hiding a control is not an authorization check. API and Inertia responses must also omit or redact fields the caller may not see.

## Product and variant catalog

Grant **`product.manage`** (`PRODUCTS_MANAGE`) to let an account consult, create, configure, delete, and restore products and variants where supported. This includes options, values, images, selling prices, units, states, inventory policies, and visibility of the variant's stock cost within its authorized store scope. It does not require a separate inventory-edit or profitability permission. Historical protections still apply, and restoring a product does not automatically reactivate archived variants.

| Boundary | What remains separate |
| --- | --- |
| Reference catalogs | Creating a brand, category, or base unit still requires `brand.create`, `category.create`, or `measurement_unit.create`, including from inline product dialogs. |
| Supplier catalog | Reading available supplier offers requires `catalog.view`. Supplier-offer writes need their own catalog grants; product management does not grant them. |
| Inventory and reports | Stock movements, inventory locations, and profitability reports keep their own permissions. Seeing a variant's stock cost does not grant the profitability report or broaden its store scope. |
| Audit | Access to the activity log still requires `activity_log.view`. |
| Product selection | Sales, purchases, and other selectors retain their own access rules. Being able to select a product does not grant catalog editing or catalog cost visibility. Independently authorized operational data, such as supplier offers and purchase-price history, keeps its existing access rules. |

The existing administrator role receives `product.manage` through the permission seeder. This is a registration rule, not a review of deployed accounts. The legacy `product.view`, `product.create`, `product.edit`, `product.delete`, and `product.restore` grants do not imply `product.manage`. No custom role is upgraded automatically.

**Example (test fixture only):** A custom role granted only `product.manage` can configure a variant and see its allowed stock cost. It still cannot create a brand, edit a supplier offer, move stock, or open the activity log.

## Maintain permissions

When adding or changing a permission, update both language versions in the same change. Keep identifiers, capabilities, and access boundaries equivalent. Follow the repository's [authorization rules](workflow/authorization.md) for registration and enforcement, and verify positive, denied, and unaffected workflows before assigning the new grant outside disposable fixtures.
