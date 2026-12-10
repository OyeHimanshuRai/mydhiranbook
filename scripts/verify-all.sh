#!/usr/bin/env bash
# One command that checks everything this project can check, web and phone app. Run it from anywhere:
#   bash scripts/verify-all.sh            all checks (stop `npm run dev` first: PHP tests need public/hot absent)
#   bash scripts/verify-all.sh --shots    only the page screenshots (needs the app RUNNING: php artisan serve + npm run dev)
# It only READS the project: it never checks out, resets, stashes, deletes or overwrites a tracked file. Assets are built into a
# temp folder (public/build is not touched). Every step runs even if an earlier one fails; a step that cannot run is SKIPPED with
# the reason. Exit code is non-zero if any step FAILED. MOBILE_DIR overrides where the phone app is (default ../dhiran mobile app).
set -uo pipefail

cd "$(dirname "${BASH_SOURCE[0]}")/.."
[ -f artisan ] && [ -f package.json ] || { echo "Run this inside the Dhiran ERP project folder (artisan and package.json not found)." >&2; exit 2; }
MOBILE_DIR="${MOBILE_DIR:-../dhiran mobile app}"

declare -a SUMMARY
PHP_RESULT=""; PHP_LOG=""
fail=0
pass()  { SUMMARY+=("PASS  $1"); }
failed(){ SUMMARY+=("FAIL  $1"); fail=1; }
skip()  { SUMMARY+=("SKIP  $1 ($2)"); }
have()  { command -v "$1" >/dev/null 2>&1; }
has_playwright() { node -e "import('playwright').then(()=>process.exit(0),()=>process.exit(1))" >/dev/null 2>&1; }
run() { # run "label" cmd...
  local label="$1"; shift
  echo; echo "=== $label"
  if "$@"; then pass "$label"; else failed "$label"; fi
}
summary() {
  echo; echo "=== Summary"
  printf '%s\n' "${SUMMARY[@]}"
  if [ -n "${PHP_RESULT:-}" ]; then echo; echo "PHP test result (${PHP_LOG}):"; echo "$PHP_RESULT"; fi
  [ "$fail" -eq 0 ] && echo "Everything that ran passed." || echo "Some steps FAILED (see above)."
  exit "$fail"
}

for t in php node npm git; do have "$t" || { echo "Missing tool: $t. Install it and run again." >&2; exit 2; }; done

if [ "${1:-}" = "--shots" ]; then
  if ! has_playwright; then skip "Page screenshots" "Playwright not installed: npm i --no-save playwright && npx playwright install chromium"
  elif ! curl -sf -o /dev/null "${BASE_URL:-http://127.0.0.1:8000}/login"; then skip "Page screenshots" "the app is not running at ${BASE_URL:-http://127.0.0.1:8000}"
  else run "Page screenshots at 360/768/1280 (.runtime/shots/)" node tests/js/page-shots.mjs; fi
  summary
fi

BUILD_TMP="$(mktemp -d "${TMPDIR:-/tmp}/dhiran-verify.XXXXXX")"
trap 'rm -rf "$BUILD_TMP"' EXIT

echo "=== Git"
echo "branch: $(git rev-parse --abbrev-ref HEAD)  commit: $(git rev-parse --short HEAD)"
git status --short | grep -v '^??' | head -20
before_build="$(git status --short -- public/build)"

