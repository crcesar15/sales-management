# Tasks

## 1. Compatibility and upgrade

- [x] 1.1 Load `vue-best-practices` and `inertia-vue-development`; inspect the installed Vue I18n v11 migration guidance and existing initialization, locale switching, translation files, and Yup integration. Record a v9 baseline for English and Spanish output, interpolation, pluralization, configured fallback and validation messages.

  Baseline: Spanish Login “Iniciar Sesión”, Brands “Marcas”, required “Este campo es requerido”, minimum length 3 “Este campo debe tener al menos 3 caracteres”; English Login “Login”, Brands “Brands”, required “This field is required”, minimum length 3 “This field must have at least 3 characters”. Synthetic plural and missing-key fallback cases produced expected v9 results for both locales. `useUserPreferences` updates the global locale and document language.
- [x] 1.2 In an isolated copy preserving the uncommitted refresh, upgrade Vue I18n to a patched 11.x release. Change shared i18n integration only if necessary; verify clean Node 22 installation and confirm PrimeVue 4 and the earlier dependency refresh are retained.

## 2. Verification

- [x] 2.1 Compare translated output, interpolation, pluralization, configured fallback, preference switching, and Yup validation messages against the v9 baseline. Document any differences or unavailable cases rather than changing business behavior.
- [x] 2.2 Run npm audit, lint, type-check and build; compare lint findings with the existing baseline and identify any remaining runtime and disabled-tooling vulnerabilities.
- [x] 2.3 With isolated synthetic data, smoke-test login, representative admin and POS views, language switching and validation messages in a browser. Verify Option A visual and structural preservation against `DESIGN.md`, `PRODUCT.md`, `.opencode/rules/vue-frontend.md`, and `.opencode/rules/laravel-backend.md` for the authorized integration; report untested views and request approval before touching screen or backend layers.

## Verification evidence and blocker

- Vue I18n 11.4.24 installed cleanly on Node 22.22.2 with PrimeVue 4.5.5 and prior dependency refresh retained. Type-check and production build passed. ESLint retained the baseline 25 errors and 5 warnings.
- npm audit reported zero production-dependency findings; 12 dev findings remain in the disabled PrimeVue MCP chain.
- Isolated direct comparisons for ordinary messages, synthetic pluralization, fallback, interpolation, and global Yup locale output matched the v9 baseline in both languages.
- Browser smoke test on synthetic data: login, Brands, POS, and language switching rendered without uncaught JavaScript errors. An initial comparison incorrectly indicated a regression because the v9 and v11 sessions started in different locales. A controlled repeat starting both sessions in Spanish and switching to English then back to Spanish showed the same result in both versions: the editor's validation text stays Spanish, the language at page initialization. The schema is constructed once in `Brands/List/ItemEditor.vue`; this pre-existing limitation is not changed here. Other forms, viewports, themes, and full visual compliance remain unverified.
