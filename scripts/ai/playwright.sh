#!/usr/bin/env bash
set -euo pipefail

umask 077
logs=$(mktemp -d /tmp/sales-playwright.XXXXXXXXXX)
printf 'Playwright stdout: %s/stdout.log\nPlaywright stderr: %s/stderr.log\n' "$logs" "$logs"

status=0
FORCE_COLOR=0 npm run test:e2e -- --reporter=failures "$@" >"$logs/stdout.log" 2>"$logs/stderr.log" || status=$?

# Print reporter counts and failure locations, not raw output or assertion values.
counts='  [0-9]+ (failed|interrupted|flaky|skipped|did not run|passed)( \([0-9.]+(ms|s|m|h)\))?$'
locations='    \[(smoke|visual|audit)\] › [[:alnum:]_./-]+:[0-9]+:[0-9]+'
LC_ALL=C grep -aoE "^($counts|$locations|Total: [0-9]+ tests? in [0-9]+ files?$)" "$logs/stdout.log" || true
printf 'Playwright exit status: %s\n' "$status"
if (( status != 0 )); then
    printf 'See stdout.log for failure details and stderr.log for launcher or npm diagnostics.\n' >&2
fi
exit "$status"
