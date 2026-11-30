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

```bash
cd backend && DEMO_PASSWORD='your-demo-password' php artisan db:seed --class=DemoSeeder && cd ..

# Environment A: Herd (nginx + php-fpm), HTTPS
php scripts/week16_loadtest.php ordinary https://backend.test/api herd-https
php scripts/week16_loadtest.php peak     https://backend.test/api herd-https

# Environment B: php artisan serve (single process), HTTP. In another terminal:
#   cd backend && php artisan serve
php scripts/week16_loadtest.php ordinary http://127.0.0.1:8000/api artisan-serve
php scripts/week16_loadtest.php peak     http://127.0.0.1:8000/api artisan-serve
```

Each run writes `docs/week16/evidence/load-<profile>-<env>-<time>.md` (summary), `.json`, a per-request CSV and a resource-sample CSV. Paste the generated tables below. **Do not round or retype the numbers.**

Before the peak runs, decide whether to observe the limiter (keep `API_RATE_LIMIT_PER_MINUTE=300`) or measure raw capacity (temporarily set it to `5000` and restart). Record which you chose. 25 virtual users sharing 10 demo accounts can exceed 300 requests/min per account.

Close other heavy apps during the runs and note the laptop model, its CPU, and whether it was on mains power.

## 3. Results (paste generated tables)

| Run | Environment | Requests | Throughput (req/s) | p50 ms | p95 ms | Error % | 429s | Avg CPU % | Max memory MB | Meets target? | Evidence file |
|---|---|---|---|---|---|---|---|---|---|---|---|
| Ordinary | herd-https | | | | | | | | | | |
| Peak | herd-https | | | | | | | | | | |
| Ordinary | artisan-serve | | | | | | | | | | |
| Peak | artisan-serve | | | | | | | | | | |

## 4. Environment and configuration comparison

| Aspect | A: Herd (nginx + php-fpm) | B: `php artisan serve` | Production (target, not built) |
|---|---|---|---|
| Transport | HTTPS (Herd local certificate) | HTTP only | HTTPS, CA certificate, HSTS |
| Concurrency | several php-fpm workers | one PHP process (requests queue) | php-fpm pool sized to CPU/RAM |
| `APP_ENV` / `APP_DEBUG` | local / true | local / true | production / **false** |
| `SECURITY_REQUIRE_HTTPS` | true (rehearsal) | false | true |
| Database | local MySQL (from `.env`) | local MySQL (from `.env`) | managed MySQL/MariaDB with backups |
| Config caching | none | none | `php artisan config:cache route:cache` |
| Flutter build | `flutter run` (debug) | `flutter run` (debug) | `flutter build web --release` |
| Observed p95 (peak) | from §3 | from §3 | unknown: not measured |

**Interpretation guide:** if B is much slower than A under peak load, the single-process server is the bottleneck, not the application code. That is a reason never to deploy with `artisan serve`.

## 5. Flutter Web observations

Use Chrome DevTools (Network: "Slow 4G" throttling, Disable cache) on `flutter run -d chrome --web-port 5050 --release`.

| Observation | How | Result (fill in) | Screenshot |
|---|---|---|---|
| First load time and transferred size | Network tab, hard reload | | |
| Loading indicator shown while data loads | Student dashboard on Slow 4G | | |
| Error state when the API is stopped | Stop the API, press refresh | | |
| Session-expired notice | `SANCTUM_TOKEN_EXPIRATION=1`, wait, refresh | | |
| Layout at 375 px, 768 px, 1440 px | Device toolbar | | |
| Reservation retry visible to the user | `localAutomationTestMode = 'transient_once'` | | |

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
while true; do curl -s -o /dev/null -w "%{http_code} %{time_total}s\n" https://backend.test/api/health; sleep 2; done
```

## 7. Rollback and recovery rehearsal

```bash
bash scripts/week16_recovery_drill.sh https://backend.test/api
```

The drill: backs up the database (mysqldump for MySQL) → baseline health → **database outage** (with MySQL the script asks you to stop the server; health must turn 503) → restart and **time to recover** → **migration rollback and roll-forward** with health checks. It writes `docs/week16/evidence/recovery-drill-<time>.md`.

**Code rollback procedure** (rehearse once and record the output):

```bash
git tag -a w16-candidate -m "Week 16 candidate"        # before any risky change
# ... change goes wrong ...
git checkout w15-final                                  # previous known-good tag
cd backend && php artisan migrate:status                # migrations newer than that tag?
php artisan migrate:rollback --step=N                   # only if the schema changed
php artisan config:clear && php artisan route:clear
curl -s https://backend.test/api/health                 # must be 200
```

## 8. Conditional readiness recommendation (complete after §3–§7)

> **Recommendation:** ☐ Ready for a supervised pilot with controlled data ☐ Not ready
>
> **Conditions that must hold:** HTTPS with a CA certificate; `APP_DEBUG=false`; MySQL with automated backups; php-fpm (not `artisan serve`); `SECURITY_REQUIRE_HTTPS=true`; restricted `CORS_ALLOWED_ORIGINS`; demo accounts removed.
>
> **Based on:** [ordinary/peak results, environment, duration], recovery drill [time to recover], [UAT outcome].
>
> **Limitations:** measured on one laptop with the load generator on the same machine; 120-second runs; read-only mix; 10 demo accounts; local MySQL. Says nothing about a real network, many hours of use, or concurrent writes at scale.
>
> **Not demonstrated / future operational work:** production hosting, a CA certificate, backups/restore of MySQL, central logging and alerting, load from separate machines, a soak test over hours.

## 9. Week 16 deliverable checklist

- [ ] Ordinary and peak workload models (§1)
- [ ] Response-time, throughput, error and resource-use evidence (`docs/week16/evidence/load-*`)
- [ ] Flutter Web loading, error and responsive observations (§5 + screenshots)
- [ ] Environment and configuration comparison (§4)
- [ ] Monitoring and health-check evidence (§6 + drill report)
- [ ] Rollback/recovery plan and rehearsal (`recovery-drill-*.md`)
- [ ] Conditional readiness recommendation (§8)
