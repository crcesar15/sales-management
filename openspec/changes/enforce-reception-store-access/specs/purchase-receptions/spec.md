# Purchase Receptions Delta

## MODIFIED Requirements

### Requirement: Active destinations and assigned-store scope

New receptions, destination changes, and completion SHALL require an active, non-deleted destination. An authorized editor SHALL be able to move a pending reception from an ineligible origin to an eligible destination before completion, subject to the remaining validations.

Ordinary users SHALL consult and operate only on receptions in their currently assigned stores. This scope SHALL apply to lists, filters, options, detail, and all reception actions, including direct requests. Users without assignments SHALL NOT receive global store access. Destination changes SHALL require access to both the persisted origin and the proposed destination, even when the origin is ineligible. Store eligibility SHALL NOT prohibit consultation of preserved inactive or archived history within the user's authorized scope. The superadministrator SHALL be able to consult all stores and operate without explicit store assignment, subject to destination eligibility and the remaining operation rules.

#### Scenario: The destination becomes inactive
- **WHEN** a pending reception points to an inactive or archived store, including after its form was opened
- **THEN** completion is rejected without changing the reception, stock, inventory batches, or purchase progress
- **AND** an authorized editor with access to both stores can move it to an active, non-deleted destination if the remaining validations pass

#### Scenario: An ineligible destination is submitted directly
- **WHEN** a creation or destination-change request supplies an inactive or archived store
- **THEN** the operation is rejected without saving or changing a reservation
- **AND** the store is not offered as a new destination

#### Scenario: Ordinary user targets another store
- **WHEN** an ordinary user with the relevant grants and only an A assignment filters for B or directly requests a B reception or destination
- **THEN** the filter does not expose B's history, records, options, or result counts
- **AND** direct consultation and unauthorized operations are denied without disclosing B's reception record or changing state

#### Scenario: An ordinary user has no store assignments
- **WHEN** an ordinary user with reception grants has no store assignments
- **THEN** the user receives no reception records or store choices and cannot act on receptions by direct request

#### Scenario: A transfer requires both stores
- **WHEN** an ordinary editor assigned only to A tries to move a pending reception from A to B or from B to A
- **THEN** either transfer is denied without changing the reception or reservation
- **AND** an editor assigned to both can make the transfer to an eligible destination if the remaining validations pass

#### Scenario: An assignment is revoked
- **WHEN** a user's assignment to the reception's store is removed after preparation or while a screen is open
- **THEN** the next consultation or operation uses the updated assignments, not the authorization implied by the earlier screen

#### Scenario: Retired store history remains assigned
- **WHEN** an ordinary user with consultation authority remains assigned to an inactive or archived store
- **THEN** the user can list, filter, and open its preserved reception history
- **AND** it is not offered for a new reception or as a new destination

#### Scenario: Superadministrator operates without assignment
- **WHEN** a superadministrator has no explicit assignment to stores A and B, where A is active and B is retired
- **THEN** the superadministrator can consult both stores' receptions and operate in A under the remaining business rules
- **AND** B is ineligible for creation, retargeting into B, and completion

### Requirement: Separate reception action permissions

The system SHALL retain separate reception consultation, creation, editing, and management grants: view for consultation, create for preparation, edit for pending correction, and manage for completion/cancellation. A grant SHALL NOT substitute for another grant or for store scope, including on direct requests. Completion SHALL NOT additionally require purchase-approval or catalog-edit grants, including when full receipt automatically closes a purchase.

#### Scenario: Reception grants are isolated
- **WHEN** an eligible actor at an assigned active store has exactly one of the reception grants and attempts each action on otherwise eligible data
- **THEN** only the corresponding action family is authorized: list/detail for view, create form/save for create, edit form/update for edit, or complete/cancel for manage
- **AND** displaying or hiding an action does not replace authorization on its request

#### Scenario: Creator lacks management authority
- **WHEN** a user may create receptions but lacks reception-management permission
- **THEN** creating a pending reception does not authorize completing or cancelling it

#### Scenario: Final receipt automatically closes the purchase
- **WHEN** an authorized reception manager completes the final quantities without purchase-approval or catalog-edit grants
- **THEN** reception may complete and the fully received purchase closes automatically

## ADDED Requirements

### Requirement: Identifiable reception data is scoped independently of purchase totals

Identifiable reception data SHALL remain subject to consultation authority and current assigned-store scope when exposed through another record or payload, including purchase history, purchase-line reception relationships, and existing purchase API responses. Permission to view a global purchase SHALL NOT grant permission to consult its receptions. Preparation and editing payloads SHALL NOT expose other receptions merely to present purchase-line availability. This restriction SHALL apply at the response boundary, not only to screen rendering.

Purchase visibility and authorized global aggregates SHALL NOT narrow with reception scope. Purchase-line availability SHALL still account for completed quantities and pending reservations across all stores, with the edited reception's own reservation handled without double counting. Receipt progress SHALL still count only completed deliveries.

#### Scenario: Another store contributes to global quantities
- **WHEN** a purchase has completed receipts for A and B and a separate pending reservation for B, and an ordinary user with applicable grants is assigned only to A
- **THEN** authorized progress includes completed quantities from both stores, and authorized availability accounts for those quantities and B's pending reservation
- **AND** no identifiable B reception, reception item, or destination or allocation relationship is returned through the purchase detail, receiving selectors, or existing purchase API responses

#### Scenario: Purchase viewer has no reception view grant
- **WHEN** a non-superadministrator with purchase view permission but no reception view grant views a purchase or requests its relationships through an existing purchase API
- **THEN** the purchase and its authorized aggregate values remain available
- **AND** identifiable reception data is not returned, even for a store assigned to that user
