#!/usr/bin/env bash
# One command to apply the database change and run every test.
# Output is saved to .checks/latest.txt (git-ignored) so it can be reviewed.
# Usage: bash scripts/run_all_checks.sh
set -uo pipefail

ROOT="$(cd "$(dirname "$0")/.." && pwd)"
OUT="$ROOT/.checks"
mkdir -p "$OUT"
LOG="$OUT/latest.txt"
export NO_COLOR=1

{
  echo "Run at: $(date)"
  echo "Commit: $(git -C "$ROOT" rev-parse --short HEAD 2>/dev/null || echo none)"
  echo "PHP: $(php -r 'echo PHP_VERSION;' 2>&1)"
  echo "Flutter: $(flutter --version 2>/dev/null | sed -n 1p || echo 'not found')"

  echo; echo "===== 1. Backup local database ====="
  cd "$ROOT/backend"
  mkdir -p storage/app/backups
  if [ -f database/database.sqlite ]; then
    cp database/database.sqlite "storage/app/backups/database-before-checks-$(date +%Y%m%d-%H%M%S).sqlite" && echo "backup ok"
  else
    echo "no database/database.sqlite found"
  fi

  echo; echo "===== 2. Backend: clear config and migrate ====="
  php artisan config:clear
  php artisan migrate --force

  echo; echo "===== 3. Backend tests ====="
  php artisan test

  echo; echo "===== 4. Flutter: packages, analyze, tests ====="
  cd "$ROOT/frontend"
  if command -v flutter >/dev/null; then
    flutter pub get
    flutter analyze --no-fatal-infos
    flutter test
  else
    echo "flutter is not on PATH"
  fi

  echo; echo "===== DONE ====="
} 2>&1 | tee "$LOG"

echo
echo "Saved to .checks/latest.txt"
