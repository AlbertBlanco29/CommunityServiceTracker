#!/usr/bin/env bash
# ------------------------------------------------------------------
# Commits the Weeks 14-18 work as separate commits, one per week, so the
# history shows what belongs to each week. Commits get today's date.
#
# Week 15's four hardening fixes are committed as their own change:
# the script temporarily reverses docs/week15/hardening-fixes.patch,
# commits Week 14, then restores the fixes and commits Week 15. The
# Week 15 commit diff therefore shows exactly what each fix changed.
#
# Run again after the evidence run: new evidence and the weekly Word
# documents are then committed per week as well.
#
# Usage:  bash scripts/commit_by_week.sh
# ------------------------------------------------------------------
set -uo pipefail
ROOT="$(cd "$(dirname "$0")/.." && pwd)"
cd "$ROOT"
PATCH="docs/week15/hardening-fixes.patch"

git rev-parse --is-inside-work-tree >/dev/null 2>&1 || { echo "Not a git repository."; exit 1; }

commit() {
  local msg="$1"; shift
  local p
  for p in "$@"; do
    case "$p" in
      !*) git reset -q -- "${p#!}" 2>/dev/null || true ;;   # "!path" = leave out
      *)  for m in $p; do [ -e "$m" ] && git add -A -- "$m"; done ;;
    esac
  done
  if git diff --cached --quiet; then
    echo "  (nothing new for: $msg)"
  else
    git commit -q -m "$msg" && echo "  committed: $msg  [$(git rev-parse --short HEAD)]"
  fi
}

W14=(
  backend/.env.example backend/config backend/bootstrap/app.php backend/routes/api.php
  backend/app/Http backend/app/Console backend/app/Logging backend/app/Support backend/app/Services backend/app/Providers
  backend/app/Models/AutomationLog.php backend/app/Models/ServiceHour.php
  backend/database/seeders/DemoSeeder.php
  frontend/lib
  docs/week14 docs/adr/ADR-001-session-tokens.md docs/adr/ADR-002-signed-progress-statements.md docs/adr/ADR-003-https-enforcement.md
  scripts/lib scripts/week14_adverse_tests.php scripts/secret_scan.sh
)
W15=(
  backend/app backend/config backend/database backend/tests '!backend/tests/Feature/OpenApiContractTest.php'
  frontend/test docs/week15 scripts/week15_regression.sh
)
W16=( docs/week16 scripts/week16_loadtest.php scripts/week16_recovery_drill.sh scripts/week16_compare_4workers.sh )
W17=(
  docs/week17 docs/openapi.yaml docs/adr/ADR-004-architecture-and-database.md
  backend/tests/Feature/OpenApiContractTest.php README.md backend/README.md frontend/README.md
)
W18=(
  docs/week18 docs/portfolio docs/EVIDENCE_INDEX.md docs/evidence-run-*.md
  scripts/generate_all_evidence.sh scripts/run_all_checks.sh scripts/commit_by_week.sh .gitignore
)

# Is this the first run (code not yet committed)?
FIRST_RUN=0
if ! git diff --quiet HEAD -- backend/app frontend/lib 2>/dev/null || [ -n "$(git ls-files --others --exclude-standard backend/app frontend/lib)" ]; then
  FIRST_RUN=1
fi

if [ "$FIRST_RUN" = "1" ]; then
  echo "Committing Weeks 14-18 work, one commit per week:"
  SPLIT=0
  if git apply -R --check "$PATCH" 2>/dev/null; then
    git apply -R "$PATCH" && SPLIT=1
    trap 'git apply "$PATCH" 2>/dev/null; echo "Fixes restored after an interruption."' INT TERM
  fi
  commit "Week 14: secure integration - expiring sessions, role middleware, HTTPS enforcement, CORS allow-list, safe logging, data minimisation, HMAC-signed progress statements" "${W14[@]}"
  if [ "$SPLIT" = "1" ]; then git apply "$PATCH"; trap - INT TERM; fi
  commit "Week 15: integration tests (backend + Flutter), traceability, hardening fixes D-01 to D-04, regression tooling" "${W15[@]}"
  commit "Week 16: workload models, load-test and recovery-drill tooling, health-check fix D-05" "${W16[@]}"
  commit "Week 17: UAT plan, architecture comparison, OpenAPI contract, README, limitations, maintenance plan" "${W17[@]}"
  commit "Week 18: final portfolio overview, requirements, demo script, evidence map, contribution template" "${W18[@]}"
else
  echo "Committing new evidence and documents per week:"
  commit "Week 14: evidence and submission document" docs/week14
  commit "Week 15: evidence and submission document" docs/week15
  commit "Week 16: evidence, 4-worker comparison and submission document" docs/week16 scripts/week16_compare_4workers.sh
  commit "Week 17: UAT records and submission document" docs/week17 docs/openapi.yaml README.md
  commit "Week 18: portfolio, evidence summary and submission document" docs/week18 docs/portfolio docs/EVIDENCE_INDEX.md docs/evidence-run-*.md
fi

echo
git log --oneline -n 7
left="$(git status --short)"
if [ -n "$left" ]; then
  echo; echo "Not committed (check these yourself):"; echo "$left"
fi
