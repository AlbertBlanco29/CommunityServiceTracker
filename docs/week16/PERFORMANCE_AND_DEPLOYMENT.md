# Week 16 — Performance, Reliability and Deployment Evaluation

**Gate:** a local test result is not proof of production capacity. Every conclusion below must name its workload, environment, duration and limitation.

## 1. Workload models

The figures are **planning assumptions**, chosen to be testable on one laptop. Replace them with the coordinator's real numbers if available, and record the source.

| Model | Scenario | Assumption | Virtual users | Think time | Duration | Request mix (read-only) |
|---|---|---|---|---|---|---|
| **Ordinary** | Normal school day | ~150 students in the programme; at most ~5 use the app at the same moment between classes | 5 | ~2 s (1–3 s random) | 120 s | 40% `GET /activities`, 25% `GET /progress`, 20% `GET /service-hours`, 10% `GET /reservations`, 5% `GET /health` |
| **Peak** | Deadline day: everyone checks remaining hours | ~25 students refresh at the same moment | 25 | ~0.5 s (0.25–0.75 s) | 120 s | same mix |
| Smoke | Script check only (not reported) | — | 2 | 0.5 s | 10 s | same mix |

Writes (reservations, submissions) are left out of the load mix so runs do not change the controlled UAT and demo data. Write paths are covered for correctness and concurrency by the Week 15 tests (capacity locking, idempotent retry).

**Acceptance targets** (set before measuring, so results are not judged after the fact):

| Metric | Ordinary | Peak |
|---|---|---|
| p95 response time | ≤ 500 ms | ≤ 1500 ms |
| Error rate (non-2xx, excluding deliberate 429) | < 1% | < 2% |
| 429 rate-limit responses | 0 | reported separately |
| Server CPU (php-fpm + nginx) | < 50% of one core on average | recorded |

## 2. Running the measurements

All runs use the controlled `DemoSeeder` data, local MySQL, and the read-only request mix above. The load generator runs on the same laptop as the server.

```bash
# Environment A: php artisan serve, 1 PHP worker (run by generate_all_evidence.sh)
php scripts/week16_loadtest.php ordinary http://127.0.0.1:8000/api artisan-serve-8000
php scripts/week16_loadtest.php peak     http://127.0.0.1:8000/api artisan-serve-8000

# Environment B: php artisan serve, 4 PHP workers
bash scripts/week16_compare_4workers.sh
```

Each run writes `docs/week16/evidence/load-<profile>-<env>-<time>.md` (summary), a `.json` file, a per-request CSV, and a CSV of server CPU/memory samples taken every 2 seconds. The figures in §3 are copied from those files without rounding. The rate limit stayed at its default (300 requests per minute per account), and no request was rate-limited (0 × 429).

## 3. Results

<!-- results:start -->
| Load | Server | Requests | Req/s | p50 ms | p95 ms | Errors | Avg CPU % | Max mem MB | Meets target? |
|---|---|---|---|---|---|---|---|---|---|
| Ordinary (5 users) | 4 workers | 266 | 2.22 | 177.2 | 362.2 | 0% | 33.9 | 68.9 | Yes |
| Ordinary (5 users) | 1 worker | 260 | 2.17 | 212.8 | 636.8 | 0% | 40.6 | 39.6 | No |
| Peak (25 users) | 4 workers | 705 | 5.69 | 3812.4 | 4157.8 | 0% | 95.4 | 76.1 | No |
| Peak (25 users) | 1 worker | 629 | 5.09 | 4147.7 | 5565.5 | 0% | 90 | 45.8 | No |

Evidence files:

- `docs/week16/evidence/load-ordinary-artisan-serve-4-workers-20261201-024357.md` (120.1 s, 0 × 429, p99 680.7 ms)
- `docs/week16/evidence/load-ordinary-artisan-serve-8000-20261201-020603.md` (120 s, 0 × 429, p99 1499.5 ms)
- `docs/week16/evidence/load-peak-artisan-serve-4-workers-20261201-024606.md` (124 s, 0 × 429, p99 4800.2 ms)
- `docs/week16/evidence/load-peak-artisan-serve-8000-20261201-020812.md` (123.7 s, 0 × 429, p99 6409 ms)
<!-- results:end -->

### Interpretation (environment A, 1 worker)

- **Errors:** 0% in both runs. Every one of the 889 requests succeeded. Under overload the system slowed down; it did not fail.
- **Ordinary load:** median 213 ms and p95 637 ms, against a target of ≤ 500 ms. **Target not met**, by about 137 ms. The p99 of 1.5 s shows occasional queueing even with 5 users.
- **Peak load:** median 4.1 s and p95 5.6 s, against a target of ≤ 1.5 s. **Target not met.** Throughput rose only from 2.2 to 5.1 requests/s (×2.3) while users rose ×5, and response time rose about ×20.
- **Bottleneck:** server CPU averaged 90% of one core during the peak run (max 98.9%). `php artisan serve` with one worker handles one request at a time, so requests queue. Memory stayed small (≤ 46 MB), so memory is not the constraint.
- **Conclusion:** the application code works correctly under load, but a single-worker development server cannot meet the deadline-day target. Environment B (4 workers) tests whether more PHP workers fix the queueing.

