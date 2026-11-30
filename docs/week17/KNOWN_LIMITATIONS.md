# Known limitations and residual risks

What the prototype **demonstrates** is separate from what is **future operational work**.

## Demonstrated (with controlled data, locally)

- One complete normal path: activity → reservation → attendance hours → coordinator approval → remaining hours → completion.
- Invalid, unauthorized, forbidden, unavailable-service and recovery paths, with automated tests and adverse-test scripts.
- Bounded retry with an idempotency key (max 3 attempts), recovered transient failure, permanent failure routed to `automation_logs`.
- Expiring sessions, HTTPS enforcement, role and ownership checks, log redaction, signed progress statements.

## Functional limitations

| # | Limitation | Impact | Planned handling |
|---|---|---|---|
| L1 | Only two roles (`student`, `admin`). Partner supervisors and advisers from the problem statement are not modelled | Coordinators verify on their behalf | Add `supervisor` and `adviser` roles with activity-scoped approval |
| L2 | Attendance evidence is a text description. No file upload or photo | Weaker evidence | Add a file upload with type/size limits and malware scanning |
| L3 | No reservation cancellation endpoint (the `cancelled` status exists in the schema) | A student cannot release a slot | Add `DELETE /reservations/{id}` before the activity date |
| L4 | No deadline-reminder notifications (email or push) | Students must check the app | Scheduled job + mail once an SMTP service is available |
| L5 | Progress statement verification has no UI yet (API only) | Coordinators use the script or Postman | Add a "Verify statement" page for admins |
| L6 | No password reset or email verification | An admin must reset passwords manually | Laravel password-reset flow once mail is configured |
| L7 | The required-hours figure is one setting (`REQUIRED_SERVICE_HOURS`, default 40) | Cannot differ per programme or year level | Store requirements per programme |

## Technical limitations and residual risks

| # | Limitation / risk | Why accepted for now | Required before real use |
|---|---|---|---|
| R1 | Automated tests run on in-memory SQLite, where `lockForUpdate` has no effect | Fast, isolated tests with no database server | Run the suite once against a throw-away MySQL database (ADR-004) |
| R2 | Performance measured on one laptop, 120 s runs, read-only mix | Course scope | Load from separate machines; soak test; mixed writes |
| R3 | Local development runs over HTTP (`php artisan serve`); HTTPS proven by automated tests only | Loopback traffic only | CA-issued certificate; `SECURITY_REQUIRE_HTTPS=true` |
| R4 | Token in browser memory can be read by injected script (XSS) until it expires | Short expiry and revocation reduce the impact | Content-Security-Policy on the web host; consider HttpOnly cookie sessions |
| R5 | `APP_KEY` compromise allows statement forgery | Key kept out of git | Secret storage on the host; documented rotation |
| R6 | No central logging, alerting or uptime monitoring | Local logs suffice for the course | Ship logs to a monitored store; alert on `/api/health` |
| R7 | No automated backups; database not encrypted at rest | Demo data only | Daily backups with a tested restore; encrypted storage |
| R8 | Expired tokens accumulate until that user's next sign-in | Small table at prototype scale | Schedule `php artisan sanctum:prune-expired --hours=24` |
| R9 | App timezone defaults to UTC unless `APP_TIMEZONE=Asia/Manila` is set | Existing local data was stored in UTC | Set the timezone on a fresh deployment |
| R10 | UI text is English only and has not been audited for accessibility | Course scope | Accessibility review (contrast, screen readers, keyboard) |

The prototype has **not** been deployed, has **not** handled real student records, and UAT acceptance does **not** authorize production use.
