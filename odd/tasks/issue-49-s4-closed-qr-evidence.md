# Issue #49 S4 — reject closed-shift QR reassignment without receipt evidence
Branch `issue-49/s4-closed-qr-receipt`; base `35dd662033d0359a5e66f752c4109e7376d020ae`.
Narrow bug fix only; S4 as a whole, A10, S5, #50, and existing #44/#48 T5 controls remain outside this work.

## Specs

- S1 · “Rechazar el QR sin recibo vinculado antes de mutar datos.”
- S2 · “preservando los QR válidos y el comportamiento del efectivo histórico”
- S3 · “Sin extender a S4 completo, merge ni push.”

## Tasks

- [x] T1 · S1–S3 · Reproduce the missing-linked-QR outcome through the existing Web route, add a narrow regression, and correct the evidence gate while preserving linked QR and eligible historical cash. · Route: bounded writer · Commit: `8830d291fd665e2c3ee216b2a96319d7039443a3` · Risk: item 1 (historical financial data protection).
- [x] T2 · S1–S3 · Independently verify exact public behavior, unchanged financial and shift evidence on rejection, and compatibility with valid receipts; record local checkpoint. · Route: independent verifier and parent · Commit: `8830d291fd665e2c3ee216b2a96319d7039443a3` · Risk: item 1 (historical financial data protection).

## Log

- L1 · Owner: “OK, coordina con esa sesion para continuar en el worktree 49”.
- L2 · Owner selected “Autorizar la corrección acotada de #49” after the isolated A2 QR diagnosis. Existing historical cash fallback and the already-approved linked QR flow must remain unchanged.
- L3 · Read-only source check located the generic no-link fallback in `app/Services/ReceiptReassignmentService.php:238–259`. Diagnostic at exact base exited 1, 345 assertions, three cases with baseline deprecations and one defect: a QR with no SalesReceipt→payment link unexpectedly reassigned 60, changed balances 90/100→150/40 and wrote reassignment/ledger/audit. Wrong-customer and insufficient-capacity requests rejected; linked QR succeeded without changing the closed shift. Evidence: Engram #162; `/tmp/sales49-a2.QnFwjJoc/result.md`, test and Pest logs if still available.
- L4 · Original #49 session ceded writing to coordination and stopped its jobs. New branch from current development; existing original branch at `cf0dadcc` and untracked ODD note blob `15581afd01b1b994346d4c598a9d623861a06a19` preserved. `closure-44-48` is a reference only. No schema migration, public route, operational data, publication, or adoption of unsupported QR evidence authorized.
- L5 · T1 worker `my7o8bab-o-yx17` observed RED on the new Web regression (exit 1, 60 assertions; missing receipt error after HTTP 302) and GREEN after gating the QR-only legacy fallback (exit 0, 2 cases/204 assertions); 3 existing closed receipt tests passed (556 assertions). All passing cases show previously seen deprecation notices. Verified SQLite `:memory:` and candidate-local autoload. Parent confirmed two PHP syntax checks, `git diff --check`, the one-line guard diff, original note hash, and unchanged development/shared refs. Candidate SHA-256: service `67408b7c9f9d5b7ca3af6a52cfa5bc9b514370344a9afd89ecef3e7c3053bc1e`; test `6c91acbcdbaf3d1da8369dff3e9e92bb564e1a62554b9af926a6c6b58dcf5f9e`. Independent verdict was pending at that checkpoint.
- L6 · Independent `my7oga43-p-0jtg` PASS for S1–S3 at the exact candidate hashes. In disposable SQLite :memory:, focused Web regression exited 0 (2 tests/204 assertions) and closed-reassignment compatibility exited 0 (3 tests/556 assertions), no failures, with deprecation notices. Rejection returned the exact `receipt` validation error and no success; balances 90.00/100.00 and frozen shift, applications, receipts, ledger, audit and counts equal before/after. Linked QR still reassigns 60.00 with balances 150.00/40.00, preserved shift and no recollection; historical cash and date-only QR pass. PHP lint and whitespace checks pass. No MySQL, browser, broad suite, original T5 replay or operational data used.
- L7 · Parent matched both independently reviewed SHA-256 hashes before committing only the service and new test at `8830d291fd665e2c3ee216b2a96319d7039443a3`. `development` stayed `35dd6620`; prior #49 branch `cf0dadcc`, its untracked note, and `closure-44-48` preserved. No push, merge, published issue change, or full S4/A10 claim.
