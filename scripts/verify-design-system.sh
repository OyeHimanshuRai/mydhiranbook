#!/usr/bin/env bash
# One command to check the design-system work. Run it from the project folder, on the branch you want checked:
#   bash scripts/verify-design-system.sh
# It only READS the project: it never checks out, resets, stashes or overwrites a tracked file, and it builds the assets into a temp
# folder, so public/build is not touched (it warns if public/build differs from git before or after). Every step runs even if an earlier
# one fails; the exit code is non-zero if any step failed. A step that cannot run (tool or database missing) is SKIPPED and says why.
set -euo pipefail

cd "$(dirname "${BASH_SOURCE[0]}")/.."
[ -f artisan ] && [ -f package.json ] || { echo "Run this inside the Dhiran ERP project folder (artisan and package.json not found)." >&2; exit 2; }

fail=0; skipped=0
declare -a SUMMARY
step_ok()   { SUMMARY+=("PASS  $1"); }
step_fail() { SUMMARY+=("FAIL  $1"); fail=1; }
step_skip() { SUMMARY+=("SKIP  $1 ($2)"); skipped=$((skipped + 1)); }
have() { command -v "$1" >/dev/null 2>&1; }
run() { # run "label" cmd...
  local label="$1"; shift
  echo; echo "=== $label"
  if "$@"; then step_ok "$label"; else step_fail "$label"; fi
}

BUILD_TMP="$(mktemp -d "${TMPDIR:-/tmp}/dhiran-ds-build.XXXXXX")"
trap 'rm -rf "$BUILD_TMP"' EXIT

echo "=== Git"
if have git && git rev-parse --git-dir >/dev/null 2>&1; then
  echo "branch: $(git rev-parse --abbrev-ref HEAD)  commit: $(git rev-parse --short HEAD)"
  git status --short | head -20
  if [ -n "$(git status --short -- public/build 2>/dev/null)" ]; then echo "WARNING: public/build already differs from git. This script will not change it."; fi
else
  echo "(not a git checkout)"
fi

for t in php node npm; do have "$t" || { echo "Missing tool: $t. Install it and run again." >&2; exit 2; }; done

# PHP tests: scripts/test runs vendor/bin/phpunit against the dhiran_test database only (RuntimeGuard refuses any other database or role).
# It needs the local Postgres to be running (see .runtime/postgres). Without it the step is skipped, never faked.
if [ -f vendor/autoload.php ] && [ -x scripts/test ] && [ -S ".runtime/postgres/socket/.s.PGSQL.55439" ]; then
  run "PHP tests (scripts/test)" scripts/test
else
  step_skip "PHP tests (scripts/test)" "needs vendor/ and the local Postgres running (pg_ctl start on .runtime/postgres/data)"
fi

run "npm run build (into a temp folder, public/build untouched)" npm run build -- --outDir "$BUILD_TMP/build" --emptyOutDir
run "JS tests (toast, motion, confirm gate, size ratchet)" node --test tests/js/*.test.mjs tests/js/ui-size.check.mjs

if [ -f vendor/autoload.php ]; then
  run "Blade lint (no database)" php scripts/blade-lint.php
  run "Control render cases (no database)" php scripts/render-controls.php
else
  step_skip "Blade lint" "vendor/ missing"
fi

# The size audit measures every control on /dev/ui at 360, 768 and 1280 px. It needs Playwright; without it we say so.
if node -e "require.resolve('playwright')" >/dev/null 2>&1 || node -e "import('playwright').then(()=>process.exit(0),()=>process.exit(1))" >/dev/null 2>&1; then
  run "Size audit (Playwright)" env BUILD_DIR="$BUILD_TMP/build" node tests/js/ui-size-audit.mjs
else
  step_skip "Size audit" "Playwright not installed: npm i --no-save playwright && npx playwright install chromium"
fi

if [ -n "$(git status --short -- public/build 2>/dev/null)" ]; then echo; echo "WARNING: public/build differs from git. If you did not mean to change it, review with 'git diff --stat public/build'."; fi

echo; echo "=== Summary"
printf '%s\n' "${SUMMARY[@]}"
[ "$fail" -eq 0 ] && echo "All steps that ran passed ($skipped skipped)." || echo "Some steps FAILED."
exit "$fail"
