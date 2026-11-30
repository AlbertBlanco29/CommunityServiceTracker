# Technical defense and viva preparation

Each answer below points to the code or evidence you should open while answering. **Read the code yourself before the viva.** You must be able to explain it without these notes. Practise by explaining each file aloud to a classmate.

## Technology and architecture

**Why Flutter Web + Laravel instead of one Laravel app or Firebase?**
Flutter Web is required. A separate API keeps every authorization and integrity rule on a server we control and test, and supports transactions with row locks for capacity. Firebase would move rules into security-rule files and give weaker relational guarantees. → `docs/week17/ARCHITECTURE.md` §4

**Why do tests use SQLite when the app uses MySQL?**
In-memory SQLite makes tests fast and isolated, and they never touch real data. The trade-off: `lockForUpdate()` does nothing on SQLite, so the tests prove the capacity and idempotency *logic*, while real row locking only happens on MySQL. → ADR-004

## Security (expect the most questions here)

**Walk me through a request from the browser to the database.**
`RequireHttps` → CORS → `throttle:api` → `auth:sanctum` (looks up the SHA-256 of the token, checks `expires_at`) → `role:` middleware → controller validation → ownership query (`where student_id = user`) → transaction → response with security headers. → `backend/bootstrap/app.php`, `routes/api.php`

**Why bcrypt for passwords but SHA-256 for tokens?**
Passwords are low-entropy, so the hash must be slow and salted. Tokens are 40 random characters, so guessing is infeasible and a fast hash is enough for lookup.

**Why HMAC for progress statements and not encryption or a digital signature?**
The objective is integrity, not secrecy. Encryption alone does not detect changes. A signature only helps if someone verifies without our server. → ADR-002, `app/Services/ProgressCertificate.php`. Be ready to explain `hash_equals`, why the MAC is checked before decoding, and key derivation from `APP_KEY`.

**What happens if `APP_KEY` leaks?** Statements can be forged and encrypted values decrypted. Rotate the key; everyone signs in again; re-issue statements.

**Why refuse HTTP instead of redirecting?** By the time a redirect comes back, the token or password has already crossed the network in clear text. → ADR-003

**How do you stop a student approving their own hours?** The route is behind `role:admin`, the controller checks the role again, and the role comes from the database, never from the request. → `sec04_role_sent_by_client_is_ignored`

**Why does a foreign reservation return 404 and not 403?** So ids cannot be probed. Unknown and foreign look identical. → `sec05_unknown_and_foreign_reservations_look_identical`

**Where is the token stored in the browser, and why?** In memory only (`ApiService._token`), not localStorage. It disappears when the tab closes and other pages cannot read it. Residual XSS risk is explained in SECURITY_DESIGN §7.

**What is still risky?** Recite three items from the residual-risk statement.

## Automation and reliability

**Why can retrying a reservation not create two?** The client generates one UUID `request_key` per user action and reuses it for every attempt. The column is unique, and the server returns the existing row (`replayed: true`). → `ReservationController::store`, `rel01_*`

**Which errors are retried?** 429/502/503/504, timeouts and connection errors, at most 3 attempts with 1 s and 2 s waits. Validation, 401/403 and 409 are never retried. → `api_service.dart` `retryableStatuses`

**What is a "routed permanent failure"?** After attempt 3, or on a non-retryable error, the event is logged as `permanent_failure` in `automation_logs` for a coordinator to act on.

## Testing

**How do you know the tests test anything?** The regression script reverses the four fixes and shows the same tests failing, then passing after the fixes are restored. → `docs/week15/evidence/*-1-before-fix-*.txt`

**Pick one defect and explain it end to end.** Practise D-03 (0.001 hours stored as 0.00) or D-04 (rejection reason overwriting the student's text): symptom → test → root cause → fix → regression.

**What is not tested?** Real MySQL concurrency, the full dashboards in widget tests (they need a running API), accessibility.

## Performance and deployment

**What do your load numbers mean?** Only what that laptop did with that data for 120 s: read-only mix, load generator on the same machine. They are not production capacity. Explain the difference between `artisan serve` and php-fpm using your own results.

**How would you roll back?** Previous git tag → `migrate:rollback --step=N` only if the schema changed → clear caches → health check. Show the drill report.

## Maintenance

**What would you change first?** Split `main.dart`; add supervisor/adviser roles; MySQL tests; scheduled token pruning. → `docs/week17/MAINTENANCE_PLAN.md`

## Questions to ask yourself the night before

- Can I open each file named here and explain every line I changed?
- Can I run the tests and both evidence scripts without these notes?
- Which parts did I write, which did teammates write, and which came from AI assistance? (Your contribution record must match what you say.)
