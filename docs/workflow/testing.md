# Testing Rules

## Framework

- Pest 4 with Laravel plugin — never PHPUnit-style tests
- Create tests with `php artisan make:test --pest {name}` (feature test by default)
- Add `--unit` for unit tests — most tests should be feature tests

## Running Tests

Before running Pest, verify that Laravel is using a disposable test database. For routine runs, set `XDEBUG_MODE=off` on the command to avoid Xdebug overhead without changing global PHP settings.

```bash
XDEBUG_MODE=off php artisan test --compact --filter=testName
XDEBUG_MODE=off php artisan test --compact --filter=UsersTest
XDEBUG_MODE=off php artisan test --compact
```

For Xdebug coverage, use `XDEBUG_MODE=coverage` instead and add `--coverage` to the test command. For step debugging, use `XDEBUG_MODE=debug` with your debugger configured.

After correcting a failure, rerun the narrowest check that reproduces it before rerunning the suite. Run the applicable suite at the work-unit checkpoint, or earlier if risk warrants it. Reuse recorded passing evidence when the revision, inputs, and check still match; narrow reruns do not replace required suites or independent verification.

## Browser validation

Run browser validation only in an isolated checkout with installed dependencies and a built frontend. Do not use an operational `.env`, database, or server. `public/hot` must be absent; the launcher refuses to run otherwise. The launcher creates a temporary application root and a new file-backed SQLite database, verifies the SQLite connection before migrations, seeds synthetic data, and starts Laravel on `127.0.0.1:31847` by default. It does not reuse a server. The browser blocks requests outside that origin, including remote fonts. The temporary application root is removed when the launcher stops normally.

Reuse an existing frontend build only when you can verify that its inputs and build environment still match the current checkout. Otherwise, rebuild before browser validation.

```bash
npx playwright install chromium --only-shell
npm run build
npm run test:e2e
```

The default Chromium smoke checks use a real synthetic login, desktop filtering and editor, and the mobile dark editor. The selected port must be free. If another worktree uses 31847, set `PW_TEST_PORT` for one run, e.g. `PW_TEST_PORT=31861 npm run test:e2e`. Use a decimal port from 1 to 65535 without leading zeros. Only the port changes; the test origin remains restricted to IPv4 loopback. Install the matching Playwright Chromium browser separately if it is missing; do not run the tests against a different application.

### Agent runs and failure diagnosis

From the isolated checkout root, agents use the wrapper for routine runs and narrow the selection while iterating:

```bash
bash scripts/ai/playwright.sh
bash scripts/ai/playwright.sh tests/Browser/smoke.spec.ts:13
bash scripts/ai/playwright.sh --grep 'desktop defaults to all'
bash scripts/ai/playwright.sh --last-failed
```

The wrapper forwards arguments to Playwright and uses its `failures` reporter. It prints counts, failure locations, the runner's exit status, and paths to intact stdout and stderr in a private temp directory outside `test-results/browser/`. On failure, inspect the relevant section of stdout for test or runner errors and stderr for launcher or npm diagnostics. If startup needs more detail, explicitly set `DEBUG=pw:webserver` for a diagnostic run; keep the logs local.

Use `--last-failed` only immediately after the relevant failed run in the same checkout: it uses the previous run's saved selection state, not failure history. An intervening full or focused run can replace that state; if it is missing, use an explicit selector. Focused runs do not replace any required check.

Inspect only the relevant retained `trace.zip`, and close it before running Playwright again:

```bash
npx playwright trace open 'test-results/browser/<failed-test>/trace.zip'
npx playwright trace actions --errors-only
npx playwright trace console --errors-only
npx playwright trace close
```

Replace `<failed-test>` with the directory reported for the failure. If you need the ZIP after the next run, save it in a private local temp directory first. Traces and logs can contain sensitive data: do not paste or upload them raw, and remove local diagnostic copies and the wrapper's log directory when finished.

### Visual comparison and accessibility audit

These are explicit local checks, not CI gates. Visual baselines are machine-specific local files in `tests/Browser/__screenshots__/`, not repository artifacts. Generate and compare on the same machine, browser version, fonts and viewport:

```bash
npm run test:e2e -- --project=visual --update-snapshots
npm run test:e2e -- --project=visual
npm run test:e2e -- --project=audit
```

Run `bash scripts/ai/playwright.sh --project=timezone` by itself for the real Settings confirmation flow. The dedicated project seeds Settings in its temporary database and uses a Tokyo browser to check both business zones independently.

Run `npm run test:e2e -- --project=navigation-return` exactly as shown for Dashboard → variant → Dashboard. Do not use the wrapper or append Playwright flags: only a standalone project selection enables the fulfilled-sale seed. The default smoke suite requires an empty product catalog.

Inspect differences before updating snapshots; remove temporary snapshots when finished. The axe audit prints and attaches all violations for the list and dialog; serious or critical findings fail the audit without waivers. Results and failure artifacts are written to `test-results/browser/` and replaced on the next run; inspect and remove them when finished. A forced termination may also leave a `sales-browser-*` application root in the system temp directory; remove it after confirming the server stopped.

