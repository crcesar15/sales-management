# CUS-01 — Dedicated customer forms and lists

Worktree `cus-01`, branch `refactor/customer-form-cus-01`, base `53bd7878049cf20aa40a372e55ce744d8a54f34b` (`development`). Keep #41 on `feat/cus-01-shared-customer-email` at `69d006ff`.
Sources: `openspec/specs/customers/spec.md`, `DESIGN.md`, and `docs/workflow/vue-frontend.md`. The latest scope was authorized via the in-chat scope question (L4).

## Specs

- S1 — “Guardar al final, una columna por defecto, sin alterar permisos, validación ni navegación.” Maintain the prior form verification evidence; only dedicated return behavior is superseded by S3.
- S2 — “No toques el alta rápida dentro de una venta, archivo/restauración ni el tablero. #41 ya está en commits locales y no debe mezclarse con la refactorización.”
- S3 — “Si, pero no estan acordes a lo que esta en DESIGN.md y el listado debe ser parte del refactor”
- S4 — “Sí, implementá y verificá la ampliación”

## Tasks

- T1 · S1–S2 · Coordinator · Done: original shared form layout and dedicated flow verification; source work unit `9d031aa6`.
- T2 · S2–S4 · Read-only explorer + coordinator · Done: mapped shared list, canonical pattern, existing Inertia contracts and safe same-channel return; no commit.
- T3 · S2–S4 · Scoped list writer · Done: shared responsive list and server-backed query controls verified; work unit `refactor: align shared customer lists with the design standard`.
- T4 · S1–S4 · Scoped form-navigation writer · Done: same-channel return and query preservation verified; source work unit `9d031aa6`.
- T5 · S1–S4 · Coordinator + independent review · Done: 23 browser cases passed; final polish and seeded preview verified and handed off for owner acceptance; no publication or commit.

## Log

L1 — Original request:

> Nueva sesión: Refactorización del formulario de clientes — cus-01. El dueño pidió abrir esta sesión específicamente en el worktree /var/www/html/sales-management/.agents/worktrees/cus-01, no en el checkout principal. Publicá el tema con area customers y topic customer-form-refactor-cus-01. Confirmá cwd, rama y estado. Empezá solo lectura: revisá AGENTS.md, los gates y odd/tasks/cus-01-shared-customer-email.md. Proponé una refactorización acotada del formulario compartido de alta y edición de Admin y POS: Guardar al final, una columna por defecto, sin alterar permisos, validación ni navegación. No toques el alta rápida dentro de una venta, archivo/restauración ni el tablero. #41 ya está en commits locales y no debe mezclarse con la refactorización. No edites ni cambies de rama todavía: presentá el alcance y cómo aislar el cambio en este worktree antes de implementar. Respondé en español rioplatense.

L2 — Owner: “Lo autorizo, continúa”. Shared form markup only, plus `tests/Browser/customer-form.smoke.spec.ts`. Build, type-check, scoped ESLint, four RED/GREEN browser cases, independent static review, 12 responsive create cases and eight responsive edit cases (+ Back in both channels) observed. ESLint global 27 existing diagnostics and zero new. No commit; preview started at `127.0.0.1:31868` with disposable SQLite for owner review.

L3 — Owner scope correction:

> Si, pero no estan acordes a lo que esta en DESIGN.md y el listado debe ser parte del refactor

L4 — Owner selected “Sí, implementá y verificá la ampliación” to the question “¿Querés que implemente ahora la ampliación del refactor al listado y al regreso desde alta y edición en Admin y POS?” The presented scope included table on wide layouts, stacked rows on compact layouts, accessible search/filters, server pagination and separate result states; Back returns to the channel's list and preserves the applied search, filters and page when arriving from that list. Preserve permissions and current business rules and S2 exclusions. Keep existing preview stable until replacement validation.

L5 — Exploration found one shared `CustomerList.vue`, backend support for existing query keys, and a `goBack()` call that ignores the undeclared POS `back-url`. Keep implementation frontend-only, preserve current post-Save redirects, and build **Back** only from the channel's list route plus allowlisted list-query values. Coordinate on the Inertia visit data key `from_customer_list=1` to distinguish trusted-in-shape query values from plain direct entry. Query keys: `filter`, `status`, `order_by`, `order_direction`, `per_page`, `page`; never consume arbitrary redirect URLs. Adopt the compact dedicated Admin page header within the form only; don't change either global shell. The original preview's frontend build is the RED baseline; workers must not overwrite it or run checks against the demo server.

L6 — T3/T4 initially passed 20 integrated browser cases (`job-12`). Corrected the list fixture to search First Name (the existing search excludes business name); the corrected five RED cases failed at the expected missing controls (`job-11`). The navigation writer observed 11 expected RED cases before changes. Independent review found custom `per_page` dropped by Back and no escape from an empty Active filter. Three focused RED outcomes confirmed both (`job-15`); both fixes passed static re-review `myahgx9v-b-heeu`. Both channels now preserve positive safe-integer page sizes; the empty catalog state is reserved for unfiltered `all`, while a filtered zero-result state offers query clearing. Final stricter ESLint on all changed frontend and test paths and Vue type-check exit 0; project-wide ESLint exit 1 with the same 27 existing diagnostics (`job-17`). Final full affected browser run and seeded preview checks pending.

L7 — Final integrated test run `job-16`: build exit 0 and 23/23 browser cases passed after the edge fixes. The follow-up preview on `127.0.0.1:31873` (`job-18`) uses a separate build and disposable SQLite; `job-19` seeded 25 active and 5 inactive customers, confirmed page 2 and direct table/stack switch and real create/edit Back journeys in both channels at 390/1440 in both themes. Screenshot inspection exposed cropped sales-order heading and fixed-width contact wrapping; a small list typography-only patch makes headers/values wrap and numeric values align right. Scoped lint for that polish passed (`job-20`); the final rebuild and rendered text-fit/pagination probe passed in both channels, both themes, and at 390/1440 (`job-21`). The numbered count is aligned right without clipping the heading or email. Preview 31873 passed HTTP health and was opened for owner review; prior preview 31868 was not touched. No general suite or PHP tests run (frontend-only, affected module covered); no new workflow rule needed. No commits were made before explicit acceptance of the visual round.

L8 — Owner accepted the visual round and selected local fast-forward delivery to `feat/cus-01-shared-customer-email`: “Quiero que los commits del refactor esten en feat/cus-01 con fast forward”, clarified as “Los commits del refactor estan en refactor/customer-form-cus-01, quiero que esos commits esten en feat/cus-01-shared-customer-email”. Keep the two source work units reviewable; replay them from #41 at `69d006ff` and verify the combined candidate before moving the destination with `--ff-only`. No history rewrite, push or board change. The list unit exceeds the approximate 400-line guideline because the shared screens, list controls and browser assertions are one coherent behavior; no PR is in scope.
