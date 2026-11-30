#!/usr/bin/env bash
# ------------------------------------------------------------------
# Week 16 recovery and rollback rehearsal (LOCAL development only)
#
#   1. Backs up the database (SQLite file copy, or mysqldump for MySQL).
#   2. Baseline health check.
#   3. Dependency outage -> /api/health must report 503 "degraded".
#        SQLite: the script makes the database file unreadable.
#        MySQL:  you stop the MySQL server when asked.
#   4. Recovery -> health returns 200; time to recover is recorded.
#   5. Rollback rehearsal: latest migration rolled back and re-applied,
#      with health checks in between.
#
# Usage:  bash scripts/week16_recovery_drill.sh http://127.0.0.1:8000/api
# Output: docs/week16/evidence/recovery-drill-<stamp>.md
# ------------------------------------------------------------------
set -uo pipefail

BASE="${1:-http://127.0.0.1:8000/api}"
ROOT="$(cd "$(dirname "$0")/.." && pwd)"
BACKEND="$ROOT/backend"
OUT="$ROOT/docs/week16/evidence"
STAMP="$(date +%Y%m%d-%H%M%S)"
REPORT="$OUT/recovery-drill-$STAMP.md"
BACKUPS="$BACKEND/storage/app/backups"
CURL_OPTS=(-s -o /tmp/csht-health.json -w '%{http_code}' --max-time 10)
[ "${INSECURE:-0}" = "1" ] && CURL_OPTS+=(-k)

mkdir -p "$OUT" "$BACKUPS"

envval() { grep -E "^$1=" "$BACKEND/.env" | tail -n 1 | cut -d= -f2- | sed -e 's/^"//' -e 's/"$//'; }

DB_CONNECTION="$(envval DB_CONNECTION)"

if grep -qE '^APP_ENV=production' "$BACKEND/.env"; then
  echo "Refusing to run in production." >&2
  exit 1
fi

case "$DB_CONNECTION" in
  sqlite|mysql|mariadb) ;;
  *) echo "Unsupported DB_CONNECTION '$DB_CONNECTION' (expected sqlite or mysql)." >&2; exit 1 ;;
esac

echo "This drill briefly makes the LOCAL API unavailable and rolls back/re-applies the latest migration."
read -r -p "A backup is taken first. Continue? [y/N] " answer
[ "$answer" = "y" ] || [ "$answer" = "Y" ] || exit 0

log() { echo "| $(date +%H:%M:%S) | $1 | $2 | $3 |" | tee -a "$REPORT"; }
health() { curl "${CURL_OPTS[@]}" "$BASE/health" 2>/dev/null || echo "000"; }
health_body() { tr -d '\n' < /tmp/csht-health.json 2>/dev/null | cut -c1-160; }
wait_for_200() {
  local code="000"
  for _ in $(seq 1 60); do
    code="$(health)"
    [ "$code" = "200" ] && break
    sleep 1
  done
  echo "$code"
}

{
  echo "# Week 16 recovery and rollback rehearsal"
  echo
  echo "- Run at: $(date '+%Y-%m-%dT%H:%M:%S%z')"
  echo "- API: \`$BASE\`"
  echo "- Commit: $(git -C "$ROOT" rev-parse --short HEAD 2>/dev/null || echo n/a)"
  echo "- Environment: local development, database driver \`$DB_CONNECTION\`, controlled demo data"
  echo
  echo "| Time | Step | Expected | Actual |"
  echo "|---|---|---|---|"
} > "$REPORT"

