# VIS-01 · Shared visual foundations (#69)
Base: development f4e9efb6. Local U0–U5 only. No GitHub/board, publishing, integration, operational data, login redesign, navigation or business changes.
Authority: approved proposal; PRODUCT.md:14-21,43-62; DESIGN.md:162-221,278-280,292-307; docs/workflow/testing.md:17-54.

## Specs
S1. “Configure the approved Operational Navy and Zinc palettes through shared semantic tokens.” “Correct primary button contrast across normal, hover, pressed, and focus states in both themes.” “Distinguish structural separators from editable control boundaries.” Aura, .app-dark, 4.5:1 text, 3:1 boundaries/focus.
S2. “Serve Atkinson Hyperlegible Next locally, including its license, without external font dependencies.” “Preserve the independent Noir login application.” Verify rendered weights 400–700, glyphs, tabular numerals and fallback.
S3. “Establish shared typography, density, geometry, and numeric alignment conventions.” “Preserve flat resting surfaces and reserve shadows for overlays.” “Resolve conflicting global CSS and Sass declarations within the authorized scope.” Admin 44/48 px, flexible rows, 16 px card padding, 6/8/12 px radii; POS 48/56 candidates only.
S4. “Position global toast notifications at the top center of the viewport while preserving notification groups.” Preserve pos, explicit lifetimes, default 3000 ms, safe area and shift bar. Check duplicates and obscured focus.
S5. “Verify representative shared-component consumers without introducing functional regressions.” Synthetic isolated Playwright, visual, axe, lint baseline, type-check, build, independent review. Light/dark, 390/768/1024/1280 px, keyboard, zoom, motion, long form, dialogs, POS and Noir. #70 pilot, Products exceptions, Activity Logs #37. Do not absorb #2/#24/#58/#71/#72.

## Tasks
T1 U0 [active] S1–S5 · Coordinator: GPUI isolation, baseline and test contract · commit pending
T2 U1 [pending] S1 · Frontend: Aura and semantic states · commit pending
T3 U2 [pending] S2 · Frontend: local type and license · commit pending
T4 U3 [pending] S3 · Frontend: density, surfaces and cascade · commit pending
T5 U4 [pending] S4 · Frontend: shared toast hosts · commit pending
T6 U5 [pending] S5 · Coordinator + independent verifier: regression matrix · commit pending

## Log
L1. Apruebo la propuesta
L2. autorizo
L3. U0–U5 — Confirmar cumplidas la investigación general y la revisión transversal, levantar la pausa local y ejecutar la propuesta completa, incluidas las verificaciones aisladas y la revisión independiente.
L4. Cuando usabamos opencode, el worktree se creaba dentro de .opencode. Puedes buscar en la informacion de gentle-shell si hay alguna opcion similar, sino estoy de acuerdo en crearlo dentro de html'
