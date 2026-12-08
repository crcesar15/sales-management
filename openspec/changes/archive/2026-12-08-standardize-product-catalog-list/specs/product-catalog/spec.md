# Product Catalog Delta

## ADDED Requirements

### Requirement: Products are scannable and actionable at the available width

The Products index SHALL present the same authorized, paginated results in one flat surface as a wide comparison table or as separated stacked rows when columns do not fit. Both presentations SHALL show a thumbnail or small fallback, product name, brand, status as text, existing stock, and the formatted selling price or range when present. Products that supply no aggregate price SHALL display a neutral absence indicator rather than a fabricated zero price. Essential facts and available actions SHALL fit without clipping or horizontal scrolling. Variant inspection SHALL be available only through the quick view from this list; the index SHALL NOT expose row expansion or a variant accordion at any width.

#### Scenario: Comparing products at desktop width
- **WHEN** an authorized catalog user opens the list at normal desktop width
- **THEN** brand, price, stock, the base unit column, and the accessibly named View product icon are visible without clipping or horizontal scrolling
- **AND** eligible secondary actions appear directly alongside View product, without an ellipsis or other overflow menu
- **AND** View and eligible Edit, Delete, and Restore all use the same icon-only button treatment
- **AND** the product's variants cannot be expanded inline

#### Scenario: Finding a product at compact width
- **WHEN** an authorized catalog user opens the list at a narrow working width
- **THEN** each product appears as a separated row within the same results surface, not as a standalone card
- **AND** the right-side View product text action remains visible with a touch target of at least 44 by 44 CSS pixels
- **AND** the left-side ellipsis button has a tooltip and independent accessible name and appears only if at least one secondary action is available; the menu keeps visible action labels

### Requirement: Product base measurement unit is visible without changing catalog rules

The existing authorized Products Web index payload SHALL include a product-level `measurement_unit` per result as `{id, name}` or `null` when the relation is absent. The wide table SHALL display the name in a base unit column, and the compact list and the read-only quick view SHALL display the same name as a labeled product fact. All three surfaces SHALL use `—` when the base unit is absent. The list and quick view SHALL NOT substitute a purchase or sales unit, perform another lookup to obtain the value, or change quantities, packaging, or base-unit rules.

#### Scenario: Product has a base unit different from its package unit
- **WHEN** an authorized user lists and opens a product whose base unit is `kg` and that also has an additional package unit
- **THEN** the Web list response includes the ID and name of the product's base unit
- **AND** the desktop column, compact row, and quick view all show `kg`, not the package unit

#### Scenario: Base unit is unavailable
- **WHEN** an authorized user lists and opens a product with no base unit relation
- **THEN** the Web list response includes `measurement_unit: null`
- **AND** the desktop column, compact row, and quick view all show `—`

### Requirement: Product list and quick-view actions respect existing access and state

The list and quick view SHALL require the existing catalog view access. The interface SHALL offer Create, Edit, Delete, and Restore only with the permission required by the corresponding Web action and applicable record state. The list header Create control SHALL keep its existing destination and use `+ Producto` in Spanish or `+ Product` in English, with the corresponding full accessible name `Agregar producto` or `Add Product`. Each icon-only Products row button SHALL have a localized tooltip and a localized accessible name that identifies the action without relying on the tooltip. Compact menu entries SHALL retain visible action labels. In the quick view, Edit SHALL only navigate to the existing edit flow for a non-deleted eligible product with edit permission. UI visibility SHALL NOT replace existing server authorization, deletion/restoration protections, or the existing confirmations. The list and preview SHALL NOT change existing assigned-store access or stock scope, add per-store data, or confer inventory permissions.

#### Scenario: User cannot view the catalog
- **WHEN** a user without the required catalog view permission requests the Products index
- **THEN** the existing Web authorization denies the request and no list or preview payload is delivered

#### Scenario: Viewer has consultation rights only
- **WHEN** a user with view access but no create, edit, delete, or restore permissions inspects a result
- **THEN** View product is available but those other actions are not offered
- **AND** no empty secondary-actions menu is rendered

