# Maintenance plan

## 1. Ownership

| Area | Owner (fill in) | Backup |
|---|---|---|
| Backend API, database migrations | | |
| Flutter Web client | | |
| Security settings, `.env`, key rotation | | |
| Tests and CI | | |
| Documentation (README, OpenAPI, ADRs) | | |

## 2. Routine tasks

| Frequency | Task | Command / where |
|---|---|---|
| Every change | Run all tests before committing | `cd backend && php artisan test` · `cd frontend && flutter test` |
| Every change touching routes | Update `docs/openapi.yaml` (the contract test fails otherwise) | `php artisan test --filter=int04` |
| Before every submission or release | Secret scan, including the web build | `bash scripts/secret_scan.sh --build` |
| Weekly | Dependency security check | `cd backend && composer audit` · `cd frontend && flutter pub outdated` |
| Daily (scheduled) | Remove expired tokens | `php artisan sanctum:prune-expired --hours=24` (add to `routes/console.php` with `Schedule::command(...)->daily()`) |
| Daily (deployment) | Database backup, plus a monthly restore test | MySQL dump to off-machine storage |
| Monthly | Review `automation_logs` permanent failures and `auth.login_failed` spikes | SQL / log search |
| Each semester | Review `REQUIRED_SERVICE_HOURS`, roles, and demo accounts (remove from any shared environment) | `.env`, `DemoSeeder` |
| When someone leaves the team, or on suspected exposure | Rotate `APP_KEY` (all users sign in again; progress statements must be re-issued) | `php artisan key:generate` then restart |

## 3. Change procedure

1. Create a branch, write or adjust a test with a requirement ID (`test_fr..`, `test_sec..`), and see it fail.
2. Make the change and run the full suites.
3. Update the OpenAPI file, README, ADR or limitations if behaviour changed.
4. Commit with a message naming the requirement or defect ID (e.g. `D-07: …`), then tag releases (`w18-final`).
5. For schema changes, write a reversible migration (`down()` implemented) and rehearse rollback (`scripts/week16_recovery_drill.sh`).

## 4. Incident runbook

| Symptom | First checks | Recovery |
|---|---|---|
| `/api/health` returns 503 | Database reachable? `.env` DB settings? Disk full? | Restore the DB from backup, `php artisan migrate --force`, recheck health |
| Everyone gets 401 | Was `APP_KEY` changed? System clock wrong? | Users sign in again; fix the clock |
| CORS errors in the browser console | Is the web origin in `CORS_ALLOWED_ORIGINS`? | Add the origin, `php artisan config:clear` |
| 403 `https_required` | Calling `http://` while `SECURITY_REQUIRE_HTTPS=true` | Use the `https://` URL in `--dart-define=API_BASE_URL` |
| Many 429s | Load test or a looping client? | Review the limits in `.env`; fix the client loop |
| Reservation permanent failures | `automation_logs` rows with `permanent_failure` | Coordinator contacts the student; check the DB health |

## 5. Known technical debt

- `frontend/lib/main.dart` is about 2,500 lines. Split it into `screens/` and `widgets/` files to make reviews and tests easier.
- The controllers repeat a `recordLog()` helper. Move it into a small `AutomationLogger` service.
- `frontend/lib/api_test.dart` is a Week 13 debugging screen. Remove it, or keep it out of the release build.
