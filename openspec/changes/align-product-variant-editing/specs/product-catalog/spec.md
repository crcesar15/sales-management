## ADDED Requirements

### Requirement: Edit product options and add one missing variant per action

Product Edit SHALL provide the same recognizable Add option, inline value entry and combination-picker controls as Create while keeping separate, explicit Edit saves. The controls SHALL state whether their action only stages a draft or persists a change. Edit SHALL apply **Selected complete variant combinations**, **Stable option structure and variant identity**, and **Preserve used option records while allowing label corrections**. The new controls SHALL NOT override existing permissions, applicable record or assigned-store scope, option locks, validation, or operation-specific destinations. They SHALL NOT write through an action whose existing server contract cannot enforce those boundaries.

#### Scenario: Stage values for a new eligible option
- **WHEN** an authorized editor adds an eligible option and confirms an inline initial value with ✓
- **THEN** the value joins that option's local draft without a write
- **AND** only the separate **Save option** action persists the option and its initial values together, without creating variants

#### Scenario: Append a value to a saved eligible option
- **WHEN** an authorized editor enters M for the saved Talla option and chooses the inline ✓ labeled to save the value
- **THEN** only M is appended and becomes available for selection once saved
- **AND** no variant is created or changed, and unrelated product edits are not submitted

#### Scenario: Cancel inline input or an unsubmitted choice
- **WHEN** the editor uses × to cancel a pending inline value or cancels an unsubmitted combination
- **THEN** nothing is written or deleted
- **AND** unrelated draft inputs and saved records are unchanged

#### Scenario: A saved combination is not selectable
- **WHEN** the Edit picker shows a complete combination whose saved value identifiers match an existing variant, including an archived variant that still reserves its combination under existing rules
- **THEN** the combination is identified as **Already exists** and cannot be selected for addition
- **AND** label corrections or option ordering do not change the match; the saved row and its authorized management actions remain in the table

#### Scenario: Add only Rojo/M
- **WHEN** Rojo/S exists, M is saved under Talla, and an authorized editor selects the missing complete Rojo/M combination and explicitly confirms manual add
- **THEN** the system creates only Rojo/M and follows the existing manual-add success destination
- **AND** it does not generate, delete, replace, or modify other variants, including the identity, values and data of Rojo/S
- **AND** when the map is unsuitable, an equivalent one-combination manual selection remains available under the same guards

#### Scenario: A rejected save preserves other work
- **WHEN** an explicit Edit save is rejected, including when a selected combination has become unavailable, incomplete, or already exists
- **THEN** the attempted change is not saved and its rejection is identified where the editor can address it
- **AND** unrelated form input, options and saved variants are preserved, and the rejected input or choice remains apparent for correction rather than silently changing to another one

#### Scenario: Permission, ownership, or state does not allow writing
- **WHEN** an actor lacks the existing edit permission, the target lies outside applicable scope, a value append targets an option not owned by the product, or the action would violate an existing structure or operational lock
- **THEN** the action is not available from the editor and the server does not accept an equivalent invalid mutation
- **AND** no product, option, value or variant is changed
