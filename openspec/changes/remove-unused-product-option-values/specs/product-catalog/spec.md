## ADDED Requirements

### Requirement: Remove one unused saved value from Product Edit

Product Edit SHALL offer an inline, accessibly named removal action for one saved option value when it is not referenced by any saved variant and at least one other saved value remains on the same option. The actor SHALL have the existing `product.edit` grant for Edit and `product.delete` for the persisted mutation. The removal path SHALL enforce its existing server authorization, the full product–option–value ownership chain, and any existing applicable record and assigned-store scope. It SHALL NOT grant new permissions or scope.

The Edit action SHALL identify the value and option before explicit confirmation, offer a neutral **Cancel**, and remove only the selected value. It SHALL NOT alter the option, sibling values, variants, or variant associations, and SHALL NOT submit or reset the unrelated Edit draft. The same variant-reference protection SHALL apply at the write boundary even when the screen is stale, regardless of a referencing variant's state, stock, or operations. The Edit flow SHALL NOT offer the action for the last saved value; this requirement does not define the behavior of existing callers outside this flow when removing a last value.

#### Scenario: Confirm one unused removal
- **WHEN** an authorized editor opens **Presentación** with unused saved values **Día** and **Noche** and confirms **Remove Día**
- **THEN** Edit reflects the persisted removal of only **Día**
- **AND** **Presentación**, **Noche**, all saved variants and associations, and unrelated draft input remain unchanged
- **AND** the existing combination map reflects the current values without creating or deleting variants

#### Scenario: Cancel or remove a draft chip
- **WHEN** the editor cancels the saved-value confirmation
- **THEN** no write occurs and the chip and draft remain
- **AND** removing an unsaved chip remains a local action with no saved-value confirmation or request

#### Scenario: A saved variant protects a value
- **WHEN** a value is referenced by a saved variant, including an archived variant with no stock or operations
- **THEN** the Edit action is unavailable for that value
- **AND** the server rejects a deletion of it and leaves the value and variant association intact

#### Scenario: The value becomes used after Edit opens
- **WHEN** an editor confirms removal from a stale Edit view after a variant has saved a reference to that value
- **THEN** the server rejects the deletion without a partial write
- **AND** Edit explains that the value is now in use without clearing unrelated input or showing a success

#### Scenario: The last saved value is outside this Edit flow
- **WHEN** an option has only one saved value, even if another value is still in the local draft
- **THEN** Edit does not offer saved removal for that value
- **AND** if another removal makes the selected value the last one before the confirmed Edit action writes, that Edit action is rejected without emptying the option or clearing the draft

#### Scenario: Permission or record scope does not allow removal
- **WHEN** an actor lacks `product.edit` for Edit or `product.delete` for the removal, or the requested records fail nested ownership or existing applicable record or assigned-store scope
- **THEN** Edit or the removal is unavailable as appropriate, and the server rejects requests outside their respective authorization or record boundaries
- **AND** neither the intended records nor any other product's records change
