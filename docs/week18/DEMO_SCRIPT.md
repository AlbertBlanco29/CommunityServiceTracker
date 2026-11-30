# Week 18 — Final demonstration script (E3)

Target: about 10 minutes of live demo, then the evidence map and questions. Practise it twice, with a timer.

## 0. Thirty minutes before

```bash
# Start MySQL first (Herd/DBngin/XAMPP or: brew services start mysql)
cd backend
DEMO_PASSWORD='…' php artisan migrate:fresh --seed --seeder=DemoSeeder   # controlled data, fresh state
php artisan test                                                         # must be all green
curl -s https://backend.test/api/health                                  # 200 ok
cd ../frontend
flutter run -d chrome --web-port 5050 --release --dart-define=API_BASE_URL=https://backend.test/api
```

- Close every other tab and app. Turn off notifications. Set the browser zoom to 110%.
- Open in separate tabs: the app (student), the app in a private window (coordinator), `docs/EVIDENCE_INDEX.md`, the terminal.
- Make sure no `.env`, token or real name is visible on screen.

## 1. Live path (one complete normal path)

| # | Show | Say (one line) | Requirement |
|---|---|---|---|
| 1 | Sign in as `coordinator@demo.test`; create "Mangrove Planting" for today, 3 h, capacity 5 | Coordinators register bounded activities; validation runs on both sides | FR02 |
| 2 | Try 0 hours, then fix it | Client and server enforce the same rules | VAL02 |
| 3 | Private window: sign in as `student5@demo.test`; reserve it | Reservation uses a one-time request key so retries cannot double-book | FR03, REL01 |
| 4 | Submit 3 hours with a description; try 1.005 first | Hours must be > 0, ≤ 24, two decimals, and only after the activity date | FR04, VAL04–07 |
| 5 | Coordinator: approve it | Only the admin role reaches this endpoint; the reviewer is recorded | FR05, SEC04 |
| 6 | Student: refresh; show the progress card | Only approved hours count; remaining hours come from the server | FR07 |
| 7 | Student3: show the rejection reason; resubmit | Correction path; the reason no longer overwrites the student's text (defect D-04) | FR06 |

## 2. Adverse and recovery paths (pick 3 by time)

| Show | How | Expected |
|---|---|---|
| Unauthorized | Student account → admin action (run `php scripts/week14_adverse_tests.php https://backend.test/api` and scroll to A06) | 403 |
| Altered statement | Same script, A13 | 422 `tampered` |
| Expired session | Set `SANCTUM_TOKEN_EXPIRATION=1` before the demo, wait, click refresh | Sign-in page with an "expired" notice |
| Transient failure + recovery | Set `localAutomationTestMode = 'transient_once'`, restart, reserve | Succeeds on attempt 2; `automation_logs`: `failed` → `recovered` |
| Unavailable service | `bash scripts/week16_recovery_drill.sh` (or show its saved report) | Health 503 → 200 after restore |

## 3. Prepared fallback (if live fails)

| Failure | Fallback (decide in advance, rehearse once) |
|---|---|
| API will not start / Herd down | Switch to `php artisan serve` and `--dart-define=API_BASE_URL=http://127.0.0.1:8000/api` (say that HTTPS enforcement is then off) |
| Flutter build fails | Play the screen recording `docs/week18/evidence/demo-recording.mp4` recorded on ____ (commit ____) |
| Database broken | `migrate:fresh --seed --seeder=DemoSeeder` (≈10 s) |
| No projector or laptop | Printed evidence index + screenshots folder on a USB drive |

The recording must be of the same tagged build (`w18-final`) and use demo data only. Say clearly when you are showing the recording and not the live system.

## 4. Close (1 minute)

"What we demonstrated: the complete path, the adverse paths, and recovery, on a local build with controlled data. What we did not demonstrate: production hosting, MySQL at scale, real users. Those are in the known limitations and the maintenance plan."