### UI validation levels

Use the highest applicable level. Keep required tests, accessibility checks, type-checking and review. Reuse valid evidence; repeat checks affected by later changes.

| Level | During iteration | Before closing |
|---|---|---|
| 1 — Local visual change | Inspect the affected state and measure the relevant detail. | Confirm the result in the affected layouts. |
| 2 — Interaction | Test the changed behavior and directly affected paths. | Run the module suite when the flow is ready, or earlier if risk increases. |
| 3 — Module flow | Test each affected path as it becomes ready. | Run the module suite once for the complete flow before owner review. Treat Create and Edit as one flow when they share a form. |
| 4 — Cross-module change | Check affected consumers. | Run the general browser regression (smoke and audit) when the shared change stabilizes, or earlier if impact is uncertain. |

Beyond required coverage, add permanent visual tests for stable, measurable rules and consequential regressions. Measure experimental spacing without freezing it in a test.

At flow completion, check phone and desktop layouts in both themes. Include portrait and landscape tablet views when layout or interaction differs. Test transitions when input, validation or focus could be lost. Check both themes immediately when colors, contrast or visual states change.

During iteration, run non-fixing ESLint checks on changed frontend files. Run `npm run lint` at issue close and for global changes. Capture or reuse the pre-change baseline before editing and apply the [existing lint debt rule](product-workflow.md#automatic-feature-branch-commit-checkpoints--test-tampering-guard) before any checkpoint that requires it. A scoped pass alone does not establish a repository-wide pass.

### Design System Verification

Select checks by the affected task and risk. Record what was actually exercised, what remains unverified, and why. These checks use the isolated browser setup above, not a new CI gate.

| Scope | Check |
| --- | --- |
| Controls | Accessible names, keyboard and touch operation, visible focus, and contrast in both themes at rest, on hover, and when pressed. Check invalid and read-only states for legibility and disabled controls for recognizable unavailability. |
| Forms and dialogs | Associated labels and persistent errors, preserved input, focus entry and return, Escape and unsaved-work protections. On field validation failure, verify one toast counting distinct invalid fields, no linked error summary, and visible focus on the first invalid control even in a closed section. Check both client and server validation. For a form-level failure alone, verify the explanation without a field count or a focus jump. |
| Lists | Search, draft and applied filters, sorting, pagination, and reachable authorized actions after reflow. See [Administrative list checks](#administrative-list-checks). |
| Pages and navigation | Heading hierarchy, permitted destinations, return context, and essential actions at representative widths. Check safe areas, fixed bars, toasts, and the on-screen keyboard where relevant. |
| Shared theme or typography | Representative consumers in light and dark themes. Before font-sensitive captures, verify that the local font loaded and rendered the sample text; a CSS declaration alone is not proof. |
| POS | Preserve the shift and current order through product search. Check that lines, totals, and the available action remain usable. |

Use `DESIGN.md` for contrast targets and distinguish control boundaries from decorative separators. Check applicable states in the rendered interface; calculated token contrast alone does not verify a component.

#### Administrative list checks

Use representative synthetic records spanning multiple pages. In addition to automated assertions, inspect screenshots in both themes for blank or truncated selections, unreadable identifiers, and clipped actions or pagination.

- Delay a response, then search immediately after applying a filter or try to change pages during sorting. Verify that the URL, applied controls, rows, and highlighted page agree when requests finish.
- Open a valid non-default query URL, including a supported page size outside the usual presets when allowed. Check that controls display the applied values. For an out-of-range page with matching records, verify that returning to page one preserves the query.
- Resize across the table and stacked layouts with filters or record details open. Check that dismissal does not apply draft changes and that focus returns to the appropriate control as described in [Responsive behavior](../../DESIGN.md#14-responsive-behavior).
- Resize in both directions between table and stacked layouts while typing in the search field with a partial text selection. Verify that the value, focus and selection survive the transition.

## Test Conventions

- Use `RefreshDatabase` trait for database tests
- Create models via factories: `User::factory()->create()`
- Check for factory custom states before manually setting attributes
- Use `fake()` or `$this->faker` for test data — follow existing conventions in the test file
- For API tests, use `getJson()`, `postJson()`, `putJson()`, `deleteJson()` (not `get()`, `post()`)

## Seeder Dependencies

- Pest auto-seeds `RoleSeeder` and `PermissionSeeder` before every test (configured in `tests/Pest.php`)
- When creating test users, assign permissions explicitly: `$user->givePermissionTo(PermissionsEnum::X)`
- When testing authorization, create a user and assign only the permissions needed for the test

## Factory Conventions

- All factories are `final class` with `@extends Factory<Model>` PHPDoc annotation
- Use enum values in factories: `'status' => SalesOrderStatus::DRAFT->value`
- Use nested factory calls for required relationships: `'customer_id' => Customer::factory()`
- Use factory states for specific scenarios (e.g., `User::factory()->inactive()->create()`)

## Known Issues

- `storage/logs/laravel.log` has permission issues — use `getJson()` instead of `get()` for forbidden assertions to avoid log write failures
