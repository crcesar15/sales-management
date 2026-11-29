# Tasks

## 1. Establish baseline

- [x] 1.1 Load `laravel-best-practices`, `vue-best-practices`, and `inertia-vue-development`; inspect current framework, build, root view, Axios, and Dashboard event paths plus Inertia 3 and Vite 8 migration guidance. Capture dependency, build, lint, type-check, and relevant test baselines without overwriting existing uncommitted changes.

  The pre-upgrade refreshed baseline had Inertia Laravel 2.0.24, Vue adapter 2.3.21, Vite 7 and Vue I18n 11; Node 22 build and type-check passed. Baseline lint recorded 25 ESLint errors, 5 warnings and 1,425 PHPStan diagnostics. Brands testing reproduced the same one failure before and after the upgrade. Migration review covered root Blade entries, Axios, Dashboard failure events, Vite and Inertia guidance.
- [x] 1.2 Use isolated synthetic data to establish browser baselines for login, Dashboard refresh and access loss, admin list/filter navigation, validation errors, POS, and image uploads. Record unavailable checks rather than contacting operational systems.

  The refreshed Inertia 2 baseline rendered login, Dashboard and a synthetic open POS shift; real session expiry redirected to Login and removed Dashboard widgets. Brands search returned matching/no-match states and the required-field message; a generated image was cropped and uploaded as a draft (HTTP 201). These checks used the disposable SQLite database, not operational systems.

## 2. Upgrade and migrate

- [x] 2.1 In an isolated copy retaining prior dependency refresh and Vue I18n changes, upgrade Vite 8 and Laravel Vite plugin 3 while retaining Inertia 2; verify Node 22 clean installation, app/login/Sass build entries, and local development/HMR behavior.

  Vite 8.4.0, Laravel Vite plugin 3.2.1 and Inertia Vue 2.3.21 passed a clean Node 22 install, build and type-check. Vite 8 served the dev client and delivered a live module update with the unchanged configured non-TLS HMR host when bound to 0.0.0.0. The initial localhost-only bind could not reach that host. TLS/HMR mode was not tested. App, login and Sass entries are present in the production manifest.
- [x] 2.2 Upgrade Laravel and Vue Inertia adapters together to v3; review v3 configuration and root markup without forced publishing. Preserve Axios clients and verify clean PHP 8.5 / Node 22 installs and asset builds.

  Laravel adapter 3.3.0 and Vue adapter 3.11.0 installed; clean PHP 8.5 Composer install in a disposable copy passed with scripts/plugins disabled, and clean Node 22 install and production asset build passed. The existing root markup and Axios clients remain; `config/inertia.php` specifies the project's case-sensitive `js/Pages` path without disabling page-existence assertions.
- [x] 2.3 Migrate Dashboard failure handling to Inertia 3, verifying actual response contracts for server error, network failure, unauthorized, forbidden, and login redirect. Preserve stale indicators, refresh controls, cancellation and non-disclosure after authority loss in ADR 0085 and `openspec/specs/dashboard-reports/spec.md`.

  Browser checks in the disposable application covered 401/403, 500, network failure, real session-expiry redirect, and permission revocation; an in-flight Dashboard refresh aborted when navigating to POS, which remained visible without uncaught page errors. Existing visible-tab polling and manual refresh logic were retained.

## 3. Verification

- [x] 3.1 Use `pest-testing` for authorized isolated tests. Run relevant Dashboard, auth, Brands, POS, API, and media tests; compare failures with the pre-upgrade baseline, never edit tests to obscure regressions or reset operational databases.

  Isolated Dashboard 11 tests/94 assertions, POS checkout 27/172, POS layout/session API 15/59, and media upload 4/13 passed with deprecation notices. The Brands suite had the same one failure in both pre-upgrade and upgraded copies (`brands.meta.total`, 2 instead of 1). On the working tree, Dashboard permission-revocation 1/12, user preferences 5/26, and POS product-search/handover 19/61 (including the unauthenticated preview check) passed with deprecation notices. No tests were modified.
