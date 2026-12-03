# Proposal

## Why

Settings saves can leave inconsistent reads, and the existing Settings API offers a second write path with different checks. Administrators need one reliable outcome: either a valid save becomes visible on subsequent affected reads, or none of it takes effect.

## What Changes

- **Proposed scope revision (CFG-02 / #59):** The owner confirmed no external application uses the software's APIs and authorized drafting this retirement proposal. Punto 43 established equivalent checks for available channels and coherent saved reads. Rather than build parity for a channel that would cease serving, this draft proposes retiring both Settings API endpoints and providing the reliability fix through the existing Inertia management flow. Leave API authorization and safeguards unchanged while those endpoints remain; no interim exemption or deployment with a partially retired Settings API.
- **BREAKING:** Retire only `GET /api/v1/settings` and `PUT /api/v1/settings`, with no replacement API. Existing web forms keep their valid request and response contracts, but unknown and out-of-group setting entries are rejected rather than silently skipped.
- **Reliability contract:** Admit only supported settings for the web operation; reject the entire submission on invalid input or an applicable protection and persist atomically. Subsequent per-key, grouped, direct web and shared Inertia reads see committed values. A failed save leaves prior values intact and can be retried normally. Preserve the separate trusted installation flow and its transaction boundary.
- **Observed, not runtime-verified:** The API controller accepts raw entries and does not clear the shared Inertia cache. The web service updates rows in a loop without a batch transaction. The internal single-key helper does not clear shared Inertia settings itself. See `openspec/specs/settings/discovery.md`, “G-CFG-02,” and the design evidence.
- **Consumer and audit boundaries:** The Settings screen uses the web routes. The scoped lookup found the Settings-only wrapper and regression references but no active internal product consumer. Recheck before execution and stop for review if a required consumer appears. AUD-04/#68 owns the detailed audit event contract; CFG-02 supplies a group-write boundary that distinguishes committed changes from failures.

## Capabilities

### New Capabilities

None.

### Modified Capabilities

- `settings`: Retire the two Settings API endpoints and preserve authorized Inertia management with all-or-nothing saves, coherent reads and the existing installation boundary.

## Non-Goals / Exclusions

- No new account-eligibility rules (AUTH-01/#35), group reorganization or newly editable keys (CFG-01/#58), currency derivation/post-use trigger (CFG-03/#60), precision/rounding semantics (CFG-04/#61), or timezone transition rules (CFG-05/#62). Existing applicable protections must not be weakened.
- No other API retirement or replacement endpoint, store-scoped settings, installation redesign, database file or schema changes, visual changes, or universal audit redesign. No exactly-once or application-wide cache guarantee.

## Impact

**Progressive Module Standardization acceptance:** Keep the scoped Settings web controller thin and `final`, with authorized Form Requests and a transactional service. Preserve the existing web contracts, grouped Inertia props, shared resources and unrelated routes. Limit backend changes to Settings persistence, its read/cache boundary, narrowly needed setup integration and retirement of the two API registrations and their exclusive controller. Frontend cleanup is limited to the Settings-only `useSettingClient.ts` wrapper if still orphaned at execution review; keep the Vue screen and shared client/types unchanged. No visual gate or paginated list redesign.

**Review example:** If a manager submits a valid business name together with an unsupported key through the Settings page, the whole save fails and the old name remains visible. A corrected web save updates subsequent affected reads; after retirement the old API URLs cannot read or change that value. This draft is for review only; it does not supersede the baseline or lift the execution hold.
