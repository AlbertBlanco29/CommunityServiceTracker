#!/usr/bin/env bash
# ------------------------------------------------------------------
# Secret and personal-data check before every submission (Week 14 gate:
# "No live key, token, credential or personal record may appear in source
# code, compiled web assets, screenshots, logs, or submitted files").
#
# Usage:  bash scripts/secret_scan.sh            (scan tracked files)
#         bash scripts/secret_scan.sh --build    (also scan frontend/build/web)
# Output: docs/week14/evidence/secret-scan-<stamp>.txt
# Exit code 0 = nothing found, 2 = findings to review.
# Matching lines are reported with the value masked.
# ------------------------------------------------------------------
set -uo pipefail

ROOT="$(cd "$(dirname "$0")/.." && pwd)"
OUT="$ROOT/docs/week14/evidence"
STAMP="$(date +%Y%m%d-%H%M%S)"
REPORT="$OUT/secret-scan-$STAMP.txt"
mkdir -p "$OUT"
cd "$ROOT"

findings=0
say() { echo "$1" | tee -a "$REPORT"; }
# Keep the first 4 characters of any long secret-looking value, mask the rest.
mask() { sed -E 's/([A-Za-z0-9+\/=|_-]{4})[A-Za-z0-9+\/=|_-]{8,}/\1****MASKED****/g' | cut -c1-200; }

say "Secret scan $STAMP"
say "Commit: $(git rev-parse --short HEAD 2>/dev/null || echo 'not a git checkout')"
say ""

# 1. .env files must never be tracked
say "[1] Tracked .env files (must be none except .env.example):"
tracked_env="$(git ls-files | grep -E '(^|/)\.env($|\.)' | grep -v '\.env\.example$' || true)"
if [ -n "$tracked_env" ]; then say "$tracked_env"; findings=$((findings + 1)); else say "    none"; fi

# 2. .env is ignored
say "[2] backend/.env ignored by git:"
if git check-ignore -q backend/.env 2>/dev/null; then say "    yes"; else say "    NO - add .env to backend/.gitignore"; findings=$((findings + 1)); fi

# 3. Patterns in tracked files
PATTERNS='APP_KEY=base64:[A-Za-z0-9+/=]{20,}|[0-9]+\|[A-Za-z0-9]{40}|-----BEGIN (RSA |EC |OPENSSH )?PRIVATE KEY-----|AKIA[0-9A-Z]{16}|(DB_PASSWORD|MAIL_PASSWORD|AWS_SECRET_ACCESS_KEY)=[^[:space:]]+|sk_live_[0-9a-zA-Z]{10,}'
say "[3] Credential patterns in tracked files:"
hits="$(git ls-files -z | xargs -0 grep -I -n -E "$PATTERNS" -- 2>/dev/null | grep -v -E '^scripts/secret_scan\.sh:' | grep -v -E '_(PASSWORD|KEY)=(null|"")$' || true)"
if [ -n "$hits" ]; then echo "$hits" | mask | tee -a "$REPORT"; findings=$((findings + 1)); else say "    none"; fi

# 4. Databases and logs should not be tracked (they hold personal records)
say "[4] Tracked database / log files:"
data="$(git ls-files | grep -E '\.(sqlite|sqlite3|db|log)$' || true)"
if [ -n "$data" ]; then say "$data"; say "    -> remove with: git rm --cached <file>  (and add to .gitignore)"; findings=$((findings + 1)); else say "    none"; fi

# 5. Compiled Flutter web assets
if [ "${1:-}" = "--build" ]; then
  say "[5] Compiled web assets (frontend/build/web):"
  if [ -d frontend/build/web ]; then
    web="$(grep -r -I -l -E "$PATTERNS|APP_KEY|DEMO_PASSWORD" frontend/build/web 2>/dev/null || true)"
    if [ -n "$web" ]; then say "$web"; findings=$((findings + 1)); else say "    none"; fi
    say "    API base URL compiled into the build:"
    grep -r -o -h -E 'https?://[A-Za-z0-9.:-]+/api' frontend/build/web/main.dart.js 2>/dev/null | sort -u | sed 's/^/      /' | tee -a "$REPORT"
  else
    say "    frontend/build/web not found. Run: cd frontend && flutter build web"
  fi
fi

say ""
if [ "$findings" -eq 0 ]; then say "RESULT: no findings"; else say "RESULT: $findings check(s) need review"; fi
say "Report: $REPORT"
[ "$findings" -eq 0 ] || exit 2