# ---- web: PHP tests (the local Postgres on .runtime/postgres, the dhiran_test database only; RuntimeGuard refuses anything else)
if [ ! -f vendor/autoload.php ]; then skip "PHP tests" "vendor/ missing: composer install"
elif [ ! -S ".runtime/postgres/socket/.s.PGSQL.55439" ]; then skip "PHP tests" "the local Postgres is not running"
elif [ -e public/hot ] || pgrep -f vite >/dev/null 2>&1; then skip "PHP tests" "npm run dev is running (public/hot present): stop it and run again"
else
  # the whole output goes to a new log (never an existing file); the failing test names are repeated in the summary
  PHP_LOG=".runtime/verify-php-$(date +%s).log"
  while [ -e "$PHP_LOG" ]; do PHP_LOG=".runtime/verify-php-$(date +%s)-$RANDOM.log"; done
  echo; echo "=== PHP tests (scripts/test, unit + feature) -> $PHP_LOG"
  if (set -o noclobber; scripts/test > "$PHP_LOG" 2>&1); then pass "PHP tests (scripts/test, unit + feature)"; else failed "PHP tests (scripts/test, unit + feature), full output: $PHP_LOG"; fi
  PHP_RESULT="$(grep -E '^[0-9]+\) |^Tests:|^OK' "$PHP_LOG")"
  echo "$PHP_RESULT"
fi

# ---- web: front end
run "JS tests (incl. the control-size ratchet)" node --test tests/js/*.test.mjs tests/js/ui-size.check.mjs
run "Build assets into a temp folder" npm run build --silent -- --outDir "$BUILD_TMP/build" --emptyOutDir
if [ -f vendor/autoload.php ]; then
  run "Blade lint (every view compiles)" php scripts/blade-lint.php
  run "Shared control render cases" php scripts/render-controls.php
  run "Component showcase renders (/dev/ui)" php scripts/render-ui.php "$BUILD_TMP/ui.html"
  if [ -f scripts/render-all-views.php ]; then run "Render every changed view + markup checks" php scripts/render-all-views.php
  else skip "Render every changed view" "scripts/render-all-views.php missing"; fi
else
  skip "Blade lint / render checks" "vendor/ missing: composer install"
fi
if [ -f scripts/lint-design.php ]; then run "Design lint (tokens, colours, breakpoints, CSS vars, php -l)" php scripts/lint-design.php
else skip "Design lint" "scripts/lint-design.php missing"; fi
if has_playwright; then run "Control size audit at 360/768/1280 (Playwright)" env BUILD_DIR="$BUILD_TMP/build" node tests/js/ui-size-audit.mjs
else skip "Control size audit" "Playwright not installed: npm i --no-save playwright && npx playwright install chromium"; fi

# ---- phone app (read-only: type check and its own self-checks)
if [ ! -d "$MOBILE_DIR" ]; then skip "Phone app checks" "folder not found: $MOBILE_DIR (set MOBILE_DIR)"
else
  if [ -x "$MOBILE_DIR/node_modules/.bin/tsc" ]; then run "Phone app: TypeScript (tsc --noEmit)" bash -c 'cd "$1" && node_modules/.bin/tsc --noEmit' _ "$MOBILE_DIR"
  else skip "Phone app: TypeScript" "node_modules missing in $MOBILE_DIR: npm install there"; fi
  shopt -s nullglob
  checks=("$MOBILE_DIR"/scripts/*selfcheck*.mjs "$MOBILE_DIR"/scripts/*-check*.mjs)
  shopt -u nullglob
  [ "${#checks[@]}" -eq 0 ] && skip "Phone app: self-checks" "none found in $MOBILE_DIR/scripts"
  for f in "${checks[@]}"; do run "Phone app: $(basename "$f")" bash -c 'cd "$1" && node "scripts/$2"' _ "$MOBILE_DIR" "$(basename "$f")"; done
  if node -e "process.exit(require(process.argv[1]+'/package.json').scripts?.lint?0:1)" "$(cd "$MOBILE_DIR" && pwd)" 2>/dev/null; then
    run "Phone app: lint" bash -c 'cd "$1" && npm run --silent lint' _ "$MOBILE_DIR"
  else skip "Phone app: lint" "no lint script in package.json"; fi
fi

[ "$before_build" = "$(git status --short -- public/build)" ] || echo "WARNING: public/build changed during the run. Review with: git diff --stat public/build"
summary
