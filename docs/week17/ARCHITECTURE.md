# Week 17 — Architecture, Alternatives and Final Recommendation (AS3)

## 1. Context

```mermaid
flowchart TB
    Student(["Student<br/>(browser / phone)"]) --> Web
    Coord(["Coordinator<br/>(browser)"]) --> Web
    Partner(["Partner supervisor / adviser<br/>(future role)"]) -.-> Web
    Web["Flutter Web app<br/>static files"] -- "HTTPS JSON + bearer token" --> API["Laravel 12 REST API<br/>Sanctum · validation · roles"]
    API --> DB[("MySQL<br/>(SQLite in-memory for tests)")]
    API --> Logs[["Laravel log + automation_logs"]]
    Monitor["Health monitor"] -- "GET /api/health" --> API
```

## 2. Components

| Layer | Component | Responsibility | Key files |
|---|---|---|---|
| Client | Flutter Web UI | Screens, client validation, loading/empty/error states | `frontend/lib/main.dart`, `frontend/lib/validators.dart` |
| Client | `ApiService` | HTTP calls, in-memory session, expiry handling, bounded retry with an idempotency key | `frontend/lib/services/api_service.dart` |
| Edge | Middleware | HTTPS enforcement, CORS allow-list, rate limits, authentication, role checks, security headers | `backend/bootstrap/app.php`, `backend/app/Http/Middleware/*` |
| Application | Controllers | Validation, ownership checks, transactions with row locks, structured automation logs | `backend/app/Http/Controllers/Api/*` |
| Domain services | `ProgressService`, `ProgressCertificate` | Remaining-hour calculation; HMAC-signed statements | `backend/app/Services/*` |
| Cross-cutting | `SensitiveData`, `RedactSensitiveData` | Scrubbing credentials and tokens from logs | `backend/app/Support`, `backend/app/Logging` |
| Data | Eloquent models + migrations | Users, activities, reservations, service hours, automation logs, tokens | `backend/app/Models`, `backend/database/migrations` |

## 3. Main workflow data flow

```mermaid
sequenceDiagram
    actor S as Student
    participant F as Flutter Web
    participant A as Laravel API
    participant D as Database
    actor C as Coordinator

    S->>F: Reserve activity
    F->>A: POST /reservations {activity_id, request_key} (attempt 1)
    A-->>F: 503 retryable (transient)
    F->>A: same request_key (attempt 2)
    A->>D: lock activity, check capacity, insert
    A-->>F: 201 recovered
    S->>F: Submit 3 hours (on/after activity date)
    F->>A: POST /service-hours
    A->>D: pending
    C->>A: PATCH /service-hours/{id}/approve (role: admin)
    A->>D: approved, reviewed_by
    S->>F: View progress
    F->>A: GET /progress
    A-->>F: approved / required / remaining
```

## 4. Architecture alternatives

| Criterion | **A. Flutter Web + Laravel REST API (chosen)** | B. Laravel monolith (Blade + Livewire) | C. Flutter Web + Firebase (Auth + Firestore) |
|---|---|---|---|
| Fit with the module (Flutter Web required) | ✔ required stack | ✘ no Flutter Web client | ✔ |
| Server-side authorization | Strong: every rule lives in PHP | Strong | Security rules language, harder to test |
| Testability | PHPUnit feature tests + Flutter tests | PHPUnit, browser tests | Emulator suite; rules tests |
| Transactions and row locks (capacity, idempotency) | ✔ database transactions | ✔ | Limited (Firestore transactions, no relational constraints) |
| Secrets and key ownership | Team owns `APP_KEY` and the DB | Same | Google owns the infrastructure; API keys public by design |
| Hosting cost and ops | Needs a PHP host + DB + static hosting | One PHP host | Free tier, low ops |
| Team skills | Already used in Weeks 13–16 | Laravel only | New platform |
| Vendor lock-in | Low | Low | High |
| CORS / two origins | Must be configured (done) | None | None |

**Recommendation: A.** It meets the required Flutter Web stack, keeps every authorization and integrity rule on a server we control and can test, and supports the transactional rules (capacity, idempotent retry) the workflow depends on. **Cost of this choice:** two deployables (static web + API), CORS configuration, and a PHP host to operate. **Review condition:** if the project must run with no server to maintain, re-evaluate C and accept weaker relational guarantees.

## 5. Decision records

| ADR | Decision | Status |
|---|---|---|
| [ADR-001](../adr/ADR-001-session-tokens.md) | Expiring Sanctum bearer tokens, in memory | Accepted |
| [ADR-002](../adr/ADR-002-signed-progress-statements.md) | HMAC-signed progress statements | Accepted |
| [ADR-003](../adr/ADR-003-https-enforcement.md) | HTTPS enforced by refusal, not redirect | Accepted |
| [ADR-004](../adr/ADR-004-architecture-and-database.md) | REST API + Flutter Web; MySQL for development, in-memory SQLite for tests | Accepted |

## 6. Final recommendation

Continue with architecture A as a **supervised pilot candidate using controlled data**, subject to the conditions in the Week 16 readiness recommendation and the open items in [KNOWN_LIMITATIONS.md](KNOWN_LIMITATIONS.md). The prototype shows the bounded workflow end to end; it does not show production operation.
