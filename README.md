# Community Service Hours Tracker (Project 20)

A Flutter Web app and Laravel 12 API that let students record community-service activities and hours, and let coordinators verify and approve them. Students see how many approved hours they still need.

**Users:** students, coordinators (the `admin` role), and partner supervisors and advisers (future roles; see the limitations).
**Bounded workflow:** activity registration → reservation (bounded, idempotent retry) → attendance and hours submission → coordinator verification → approval, or rejection with correction → completion (remaining hours = 0).

```
backend/    Laravel 12 API (Sanctum auth, roles, validation, automation logs)
frontend/   Flutter Web client
docs/       Weekly evidence, ADRs, OpenAPI, UAT, maintenance (start at docs/EVIDENCE_INDEX.md)
scripts/    Evidence scripts: adverse tests, regression, load test, recovery drill, secret scan
```

## 1. Requirements

- PHP 8.2+ with Composer (Laravel Herd on macOS includes both)
- MySQL/MariaDB running locally (the team's `.env` uses `community_service_db`). Tests do not need it: they use in-memory SQLite
- Flutter SDK 3.24+ (Dart 3.5+) and Chrome
- Git

## 2. Backend setup

```bash
cd backend
composer install
cp .env.example .env            # first time only. NEVER commit .env
php artisan key:generate        # first time only
# Set DB_* in .env for your MySQL server and START MySQL first
# (or use DB_CONNECTION=sqlite and: touch database/database.sqlite)
php artisan migrate

# Controlled demo data (fictional *.test accounts). Choose your own password:
DEMO_PASSWORD='choose-a-demo-password' php artisan db:seed --class=DemoSeeder
```

Already have a `.env` from Week 13? Copy the block under `# Community Service Hours Tracker` from `.env.example` into it, then run `php artisan config:clear`. Everything has a safe default, so this is optional except `APP_TIMEZONE=Asia/Manila`.

### Run over HTTPS (recommended, Week 14)

```bash
cd backend
herd link backend      # serves this folder as backend.test
herd secure backend    # locally trusted certificate → https://backend.test
```

Then set `APP_URL=https://backend.test` and `SECURITY_REQUIRE_HTTPS=true` in `.env`, and run `php artisan config:clear`.

### Or run over plain HTTP (quick start)

```bash
cd backend && php artisan serve      # http://127.0.0.1:8000  (keep SECURITY_REQUIRE_HTTPS=false)
```

## 3. Frontend setup

```bash
cd frontend
flutter pub get
flutter run -d chrome --web-port 5050 --dart-define=API_BASE_URL=https://backend.test/api
# HTTP quick start: leave out --dart-define (defaults to http://127.0.0.1:8000/api)
```

Use **port 5050**. The API only accepts browser calls from the origins in `CORS_ALLOWED_ORIGINS` (default: `http://localhost:5050` and `http://127.0.0.1:5050`). For another port, add it there.

Only the public API URL is passed at build time. Never put keys or passwords in `--dart-define`: compiled web files are public.

## 4. Configuration (backend `.env`)

| Setting | Default | Purpose |
|---|---|---|
| `APP_KEY` | generated | Laravel encryption and the HMAC key for progress statements. Secret |
| `APP_TIMEZONE` | `UTC` (set `Asia/Manila`) | Activity dates compared by local day |
| `APP_VERSION` | `dev` | Shown by `/api/health` so evidence names the build |
| `REQUIRED_SERVICE_HOURS` | `40` | Hours needed for completion (confirm with the coordinator) |
| `SANCTUM_TOKEN_EXPIRATION` | `120` | Session lifetime in minutes |
| `SECURITY_REQUIRE_HTTPS` | `false` locally, `true` in production | Refuse plain-HTTP API calls |
| `CORS_ALLOWED_ORIGINS` | `http://localhost:5050,http://127.0.0.1:5050` | Allowed Flutter Web origins |
| `LOGIN_MAX_ATTEMPTS` | `5` | Sign-in attempts per minute per email + IP |
| `API_RATE_LIMIT_PER_MINUTE` | `300` | Authenticated requests per minute per user |
| `CERTIFICATE_TTL_DAYS` | `30` | Lifetime of signed progress statements |
| `TRUSTED_PROXIES` | empty | Proxy IPs when TLS ends at a reverse proxy |
| `DEMO_PASSWORD` | empty | Only used by `DemoSeeder` |

## 5. Tests

```bash
cd backend && php artisan test     # PHPUnit: functional, invalid, boundary, auth, authz, reliability, security, OpenAPI contract
cd frontend && flutter test        # validators, API-client state (fake HTTP), widgets and responsive layout
```

Test names start with a requirement ID (`fr`, `sec`, `rel`, `val`, `int`). See the traceability matrix in `docs/week15/TESTING_AND_HARDENING.md`.

## 6. Evidence scripts

**All automated evidence at once (Weeks 14–16):** start MySQL, commit, then run
`bash scripts/generate_all_evidence.sh` (about 15 minutes). It writes a summary to `docs/evidence-run-<time>.md`.

The individual scripts are below. Run them from the repository root with the API running and demo data loaded.

| Week | Command | Output |
|---|---|---|
| 14 | `php scripts/week14_adverse_tests.php https://backend.test/api http://backend.test/api` | `docs/week14/evidence/adverse-tests-*.md` |
| 14 | `bash scripts/secret_scan.sh --build` (after `flutter build web`) | `docs/week14/evidence/secret-scan-*.txt` |
| 15 | `bash scripts/week15_regression.sh` (commit first) | `docs/week15/evidence/*` |
| 16 | `php scripts/week16_loadtest.php ordinary\|peak <api-url> <env-label>` | `docs/week16/evidence/load-*` |
| 16 | `bash scripts/week16_recovery_drill.sh https://backend.test/api` | `docs/week16/evidence/recovery-drill-*.md` |

The scripts ask for the demo password, or read `DEMO_PASSWORD` from the shell. Tokens are never written to evidence files. Add `INSECURE=1` only if your local certificate is not trusted.

## 7. API

OpenAPI 3 description: [`docs/openapi.yaml`](docs/openapi.yaml). Open it in [Swagger Editor](https://editor.swagger.io) or the VS Code OpenAPI extension. A test fails if a route is added without documenting it.

## 8. Documentation

| Topic | File |
|---|---|
| Evidence index and defense evidence map | `docs/EVIDENCE_INDEX.md` |
| Security design, protection matrix, residual risk | `docs/week14/SECURITY_DESIGN.md` |
| Decision records | `docs/adr/` |
| Test traceability, defects, hardening | `docs/week15/TESTING_AND_HARDENING.md` |
| Workload models, environment comparison, rollback, readiness | `docs/week16/PERFORMANCE_AND_DEPLOYMENT.md` |
| UAT plan and findings | `docs/week17/UAT_PLAN.md` |
| Architecture and alternatives | `docs/week17/ARCHITECTURE.md` |
| Known limitations, maintenance plan | `docs/week17/KNOWN_LIMITATIONS.md`, `docs/week17/MAINTENANCE_PLAN.md` |
| Demo script, defense prep, contribution record, AI acknowledgement | `docs/week18/` |

## 9. Status

A prototype demonstrated locally with controlled data. Not deployed, and not approved for real student records. See `docs/week17/KNOWN_LIMITATIONS.md`.