<!-- compare:start -->
### Environment B (4 workers) and comparison

| Measure | Ordinary, 1 worker | Ordinary, 4 workers | Peak, 1 worker | Peak, 4 workers |
|---|---|---|---|---|
| Requests completed | 260 | 266 | 629 | 705 |
| Throughput (req/s) | 2.17 | 2.22 | 5.09 | 5.69 (+12%) |
| Median (p50) | 212.8 ms | 177.2 ms | 4,147.7 ms | 3,812.4 ms |
| p95 | 636.8 ms | **362.2 ms** | 5,565.5 ms | 4,157.8 ms (−25%) |
| p99 | 1,499.5 ms | 680.7 ms | 6,409 ms | 4,800.2 ms |
| Errors | 0% | 0% | 0% | 0% |
| Avg / max PHP CPU | 40.6% / 89.3% | 33.9% / 87.8% | 90% / 98.9% | 95.4% / 99.6% |
| Max PHP memory | 39.6 MB | 68.9 MB | 45.8 MB | 76.1 MB |
| Meets target? | No | **Yes** | No | No |

- **Ordinary load:** 4 workers bring p95 down from 637 ms to 362 ms and p99 from 1.5 s to 0.68 s. **The ordinary target (≤ 500 ms) is met.** Requests no longer wait behind each other at this load.
- **Peak load:** 4 workers improve p95 by 25% and throughput by 12%, but p95 is still 4.2 s against a 1.5 s target. **The peak target is not met in either configuration.**
- **Why the gain is limited:** total PHP CPU stayed near 100% in both peak runs (about one core's worth), and the same laptop was also running MySQL and the load generator. Adding PHP workers cannot help when the machine itself is the limit. Meeting the peak target needs more CPU (a server, not a shared laptop), a production stack (php-fpm + nginx with OPcache and `config:cache`/`route:cache`), and a re-measurement from a separate machine.
- **Memory** grew from about 46 MB to 76 MB with 4 workers. That is still small, so memory is not a constraint.

<!-- compare:end -->

## 4. Environment and configuration comparison

| Aspect | A: `artisan serve`, 1 worker | B: `artisan serve`, 4 workers | Production (target, not built) |
|---|---|---|---|
| Transport | HTTP on 127.0.0.1 | HTTP on 127.0.0.1 | HTTPS, CA certificate, HSTS, `SECURITY_REQUIRE_HTTPS=true` |
| Concurrency | 1 PHP process (requests queue) | 4 PHP processes (`PHP_CLI_SERVER_WORKERS=4`) | php-fpm pool sized to CPU/RAM behind nginx |
| `APP_ENV` / `APP_DEBUG` | local / true | local / true | production / **false** |
| Database | local MySQL | local MySQL | managed MySQL/MariaDB with backups |
| Config caching | none | none | `php artisan config:cache route:cache` |
| Flutter build | `flutter run` | `flutter run` | `flutter build web --release` on static hosting |
| Peak p95 (measured) | 5,565.5 ms | 4,157.8 ms | unknown: not measured |
| Ordinary p95 (measured) | 636.8 ms | 362.2 ms | unknown: not measured |

## 5. Flutter Web observations

Observed on 1 December 2026 in Chrome DevTools, with `flutter run -d chrome --web-port 5050` (debug build) against `php artisan serve` and the demo accounts. Screenshots: `docs/week16/evidence/screenshots/`.

| Observation | How | Result | Evidence |
|---|---|---|---|
| First load: requests and size | Network tab, *Disable cache*, hard reload | **242 requests, 53.7 MB transferred** (57.6 MB resources). This is the **debug** build, which ships unminified code. A `--release` build is much smaller and must be measured before any deployment. | Figure 1 |
| Loading indicator | Throttling *Slow 4G*, sign in | Spinner shown on the Sign In button; sign-in took about 1.1 s and each dashboard API call about 0.6–0.7 s under Slow 4G | Figure 2 |
| Error state with the API stopped | Stop `php artisan serve`, press the app's refresh icon | Error card with a **Try Again** button; the app did not crash. **Finding D-07:** the message showed raw exception text, including the internal API URL (`ClientException: Failed to fetch, uri=http://127.0.0.1:8000/api/activities`). Fixed and **retested**: it now reads "Cannot reach the server right now. Check your connection and try again." with no internal address. | Figures 3 and 4 |
| Session-expired notice | `SANCTUM_TOKEN_EXPIRATION=1`, wait, press refresh | Returned to sign-in with "Your session has expired. Please sign in again." | Week 14, Figure 6 |
| Responsive layout | Device toolbar at 400 px; desktop at 1440 px | Cards stack in one column and the bottom navigation stays usable; no overflow. Automated check at 375, 768 and 1440 px (`RESP01`) passed. | Week 14, Figures 7 and 9 |
| Reservation retry visible to the user | Automated (Flutter `retries a 503 once…`; backend `rel02_*`) | Recovered on attempt 2 with the same request key; covered by tests rather than a screenshot | Week 15 test output |

## 6. Monitoring and health signals

| Signal | Source | Healthy | Action when unhealthy |
|---|---|---|---|
| `GET /api/health` | `HealthController` (reads the `migrations` table) | `200 {"status":"ok"}` | `503 degraded` → check the database; see the runbook in the maintenance plan |
| `GET /up` | Laravel built-in | 200 | Application not booting → check `storage/logs/laravel.log` |
| `automation_logs` with `status = permanent_failure` | Database | none new | Coordinator follows up with the student (routed failure) |
| `auth.login_failed` / `authz.denied` log lines | `storage/logs/laravel.log` | low, steady | A spike means possible guessing or misuse: review the IPs |
| 429 responses | Load-test output / logs | 0 under ordinary load | Review the limits or the client retry behaviour |

Quick health watch during a run:

```bash
while true; do curl -s -o /dev/null -w "%{http_code} %{time_total}s\n" http://127.0.0.1:8000/api/health; sleep 2; done
```

## 7. Rollback and recovery rehearsal

```bash
bash scripts/week16_recovery_drill.sh http://127.0.0.1:8000/api
```

The drill backs up the database (mysqldump), checks baseline health, then stops MySQL (health must turn 503). It restarts MySQL and measures the **time to recover**, then rolls the latest migration back and forward with health checks in between.

**Result (1 December 2026, see `docs/week16/evidence/recovery-drill-*.md`):** the backup succeeded (33,902-byte dump). Health was 200 at baseline, **503 `degraded` while MySQL was stopped**, and **200 again 1 second after MySQL restarted**. Rolling back the latest migration (`add_rejection_reason_to_service_hours_table`) and re-applying it both succeeded, and health stayed 200 throughout. It writes `docs/week16/evidence/recovery-drill-<time>.md`.

**Code rollback procedure** (rehearse once and record the output):

```bash
git tag -a w16-candidate -m "Week 16 candidate"        # before any risky change
# ... change goes wrong ...
git checkout w15-final                                  # previous known-good tag
cd backend && php artisan migrate:status                # migrations newer than that tag?
php artisan migrate:rollback --step=N                   # only if the schema changed
php artisan config:clear && php artisan route:clear
curl -s http://127.0.0.1:8000/api/health               # must be 200
```

## 8. Conditional readiness recommendation

> **Recommendation:** **Not ready for production.** Ready only for a **supervised pilot with controlled data**, once the conditions below are met.
>
> **Conditions:** run behind php-fpm + nginx (never `artisan serve`) with enough workers to meet the peak target, re-measured; HTTPS with a CA certificate and `SECURITY_REQUIRE_HTTPS=true`; `APP_DEBUG=false`; automated MySQL backups with a tested restore; restricted `CORS_ALLOWED_ORIGINS`; demo accounts removed.
>
> **Based on:** zero errors in all four runs (1,860 requests). With 4 workers the ordinary load meets its target (p95 362 ms), but the peak load does not in either configuration (p95 5.6 s with 1 worker, 4.2 s with 4 workers, against a 1.5 s target), and the laptop's CPU was saturated. The API recovered from a database outage within 1 s of restart, and a migration rollback and roll-forward both succeeded.
>
> **Limitations:** one laptop with the load generator on the same machine; 2-minute runs; read-only request mix; 10 demo accounts; local MySQL; HTTP only. The results say nothing about a real network, long-running use, or concurrent writes at scale.
>
> **Not demonstrated (future operational work):** production hosting, TLS on a real domain, MySQL backup restore from off-machine storage, central logging and alerting, load from separate machines, a soak test over hours.

## 9. Week 16 deliverable checklist

- [ ] Ordinary and peak workload models (§1)
- [ ] Response-time, throughput, error and resource-use evidence (`docs/week16/evidence/load-*`)
- [ ] Flutter Web loading, error and responsive observations (§5 + screenshots)
- [ ] Environment and configuration comparison (§4)
- [ ] Monitoring and health-check evidence (§6 + drill report)
- [ ] Rollback/recovery plan and rehearsal (`recovery-drill-*.md`)
- [ ] Conditional readiness recommendation (§8)