#### Scenario: Authorized user finds the localized Create action
- **WHEN** a user with catalog view and Create permission opens the Products list in Spanish or English
- **THEN** the header shows `+ Producto` or `+ Product`, with accessible name `Agregar producto` or `Add Product` respectively
- **AND** activation opens the existing Create flow

#### Scenario: Live and recoverably deleted records offer different actions
- **WHEN** a user inspects live and recoverably deleted records
- **THEN** Edit and Delete are offered only for eligible live records with `product.edit` and `product.delete` respectively, and Restore only for eligible deleted records with `product.restore`
- **AND** edit permission alone does not make Restore available
- **AND** choosing Delete or Restore still requires its existing confirmation and server checks

#### Scenario: Identifying and canceling a desktop state change
- **WHEN** an authorized user hovers over the Delete icon on an eligible live product or the Restore icon on an eligible deleted product
- **THEN** a localized tooltip identifies the action, and the button has a localized accessible name independently of the tooltip
- **AND** activating the button opens the existing confirmation; canceling leaves the product unchanged

### Requirement: Product quick view is a bounded read-only inspection

The existing quick view SHALL expose the full product name as a readable accessible dialog title, text status, brand, base measurement unit as a labeled product fact, price, stock, categories, description, creation/deletion dates where applicable, and actual product images where present. It SHALL provide explicit Close, keyboard and touch operation, and focus restoration to the opener when it still exists. It SHALL fit narrow widths without horizontal overflow or a large missing-image placeholder. It SHALL NOT add mutation, identifier management, or a new detail route.

#### Scenario: Inspecting multiple or one configured variant
- **WHEN** a user opens a product with multiple variants or with a sole variant distinguishable as configured in the existing data
- **THEN** the preview shows those variants with their existing option context, status, price, stock, and identifier when present
- **AND** a missing identifier is not replaced with an invented code

#### Scenario: Inspecting a simple product
- **WHEN** a simple product has only its internal default variant and no configured option choices
- **THEN** the preview shows the product summary without presenting that record as a configured variant
- **AND** a long product name remains readable and available to assistive technology even without an image

#### Scenario: Closing an inspected product
- **WHEN** the user activates Close or presses Escape in the viewer
- **THEN** the read-only dialog closes without changes
- **AND** focus returns to the associated View product action if still present

### Requirement: Product queries stay consistent across presentations

The list SHALL keep applied query controls and pagination aligned with the server-returned results and URL. It SHALL keep existing product filter semantics and server-backed sort behavior, preserve applied filters and sort through page and size changes and history navigation, and SHALL NOT reset the query or page on resize. The list SHALL expose a named Filters control and applied structured-filter count, a labeled draft popover with Apply and Clear, and independently named text search with a 300 ms debounce. Pagination SHALL keep a readable results range, named page-size selector, and page navigation on compact layouts; page-size choices SHALL be 15, 25, 50, and 100, with 15 for an unqualified visit or unsupported size.

#### Scenario: Applying and clearing a status draft
- **WHEN** a user with an applied text search changes a status inside the popover
- **THEN** the choice stays in the popover without querying or changing the applied count until Apply
- **AND** Clear restores the draft defaults without erasing the search, and Apply begins the resulting query at page one

#### Scenario: Paging, resizing, and returning to a query
- **WHEN** a user applies a search and sort, selects a page size, navigates to a later page, and crosses the responsive breakpoint
- **THEN** the compact or wide layout shows the same results, range, page, and applied query without a new visit for resizing
- **AND** returning through navigation history to a Products URL restores its query rather than retaining unrelated local drafts

#### Scenario: List loading, empty results, and failed requests
- **WHEN** a query is in flight, the unfiltered catalog is empty, an applied query matches nothing, or a request fails
- **THEN** the list distinguishes loading, initial empty, no matches, and failure
- **AND** initial empty offers Create only if authorized, no matches offers query adjustment, and a failure offers Retry for the failed query instead of presenting stale rows or a misleading empty result
