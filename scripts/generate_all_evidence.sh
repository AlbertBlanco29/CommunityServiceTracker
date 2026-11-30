#!/usr/bin/env bash
# ------------------------------------------------------------------
# Generates every AUTOMATED evidence file for Weeks 14, 15 and 16
# in one run, on this machine, from the current commit.
#
#   Week 14  adverse-test record, Flutter web build + secret scan
#   Week 15  before/after regression evidence + full test suites
#   Week 16  ordinary + peak load tests in two environments,
#            then (optional, interactive) the recovery drill
#
# Before running:  start MySQL, and commit your work (git commit -am ...)
# Usage:           bash scripts/generate_all_evidence.sh
# Takes about 12-15 minutes. Screenshots and UAT are still done by hand.
# ------------------------------------------------------------------
set -uo pipefail

ROOT="$(cd "$(dirname "$0")/.." && pwd)"
BACKEND="$ROOT/backend"
FRONTEND="$ROOT/frontend"
STAMP="$(date +%Y%m%d-%H%M%S)"
SUMMARY="$ROOT/docs/evidence-run-$STAMP.md"
PIDS=()
export NO_COLOR=1

cleanup() { for p in "${PIDS[@]:-}"; do [ -n "$p" ] && kill "$p" 2>/dev/null; done; }
trap cleanup EXIT

step() { echo; echo "=================================================="; echo "  $1"; echo "=================================================="; }
note() { echo "- $1" >> "$SUMMARY"; }
reachable() { curl -s -o /dev/null -w '%{http_code}' --max-time 5 "$1/health" 2>/dev/null | grep -q '^200$'; }

cd "$ROOT"
{
  echo "# Evidence run $STAMP"
  echo
  echo "- Commit: $(git rev-parse --short HEAD 2>/dev/null || echo n/a)"
  echo "- Machine: $(uname -sm), PHP $(php -r 'echo PHP_VERSION;'), $(flutter --version 2>/dev/null | sed -n 1p)"
  echo
} > "$SUMMARY"

if [ -n "$(git status --porcelain 2>/dev/null | grep -v '^??')" ]; then
  echo "You have uncommitted changes. Commit first so the evidence names the right code:"
  echo "    git add -A && git commit -m 'Weeks 14-17'"
  read -r -p "Continue anyway? [y/N] " a; [ "$a" = "y" ] || exit 1
fi

if [ -z "${DEMO_PASSWORD:-}" ]; then
  read -r -s -p "Choose a demo password (8+ characters, not a real password): " DEMO_PASSWORD; echo
fi
export DEMO_PASSWORD

# --------------------------------------------------------------------
step "0/6  Database: migrate and load controlled demo data"
cd "$BACKEND"
php artisan config:clear >/dev/null
if ! php artisan migrate --force; then
  echo; echo "Migration failed. Is MySQL running? Start it, then run this script again."; exit 1
fi
php artisan db:seed --class=DemoSeeder --force || exit 1

# --------------------------------------------------------------------
step "1/6  Start the API"
API=""
if reachable "https://backend.test/api"; then
  API="https://backend.test/api"
elif command -v herd >/dev/null; then
  echo "Setting up https://backend.test with Herd (it may ask for your Mac password once)..."
  herd link backend || true
  herd secure backend || true
  sleep 2
  reachable "https://backend.test/api" && API="https://backend.test/api"
fi
if [ -z "$API" ]; then
  php artisan serve --port=8000 >/tmp/csht-serve-8000.log 2>&1 & PIDS+=($!)
  sleep 3
  reachable "http://127.0.0.1:8000/api" && API="http://127.0.0.1:8000/api"
fi
if [ -z "$API" ]; then echo "Could not reach the API on https://backend.test or http://127.0.0.1:8000."; exit 1; fi
echo "API: $API"
note "Primary API under test: \`$API\`"

# --------------------------------------------------------------------
step "2/6  Week 14: adverse tests (altered / expired / invalid / unauthorized)"
cd "$ROOT"
php scripts/week14_adverse_tests.php "$API"
note "Week 14 adverse tests: \`$(ls -t docs/week14/evidence/adverse-tests-*.md | sed -n 1p)\`"

# --------------------------------------------------------------------
step "3/6  Week 14: Flutter web build + secret scan"
cd "$FRONTEND"
flutter build web --release --dart-define=API_BASE_URL="$API" || echo "flutter build failed (scan continues on source only)"
cd "$ROOT"
bash scripts/secret_scan.sh --build
note "Week 14 secret scan: \`$(ls -t docs/week14/evidence/secret-scan-*.txt | sed -n 1p)\`"

# --------------------------------------------------------------------
step "4/6  Week 15: regression (before fix -> after fix -> full suites)"
bash scripts/week15_regression.sh
note "Week 15 regression files: \`docs/week15/evidence/$(ls -t docs/week15/evidence | sed -n 1p | cut -d- -f1-2)-*\`"

# --------------------------------------------------------------------
step "5/6  Week 16: load tests (ordinary + peak) in two environments"
ENV_A="$( [ "${API#https}" != "$API" ] && echo herd-https || echo artisan-serve-8000 )"
php scripts/week16_loadtest.php ordinary "$API" "$ENV_A"
php scripts/week16_loadtest.php peak "$API" "$ENV_A"

if [ "$ENV_A" = "herd-https" ]; then
  cd "$BACKEND"
  php artisan serve --port=8001 >/tmp/csht-serve-8001.log 2>&1 & PIDS+=($!)
  sleep 3
  cd "$ROOT"
  if reachable "http://127.0.0.1:8001/api"; then
    php scripts/week16_loadtest.php ordinary "http://127.0.0.1:8001/api" artisan-serve
    php scripts/week16_loadtest.php peak "http://127.0.0.1:8001/api" artisan-serve
  else
    echo "Second environment (artisan serve) did not start; comparison skipped."
  fi
fi
for f in $(ls -t docs/week16/evidence/load-*.md 2>/dev/null | sed -n 1,4p); do note "Week 16 load test: \`$f\`"; done

# --------------------------------------------------------------------
step "6/6  Week 16: recovery and rollback drill (interactive)"
read -r -p "Run the recovery drill now? You will be asked to stop and start MySQL. [y/N] " a
if [ "$a" = "y" ] || [ "$a" = "Y" ]; then
  bash scripts/week16_recovery_drill.sh "$API"
  note "Week 16 recovery drill: \`$(ls -t docs/week16/evidence/recovery-drill-*.md | sed -n 1p)\`"
else
  note "Week 16 recovery drill: not run yet (bash scripts/week16_recovery_drill.sh $API)"
fi

{
  echo
  echo "Still to capture by hand: Flutter Web screenshots (Week 14 §6, Week 16 §5), UAT sessions (Week 17), demo recording (Week 18), contribution records."
} >> "$SUMMARY"

step "Finished"
echo "Summary: $SUMMARY"
