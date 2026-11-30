# Week 14 — Secure Data Exchange and Encryption (SA8 / IA5)

Project 20 · Community Service Hours Tracker · Flutter Web + Laravel 12 API

This document covers the Week 14 deliverables: data classification, the data-flow diagram, the protection-requirements matrix, why each control was chosen (and what was rejected), key and secret handling, the adverse-test record, and residual risk.

> **Evidence rule.** Every "Actual result" in this folder comes from running the scripts listed below on the team's machine. Nothing here is a predicted result.

---

## 1. Data classification and minimization

| Data item | Where it lives | Classification | Needed for | Minimization decision |
|---|---|---|---|---|
| Student name | `users.name` | Personal (low) | Identify the student to the coordinator | Kept. It is the only identity field shown on signed progress statements. |
| Email address | `users.email` | Personal (moderate) | Sign-in, coordinator contact | Returned only in `/user` and in coordinator views. Not in progress statements. Not in logs (failed logins log a keyed hash). |
| Password | `users.password` | **Secret** | Authentication | Stored only as a bcrypt hash and never returned or logged. |
| Bearer token | `personal_access_tokens.token` (SHA-256 of the token) | **Secret** | Session | Plain token returned once at sign-in and held **in memory** by Flutter (not localStorage). Expires after `SANCTUM_TOKEN_EXPIRATION` minutes and is revoked on logout. Redacted from logs. |
| Service hours, descriptions | `service_hours` | Personal record (moderate, integrity-critical) | Requirement completion | Integrity matters more than secrecy. Changes go through role checks; progress statements are signed (HMAC). |
| Rejection reason | `service_hours.rejection_reason` | Personal record | Correction workflow | Stored in its own column (D-04). Only its length goes into automation logs. |
| Automation / audit logs | `automation_logs`, `storage/logs` | Internal | Accountability, recovery | Records event, attempt, status and ids only. Credentials, tokens and free text are scrubbed (`App\Support\SensitiveData`). |
| `APP_KEY` | `backend/.env` | **Secret key** | Laravel encryption + HMAC key derivation | Never committed (`.gitignore`). Generated per machine with `php artisan key:generate`. |

**Not collected:** phone numbers, addresses, birthdates, student ID numbers and photos. The workflow does not need them. Registration accepts only name, email and password, and any `role` field sent is ignored.

---

## 2. Data-flow diagram

```mermaid
flowchart LR
    subgraph Browser["Student / Coordinator browser (untrusted)"]
        F["Flutter Web app<br/>token in memory only"]
    end

    subgraph Server["Laravel API (trusted boundary)"]
        MW["Middleware<br/>RequireHttps · CORS allow-list<br/>throttle · auth:sanctum · role:"]
        C["Controllers<br/>validation · ownership checks"]
        S["ProgressCertificate<br/>HMAC-SHA256"]
        L["Logs<br/>redaction tap + scrubbing"]
    end

    DB[("MySQL<br/>bcrypt hashes · SHA-256 token hashes<br/>service-hour records")]
    ENV[/".env (APP_KEY, settings)<br/>not in git"/]

    F -- "1. HTTPS: email + password" --> MW
    MW -- "2. bearer token + expires_at" --> F
    F -- "3. HTTPS: Authorization: Bearer …" --> MW
    MW --> C
    C <--> DB
    C --> S
    S -. "key derived from APP_KEY" .- ENV
    C --> L
    F -- "4. signed progress statement" --> Coord["Coordinator verifies<br/>POST /progress/certificate/verify"]
```

Trust boundaries: (a) between the browser and the API, where everything from the client is validated and roles come from the database; (b) between the API and the database/log files, where secrets are hashed and logs are scrubbed.

---

## 3. Protection-requirements matrix

