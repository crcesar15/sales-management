# Proposal

## Why

Settings must reflect committed values after a save. Review of the current cache-lock implementation found that a stale value can outlive a successful save and that a cache timeout can report failure after the settings have already committed. These are source findings, not runtime reproductions.

## What Changes

- **Proposed scope revision (CFG-02 / #59):** The owner confirmed no external application uses the software's APIs and authorized drafting this retirement proposal. Punto 43 established equivalent checks for available channels and coherent saved reads. Rather than build parity for a channel that would cease serving, this draft proposes retiring both Settings API endpoints and providing the reliability fix through the existing Inertia management flow. Leave API authorization and safeguards unchanged while those endpoints remain; no interim exemption or deployment with a partially retired Settings API.
- **BREAKING:** Retire only `GET /api/v1/settings` and `PUT /api/v1/settings`, with no replacement API. Existing web forms keep their valid request and response contracts, but unknown and out-of-group setting entries are rejected rather than silently skipped.
- **Owner-confirmed planning revision:** Read per-key, group and shared settings directly from the database instead of keeping a persistent Settings cache. Ignore old entries without a global flush. This replaces the cache-invalidation mechanism originally planned under Punto 43, not its goal of coherent reads. Keep the Settings API retirement in scope as already planned; do not revisit other APIs.
- **Reliability contract:** Admit only supported settings for the web operation; reject the entire submission on invalid input, including malformed JSON, or an applicable protection and persist atomically. Subsequent per-key, grouped, direct web and shared Inertia reads reflect the database result, preserving types, defaults and response shapes. A rolled-back save leaves prior values visible to subsequent requests and can be retried normally. Preserve the separate trusted installation flow and its transaction boundary.
- **Consumer and audit boundaries:** The Settings screen uses the web routes. The scoped lookup found the Settings-only wrapper and regression references but no active internal product consumer. Recheck before execution and stop for review if a required consumer appears. AUD-04/#68 owns the detailed audit event contract; CFG-02 supplies a group-write boundary that distinguishes committed changes from failures.

## Capabilities

### New Capabilities

None.

### Modified Capabilities

- `settings`: Retire the two Settings API endpoints and preserve authorized Inertia management with all-or-nothing saves, coherent reads and the existing installation boundary.

## Non-Goals / Exclusions

- No new account-eligibility rules (AUTH-01/#35), group reorganization or newly editable keys (CFG-01/#58), currency derivation/post-use trigger (CFG-03/#60), precision/rounding semantics (CFG-04/#61), or timezone transition rules (CFG-05/#62). Existing applicable protections must not be weakened.
- No other API retirement or replacement endpoint, store-scoped settings, installation redesign, schema/data change, consumer-logic changes, visual changes, or universal audit redesign. The only proposed `database/` cleanup is the now-obsolete settings eviction call and import in the existing setup seeder. Permission and other application caches are unchanged. No production concurrency, latency or exactly-once guarantee.

## Impact

**Progressive Module Standardization acceptance:** Keep the scoped Settings web controller thin and `final`, with authorized Form Requests and a transactional service. Preserve existing web contracts, grouped Inertia props, shared resources and unrelated routes. The revised work is confined to Settings reads and removal of their cache coordination, including the single setup seeder cleanup. The already scoped API retirement and wrapper cleanup remain acceptance checks, not new frontend work. Keep the Vue screen unchanged; no visual gate or paginated list redesign. Compare before/after SQL query counts for grouped Settings and representative existing consumers on disposable fixtures before accepting the revised implementation.

**Review example:** If a manager saves a new business name and an old cache entry still contains the former name, the next Settings page and shared props show the committed new name. If the transaction rolls back, the next request sees the original name. This revision does not supersede the baseline or authorize changing code or the sealed tests.