- [x] 3.2 Run `composer lint`, `npm run lint`, `npm run type-check`, npm/Composer audits and production build; compare known baseline failures and confirm app, login, Sass entries and no changed PrimeVue 4 or Tailwind 3 majors.

  Working-tree Node 22 clean install, type-check and build passed; manifest contains both JavaScript entries and the Sass entry. PrimeVue 4.5.5 and Tailwind CSS 3.4.19 remain. ESLint reports the same 25 errors and 5 warnings as the baseline, and Pint passed while PHPStan reports the same 1,425 diagnostics (zero added or removed after path normalization). Composer audit and production npm audit reported no findings; full npm audit reports 12 development findings.
- [x] 3.3 Test login, navigation, filtering, form errors, CSRF, API calls, uploads, POS, and Dashboard 401/403/redirect/500/offline responses using isolated synthetic data. Validate representative touched screens against `DESIGN.md`, `PRODUCT.md`, and `.opencode/rules/vue-frontend.md`, and touched backend layers against `.opencode/rules/laravel-backend.md`; report unverified scenarios and ask before expanding scope to additional module homologation.

  Partial isolated evidence: real session expiry redirects both v2 and v3 to Login and removes visible Dashboard widgets; revoking a synthetic user's roles and permissions and refreshing removes the previously visible sales widget. Simulated 401/403 hide results; 500 and network failure retain explicitly stale results. Browser creation of a synthetic Brand succeeded; a generated image was selected, cropped and uploaded as a draft (HTTP 201), without saving a product. POS reached the no-registers empty state, opened a synthetic shift, and completed payment for a synthetic stocked product; the database reported the order completed and paid and a repeat checkout displayed the payment-completed screen. Vite 8 HMR updated a probe with the unchanged non-TLS host when bound to 0.0.0.0; TLS mode remains untested.

  Synthetic light-theme Dashboard and POS checks at 390, 768 and 1280 CSS pixels produced no document horizontal overflow or uncaught page errors. Screenshots were inspected selectively; no screen templates or controller/service layers were changed, so this is preservation evidence, not a full homologation or accessibility audit. Dark theme, full keyboard/screen-reader interaction, other browsers and all screen states remain unverified. The synthetic database had no configured currency symbol, so screenshots displayed `null` for currency; this is not evidence about production configuration. No broader module changes were made.

  Follow-up scoped review: Dashboard source uses `AppLayout`, semantic surface tokens, labeled filters, VeeValidate/Yup, named refresh control, stale/authority messages and hidden results on access loss; the touched backend file is configuration, not a controller or service. A synthetic 390px dark-mode Dashboard rendered without document overflow, and the refresh button could be focused and activated with Enter. This is not a full contrast, assistive-technology or state audit. Existing `DashboardFilters.vue` maps non-Date date-picker updates to an empty string (lines 115 and 127), which warrants separate verification against the rule to preserve invalid typed input; no unrelated UI changes were made.

  Further Chrome checks at desktop 1280×900, touch-emulated landscape tablet 1024×768, and touch/mobile-emulated 390×844 each activated Dashboard refresh and reached the open-shift POS without document overflow or uncaught page errors. These are desktop Chrome emulations, not physical-device or mobile-browser checks. In both the refreshed Inertia 2 baseline and upgraded copy, entering `invalid-date` in the custom-range start field and blurring reverted to the original date without retaining the typed input; this is a pre-existing deviation from the form rule and was not changed in this dependency upgrade.

## 4. Acceptance review — limitations

The owner chose to review this dependency upgrade with its limitations rather than expand it into Dashboard improvements. This choice is not acceptance, archive, commit, or deployment authorization.

- Full Dashboard visual, structural and accessibility homologation has not been established; targeted preservation checks and known gaps are described above.
- The invalid typed-date behavior is pre-existing and remains unresolved. ESLint has 25 errors and 5 warnings, PHPStan has 1,425 diagnostics, and one Brands assertion fails; comparisons found no changes against the recorded baseline. The full npm audit reports 12 development findings; production npm and Composer audits reported none at the time of checking.
- Chrome was exercised on desktop with tablet/mobile viewport and touch emulation, not physical devices. No minimum Chrome version or operating systems were specified. Non-TLS HMR with the configured host passed; TLS HMR was not checked.
- The owner reports Hostinger supports PHP 8.5, but the PHP version actually serving this application has not been confirmed. Do not deploy until that is confirmed.