| ID | Objective | Requirement | Chosen control | Rejected alternative (why) | Evidence | Limitation |
|---|---|---|---|---|---|---|
| P1 | Confidentiality | Credentials and tokens are not readable in transit | `RequireHttps` middleware refuses plain HTTP when `SECURITY_REQUIRE_HTTPS=true` (default in production); HSTS over HTTPS; TLS terminated by the web server in deployment | Redirecting HTTP→HTTPS (the token would already have been sent in clear text) | `sec06_*` tests | Local development runs over HTTP on 127.0.0.1; HTTPS shown by automated tests, not by a local certificate |
| P2 | Confidentiality | Passwords cannot be recovered from the database | bcrypt (Laravel `hashed` cast, cost 12) | SHA-256 (fast, so guessing is cheap); reversible encryption (the key would decrypt every password) | `sec10_passwords_are_stored_as_bcrypt_hashes` | Strength depends on users' password choices |
| P3 | Authenticity | Only signed-in users call protected endpoints | Sanctum bearer tokens with expiry and server-side revocation | JWT (no simple server-side revocation; would need a second key); long-lived tokens | `sec01_*`, `sec02_*`, `sec03_*`; A02–A04 | A stolen token works until it expires (120 min) |
| P4 | Authorization | Users act only within their role and on their own records | `role:` route middleware + controller checks + ownership queries | Trusting a role sent by the client | `sec04_*`, `sec05_*`; A06–A08, A14 | Only two roles: partner supervisor and adviser roles are not built yet |
| P5 | Integrity | A progress statement cannot be altered without detection | HMAC-SHA256 over the canonical payload, key derived from `APP_KEY`, constant-time comparison | Encryption only (hides the hours but does not detect changes); RSA/Ed25519 signatures (key-pair management with no benefit while one server both signs and verifies) | `sec13_*`; A11–A13 | Anyone holding `APP_KEY` can forge; rotating `APP_KEY` invalidates outstanding statements |
| P6 | Availability | Password guessing and request floods are slowed | `throttle:login` (5/min per email+IP), `throttle:api` (300/min per user) | Account lockout (lets an attacker lock out real students) | `sec09_*`; A15 | Not a DDoS defence; IP-based limits can be shared by a school NAT |
| P7 | Accountability | Security-relevant events are recorded without leaking secrets | `auth.login_failed` (hashed email + IP), `authz.denied`, automation logs; redaction tap | Logging full requests | `sec11_*` | Logs are local files; no central log store or alerting |
| P8 | Privacy | Only needed fields leave the server | Column-limited eager loads, minimal `/user`, no email in statements | Returning full Eloquent models | `sec12_*`, `fr01_*` | Coordinators still see student emails (needed for contact) |
| P9 | Integrity | Invalid input is rejected consistently by client and server | Laravel validation (source of truth) + matching Flutter validators | Client-only validation | `val0*` backend tests; `validators_test.dart` | Validation messages are English only |

---

## 4. Control-selection rationale and misuse warnings

**Decision question:** *What is the smallest set of cryptographic mechanisms that protects credentials, sessions and service-hour integrity for this prototype?*

| Mechanism | Used for | Why it fits | Misuse warning |
|---|---|---|---|
| TLS (HTTPS) | All traffic | The only practical way to protect passwords and tokens in transit | A self-signed certificate that users click through teaches people to ignore warnings. Use a CA-issued certificate on any shared server. |
| bcrypt (one-way, salted, slow) | Passwords | Built for passwords, with a per-hash salt and a tunable cost | Never use MD5/SHA-1/SHA-256 for passwords. Never "decrypt" a password. Reset it instead. |
| SHA-256 (Sanctum) | Stored token lookup | Tokens are long and random, so a fast hash is enough here | This is not acceptable for passwords. |
| HMAC-SHA256 | Progress statements | Detects any change, and one server both signs and verifies | Compare with `hash_equals` (constant time), check the MAC **before** trusting content, and never reuse `APP_KEY` raw (we derive a separate key). |
| Encryption (not used) | — | No field needs to be hidden from the server itself. Encryption at rest would add key management without a matching threat. | Encryption alone does **not** detect modification. If added later, use authenticated encryption (Laravel `Crypt`, AES-256-GCM/CBC+HMAC). |
| Digital signatures (not used) | — | Would matter if a third party had to verify statements **without** calling our API | Revisit if partner organisations need offline verification (the ADR records this as the review condition). |

Architecture decision records: [`docs/adr/ADR-001-session-tokens.md`](../adr/ADR-001-session-tokens.md), [`docs/adr/ADR-002-signed-progress-statements.md`](../adr/ADR-002-signed-progress-statements.md), [`docs/adr/ADR-003-https-enforcement.md`](../adr/ADR-003-https-enforcement.md).

---

## 5. Key and secret handling

| Secret | Created by | Stored in | Committed? | Rotation |
|---|---|---|---|---|
| `APP_KEY` | `php artisan key:generate` | `backend/.env` | No (`.gitignore`: `.env`, `**/.env`) | Generate a new key, then sign everyone in again. Outstanding progress statements stop verifying (intended). |
| Database password (MySQL, if used) | DBA / developer | `backend/.env` | No | Change in the DB and in `.env` |
| `DEMO_PASSWORD` | Team member, locally | Shell or `.env` | No; `.env.example` holds an empty value | Change any time and re-run `DemoSeeder` |
| User tokens | Sanctum at sign-in | Browser memory; DB stores a SHA-256 hash | No | Expire after 120 min; deleted at logout; expired ones are purged at the next sign-in |

