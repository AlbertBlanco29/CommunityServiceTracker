#!/usr/bin/env bash
# ------------------------------------------------------------------
# Week 15 regression evidence
#
#   1. Temporarily REVERSES the four hardening fixes
#      (docs/week15/hardening-fixes.patch) and reruns the tests that
#      originally exposed the defects -> they should FAIL.
#   2. Restores the fixes and reruns the same tests -> they should PASS.
#   3. Runs the full backend suite (and Flutter tests if available).
#
# All output is saved, unedited, in docs/week15/evidence/.
# Usage (from anywhere):   bash scripts/week15_regression.sh
# ------------------------------------------------------------------
set -uo pipefail

ROOT="$(cd "$(dirname "$0")/.." && pwd)"
PATCH="$ROOT/docs/week15/hardening-fixes.patch"
OUT="$ROOT/docs/week15/evidence"
STAMP="$(date +%Y%m%d-%H%M%S)"
DEFECTS='sec16_email_addresses_are_case_insensitive|fr06_rejection_reason_is_stored_separately|val05_hours_more_precise|val07_hours_cannot_be_submitted_before'
export NO_COLOR=1

mkdir -p "$OUT"
cd "$ROOT"

if ! git apply -R --check "$PATCH" 2>/dev/null; then
  echo "Cannot reverse the fixes cleanly. Make sure the delivered backend files are unchanged, then retry." >&2
  exit 1
fi

{
  echo "Week 15 regression run $STAMP"
  echo "Commit: $(git rev-parse --short HEAD 2>/dev/null || echo 'not a git checkout') $( [ -n "$(git status --porcelain 2>/dev/null)" ] && echo '(uncommitted changes present)')"
  echo "Machine: $(uname -sm)"
  echo "PHP: $(php -r 'echo PHP_VERSION;')"
  command -v flutter >/dev/null && echo "Flutter: $(flutter --version 2>/dev/null | sed -n 1p)"
} | tee "$OUT/$STAMP-0-environment.txt"

restore() { git apply "$PATCH" && echo ">> Fixes restored."; }

echo; echo "== 1/3 BEFORE fix: original defect tests (expected: 4 FAIL) =="
git apply -R "$PATCH"
trap restore EXIT INT TERM
( cd backend && php artisan test --filter="$DEFECTS" ) 2>&1 | tee "$OUT/$STAMP-1-before-fix-defect-tests.txt"
trap - EXIT INT TERM
restore

echo; echo "== 2/3 AFTER fix: same defect tests (expected: 4 PASS) =="
( cd backend && php artisan test --filter="$DEFECTS" ) 2>&1 | tee "$OUT/$STAMP-2-after-fix-defect-tests.txt"

echo; echo "== 3/3 AFTER fix: full regression suite =="
( cd backend && php artisan test --log-junit "$OUT/$STAMP-3-backend-junit.xml" ) 2>&1 | tee "$OUT/$STAMP-3-backend-full-suite.txt"

if command -v flutter >/dev/null; then
  ( cd frontend && flutter test ) 2>&1 | tee "$OUT/$STAMP-4-flutter-tests.txt"
else
  echo "flutter not on PATH: run 'cd frontend && flutter test' separately." | tee "$OUT/$STAMP-4-flutter-tests.txt"
fi

echo; echo "Evidence saved in docs/week15/evidence/ ($STAMP-*)"