# --- 1. Backup -----------------------------------------------------------
if [ "$DB_CONNECTION" = "sqlite" ]; then
  DB_FILE="$(envval DB_DATABASE)"
  [ -z "$DB_FILE" ] && DB_FILE="$BACKEND/database/database.sqlite"
  case "$DB_FILE" in /*) ;; *) DB_FILE="$BACKEND/$DB_FILE" ;; esac
  BACKUP="$BACKUPS/database-$STAMP.sqlite"
  cp "$DB_FILE" "$BACKUP"
  log "Backup database" "copy created" "$(basename "$BACKUP") ($(wc -c < "$BACKUP" | tr -d ' ') bytes)"
else
  BACKUP="$BACKUPS/database-$STAMP.sql"
  if command -v mysqldump >/dev/null; then
    if MYSQL_PWD="$(envval DB_PASSWORD)" mysqldump -h "$(envval DB_HOST)" -P "$(envval DB_PORT)" \
        -u "$(envval DB_USERNAME)" "$(envval DB_DATABASE)" > "$BACKUP" 2>/tmp/csht-dump.txt; then
      log "Backup database (mysqldump)" "dump created" "$(basename "$BACKUP") ($(wc -c < "$BACKUP" | tr -d ' ') bytes)"
    else
      log "Backup database (mysqldump)" "dump created" "FAILED: $(tr '\n' ' ' < /tmp/csht-dump.txt | cut -c1-120)"
      read -r -p "Backup failed. Continue anyway? [y/N] " a; [ "$a" = "y" ] || exit 1
    fi
  else
    log "Backup database" "dump created" "skipped: mysqldump not on PATH (export from your MySQL tool instead)"
    read -r -p "No automatic backup. Continue anyway? [y/N] " a; [ "$a" = "y" ] || exit 1
  fi
fi

code="$(health)"; log "Baseline health" "200 ok" "$code $(health_body)"

# --- 2. Outage ------------------------------------------------------------
if [ "$DB_CONNECTION" = "sqlite" ]; then
  # The real file is moved aside and replaced by an unreadable placeholder.
  # (Simply deleting it is not enough: PHP caches resolved file paths.)
  mv "$DB_FILE" "$DB_FILE.drill"
  printf 'simulated outage - not a database\n' > "$DB_FILE"
  trap 'if [ -f "$DB_FILE.drill" ]; then mv -f "$DB_FILE.drill" "$DB_FILE"; echo "Database file restored by trap."; fi' EXIT
  sleep 1
  code="$(health)"; log "Outage: database unreadable" "503 degraded" "$code $(health_body)"
else
  echo
  echo ">> STOP your MySQL server now (Herd/DBngin/XAMPP, or: brew services stop mysql)."
  read -r -p ">> Press Return once MySQL is stopped... " _
  code="$(health)"; log "Outage: MySQL server stopped" "503 degraded" "$code $(health_body)"
fi

# --- 3. Recovery ----------------------------------------------------------
if [ "$DB_CONNECTION" = "sqlite" ]; then
  t0=$(date +%s)
  mv -f "$DB_FILE.drill" "$DB_FILE"
  trap - EXIT
  code="$(wait_for_200)"
  t1=$(date +%s)
  log "Recovery: database file restored" "200 ok" "$code after $((t1 - t0)) s"
else
  echo
  echo ">> START MySQL again now (Herd/DBngin/XAMPP, or: brew services start mysql)."
  read -r -p ">> Press Return at the moment you start it... " _
  t0=$(date +%s)
  code="$(wait_for_200)"
  t1=$(date +%s)
  log "Recovery: MySQL restarted" "200 ok" "$code after $((t1 - t0)) s"
fi

# --- 4. Migration rollback rehearsal --------------------------------------
latest="$(cd "$BACKEND" && php artisan migrate:status 2>/dev/null | grep -E 'Ran' | tail -n 1 | awk '{print $1}')"
log "Latest applied migration" "listed" "${latest:-unknown}"

(cd "$BACKEND" && php artisan migrate:rollback --step=1 --force >/tmp/csht-rollback.txt 2>&1)
log "Roll back latest migration" "rolled back" "$(tr '\n' ' ' < /tmp/csht-rollback.txt | sed 's/  */ /g' | cut -c1-140)"
code="$(health)"; log "Health after rollback" "200 (schema older, API up)" "$code"

(cd "$BACKEND" && php artisan migrate --force >/tmp/csht-migrate.txt 2>&1)
log "Re-apply migration (roll forward)" "migrated" "$(tr '\n' ' ' < /tmp/csht-migrate.txt | sed 's/  */ /g' | cut -c1-140)"
code="$(health)"; log "Health after roll forward" "200 ok" "$code $(health_body)"

{
  echo
  echo "Backup kept at \`backend/storage/app/backups/$(basename "$BACKUP")\` (git-ignored)."
  echo
  echo "> Limitation: single local machine and a local database server. A real deployment also needs an off-machine backup with a tested restore, a code rollback to the previous release tag, and a check that queued work is not lost."
  echo
  echo "Generated by \`scripts/week16_recovery_drill.sh\`. Do not edit results by hand."
} >> "$REPORT"

echo; echo "Report: $REPORT"
