#!/usr/bin/env bash
# ------------------------------------------------------------------
# Week 16 environment comparison (second configuration).
# Runs the same ordinary + peak load tests against
#   php artisan serve with 4 PHP workers (PHP_CLI_SERVER_WORKERS=4)
# for comparison with the single-worker run made by
# generate_all_evidence.sh (label: artisan-serve-8000).
#
# Usage: bash scripts/week16_compare_4workers.sh     (MySQL must be running)
# ------------------------------------------------------------------
set -uo pipefail
ROOT="$(cd "$(dirname "$0")/.." && pwd)"
PORT=8001
API="http://127.0.0.1:$PORT/api"

if [ -z "${DEMO_PASSWORD:-}" ]; then
  read -r -s -p "Demo password (8+ characters; the demo accounts will be set to it): " DEMO_PASSWORD; echo
fi
export DEMO_PASSWORD

cd "$ROOT/backend"
# Make sure the demo accounts use this password (DemoSeeder is safe to re-run).
if ! php artisan db:seed --class=DemoSeeder --force >/tmp/csht-seed.txt 2>&1; then
  echo "FAILED: could not refresh demo data (is MySQL running?)"; cat /tmp/csht-seed.txt; exit 1
fi
echo "Demo accounts ready."

PHP_CLI_SERVER_WORKERS=4 php artisan serve --port=$PORT >/tmp/csht-serve-4w.log 2>&1 &
SERVER=$!
trap 'kill $SERVER 2>/dev/null; pkill -f "127.0.0.1:$PORT" 2>/dev/null' EXIT
sleep 4

if ! curl -s -o /dev/null -w '%{http_code}' "$API/health" | grep -q 200; then
  echo "Server on port $PORT did not start. See /tmp/csht-serve-4w.log"; exit 1
fi

cd "$ROOT"
if ! php scripts/week16_loadtest.php ordinary "$API" artisan-serve-4-workers; then
  echo; echo "FAILED: the ordinary run did not complete (wrong demo password? see the message above)."; exit 1
fi
if ! php scripts/week16_loadtest.php peak "$API" artisan-serve-4-workers; then
  echo; echo "FAILED: the peak run did not complete (see the message above)."; exit 1
fi
if ls docs/week16/evidence/load-peak-artisan-serve-4-workers-*.json >/dev/null 2>&1; then
  echo; echo "Done. Results are in docs/week16/evidence/load-*-artisan-serve-4-workers-*"
else
  echo; echo "FAILED: no result files were written."; exit 1
fi
