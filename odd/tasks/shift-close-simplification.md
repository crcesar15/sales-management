# #54 — Shift close simplification

Base: `ff8a9e4da9b5bd663465620307507956a5d41e05`.
Integrated on `development` as `1c67c10d` (`feat: simplify shift closure review`).
Scope: Web and POS shift closure. The standalone #56 verification matrix was out of scope.

## Specs

- S1 — Count before revealing expected amounts. Preserve exact cash differences and require explicit authorization and a reason for exceptional closure. Do not offset unresolved QR amounts against cash. Retain aggregate QR evidence without attributing it to an unverified receipt.
- S2 — Let operators explicitly select a group of eligible drafts to discard separately from closing the shift. Revalidate the entire group when submitting.
- S3 — Allow a reconciled shift to close normally after midnight. Record the actual closing time and preserve the opening business date and existing permissions. Keep normal closure blocked when the historical opening date is unknown.
- S4 — When eligibility changes after review, discard none of the selected drafts and show the remaining blockers.

## Tasks

- T1–T2 — Confirm the base and align the shift specification without changing adjacent Sales or Collections behavior. Complete.
- T3 — Prepare isolated dependencies and seal the HTTP tests against the initial failures. Complete.
- T4–T5 — Implement the shared closure review and atomic draft discard. Complete.
- T6 — Run scoped checks, browser smoke and accessibility tests, and independent review and HTTP verification. Complete within the limits below.

## Log

- L1 — The owner approved the scoped workflow and chose to discard none of a draft group if a member became ineligible after review. Implementation and isolated dependency setup were authorized separately.
- L2 — The initial HTTP run produced eight expected failures, including ordinary late closure, draft selection, and QR evidence. The test seal was updated only to separate expected shift state changes from assertions that sale, payment, and receipt data stayed unchanged.
- L3 — The final candidate build, TypeScript check, scoped ESLint, PHP syntax, Pint, and scoped PHPStan passed. Repository-wide ESLint still reported the unchanged baseline of 24 errors and 3 warnings. The related PHP run completed with 3,645 assertions and no failures; Pest reported 152 deprecated cases.
- L4 — Browser smoke passed 14/14. The accessibility audit initially found insufficient contrast for a secondary action. After a page-scoped light-theme correction, the unchanged audit passed 8/8 and smoke remained 14/14.
- L5 — Independent static review found no blockers. Initial independent runtime verification could not establish an isolated environment. In a later authorized run, the verifier confirmed the sealed candidate in a scratch checkout using SQLite in memory. It ran six targeted HTTP test files with 1,659 assertions, no failures, and 63 deprecated cases. These results apply to the historical candidate, not to a new run on the current `development` tip.
- L6 — Browser checks used mocks and do not establish server persistence or production lock behavior. SQLite does not establish production lock behavior either. Real-touch testing, the full tablet theme matrix, and the standalone #56 matrix were not run.
- L7 — During worktree cleanup, comparison confirmed the functional changes and specification on `development`. The later Web presentation and some translated wording differ from the historical candidate. No tests were rerun during this comparison.