**Flutter Web holds no secrets.** Compiled web assets are public. The only build-time value is the public API URL (`--dart-define=API_BASE_URL=…`).

**How to show this (evidence):**

```bash
bash scripts/secret_scan.sh            # tracked files, .env ignore check, DB/log files
cd frontend && flutter build web --release && cd ..
bash scripts/secret_scan.sh --build    # also scans frontend/build/web
```

Screenshots must not show `.env` contents, tokens (`1|abc…`), or real student data. Use the DemoSeeder accounts (`*@demo.test`) for every screenshot.

---

## 6. Adverse-test record

Run against the running API with demo data:

```bash
cd backend && DEMO_PASSWORD='your-demo-password' php artisan db:seed --class=DemoSeeder && cd ..
php scripts/week14_adverse_tests.php http://127.0.0.1:8000/api
```

The script writes `docs/week14/evidence/adverse-tests-<timestamp>.md` with expected vs. actual status codes for altered, expired, invalid and unauthorized requests, plus tamper detection on signed statements. Tokens are redacted. **Attach that generated file. Do not retype the results.**

| ID | Scenario | Expected |
|---|---|---|
| A01 | Valid login | 200 + `expires_at` |
| A02 | No token | 401 |
| A03 | Altered token | 401 |
| A04 | Expired token | 401 |
| A05 | Wrong password | 401, generic message |
| A06 | Student calls an admin endpoint | 403 |
| A07 | Student uses another student's reservation | 404 (same as "not found") |
| A08 | Student approves hours | 403 |
| A09–A10 | Invalid input | 422 |
| A11–A12 | Issue and verify a genuine statement | 200 / 200 |
| A13 | Statement with altered hours | 422 `tampered` |
| A14 | Student verifies a statement | 403 |
| A15 | 6 rapid failed logins | 429 |
| A16 | Security headers present | `nosniff`, `DENY` |

Automated equivalents run in `php artisan test` (see the Week 15 traceability matrix).

**Flutter Web screenshots to capture** (demo accounts only): sign-in validation error · wrong-password message · "session expired" notice after the token expires (set `SANCTUM_TOKEN_EXPIRATION=1`, wait 1 minute, click refresh) · 403 message when a student account tries an admin action · service-hour form validation (0 hours, 1.005 hours, empty description) · progress card · DevTools *Network* tab showing the `Authorization: Bearer` header only on API calls, and **no** token in localStorage (Application → Local Storage is empty).

---

## 7. Residual-risk statement

After these controls, the remaining risks are:

1. **Token theft in the browser.** A script injected into the page (XSS) could read the in-memory token until it expires. The impact is limited by the 120-minute expiry and logout revocation. Flutter's rendering lowers but does not remove XSS risk.
2. **`APP_KEY` compromise.** Anyone with the key could forge progress statements and decrypt Laravel-encrypted data. Mitigation: `.env` stays off git and shared drives, and the key is rotated if exposed.
3. **No HTTPS in local development.** The local server (`php artisan serve`) runs on HTTP over the loopback interface. HTTPS enforcement is proven by automated tests only. A deployment needs a CA-issued certificate and `SECURITY_REQUIRE_HTTPS=true`.
4. **Shared-IP throttling.** Students behind one campus NAT share the per-IP part of the limiter key. The email is part of the key, so one student's mistakes do not block another's account.
5. **Two roles only.** Partner supervisors and advisers from the problem statement are not modelled. Coordinators (admin) verify on their behalf.
6. **No multi-factor authentication or password reset.** Out of scope for the prototype.
7. **Database at rest is not encrypted** (local MySQL). Accepted for controlled demo data. Real student records need disk or database encryption and backups.

These risks are **accepted for a controlled prototype with demo data only**. They are **not** accepted for production use with real student records.

---

## 8. Week 14 deliverable checklist

- [ ] Data-flow diagram and protection matrix (this file)
- [ ] Flutter Web validation and protected API interaction (screenshots listed in §6)
- [ ] Secure data exchange using approved libraries (Sanctum, bcrypt, `hash_hmac`; code in `backend/app`)
- [ ] Key and secret-handling evidence: `docs/week14/evidence/secret-scan-*.txt`
- [ ] Adverse-test record: `docs/week14/evidence/adverse-tests-*.md`
- [ ] Residual-risk statement (§7)
- [ ] Individual contribution note: `docs/week18/CONTRIBUTION_RECORD.md`
