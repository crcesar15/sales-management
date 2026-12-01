# Proposal: Keep authentication secrets out of audit history (#37)

## Why

The user update service passes changed account attributes to a manual audit writer after replacing a password. The password is cast to a hash, but the hash is itself secret. Preventing new unsafe writes cannot protect readers of older entries.

## What Changes

- On account creation and update, protect both model-generated and manual activity, including nested properties. Record that a password was replaced, not its value.
- Protect the audit response before it reaches any client. For old and new entries, retain safe descriptions and reviewed numeric/state before-and-after values, including recorded costs. For a proven change to a recognized human-text field, report only which field changed (for example, “Correo modificado”). Neither text value is sent, displayed or used to match searches. This consultation decision does not change what the approved writers record or modify any stored history.
- Deliver the first page and subsequent queries directly through `/activity-logs` as protected Inertia page data. **BREAKING:** after the sole consumer works independently, retire `GET /api/v1/activity-logs` (`api.v1.activity-logs`); no replacement public API or redirect.

## Capabilities

### New Capabilities
None.

### Modified Capabilities
- `audit-activity-logs`: revise global read-only access to use Web consultation only and specify write and consultation checks for the two secret-protection requirements. AUTH-03 and AUD-01 share issue #37; no separate Users/Roles delta.

## Evidence and decisions

**Observed in source:** `app/Services/UserService.php:65–96,119–137` records status explicitly on create but passes `getChanges()` on update. `app/Models/User.php:63–70,103–112` excludes password from automatic logging and hashes it. `tests/Feature/UserActivityLogTest.php:69–85` inspects two diff buckets after direct model update, not the service or full entry. `ActivityLogResource` returns the stored description and two diff buckets, not arbitrary custom properties. This is static evidence of risk, not a reproduced leak.

**Owner-confirmed:** G-AUD-01 refines the earlier G-AUTH-03 investigation. Preserve global, permission-gated read-only access and recorded price visibility. Historical read safety cannot depend on cleanup.

The owner confirmed the Web screen is the only audit API consumer and approved its migration followed by retirement of this endpoint alone. The present screen calls `useActivityLogClient` on first load and for subsequent queries; an empty Inertia shell would not meet the revised outcome.

**Open question, nonblocking:** Whether deployed records ever contained secrets is unknown. Do not inspect them to answer it.

## Non-goals / exclusions

No historical cleanup, scan, purge, backfill, schema or permission changes. No password policy, account access redesign, new authentication events, deduplication, cost collection, new audit details, filters, exports, or unrelated AUTH/AUD work.

## Impact

**Progressive Module Standardization:** apply the Laravel and route rules to the User logging model/service and audit list query, request, Web controller and resource collection. Align only `ActivityLogs/Index.vue` with the admin list rules, `DESIGN.md` and `PRODUCT.md`; retain its read-only purpose. Preserve shared resources, types and helpers. Retire only route-exclusive code; no other endpoint, module, shared layout or theme changes. No new dependencies. This planning update stops at validated artifacts; it does not expand the owner's bounded execution authorization.
