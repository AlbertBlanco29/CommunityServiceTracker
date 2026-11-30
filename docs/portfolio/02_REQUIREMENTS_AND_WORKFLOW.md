# 02 Requirements, roles, workflow and acceptance criteria

## Roles and permissions

| Action | Student | Coordinator (admin) | Unauthenticated |
|---|---|---|---|
| Register a student account / sign in | ✔ | sign in | register, sign in |
| View activities | ✔ | ✔ | ✘ 401 |
| Create, update, delete activities | ✘ 403 | ✔ | ✘ 401 |
| Reserve an activity | ✔ (own) | ✘ 403 | ✘ 401 |
| Submit or resubmit hours | ✔ (own reservations, on/after the activity date) | ✘ 403 | ✘ 401 |
| Approve or reject hours | ✘ 403 | ✔ (reason required for rejection) | ✘ 401 |
| View reservations and hours | own only | all | ✘ 401 |
| View progress | own only | any student (`student_id`) | ✘ 401 |
| Get a signed progress statement | ✔ | ✘ 403 | ✘ 401 |
| Verify a progress statement | ✘ 403 | ✔ | ✘ 401 |

## Workflow states

```mermaid
stateDiagram-v2
    [*] --> Reserved: student reserves (capacity, no duplicate)
    Reserved --> Pending: student submits hours (on/after activity date)
    Pending --> Approved: coordinator approves
    Pending --> Rejected: coordinator rejects with reason
    Rejected --> Pending: student corrects and resubmits
    Approved --> [*]: hours count toward completion
```

## Functional requirements and acceptance criteria

| ID | Requirement | Acceptance criterion | Verified by |
|---|---|---|---|
| FR01 | Sign in | Valid credentials return a session that expires; wrong ones give a generic message | `fr01_*`, `sec14_*`, UAT-01 |
| FR02 | Activity registration | Coordinator creates an activity with title, date ≥ today, 1–24 hours, capacity 1–1000 | `fr02_*`, `val02_*`, UAT-02 |
| FR03 | Reservation | One reservation per student per activity; never over capacity; retries never duplicate | `fr03_*`, `rel01_*`, UAT-03 |
| FR04 | Attendance submission | Hours > 0, ≤ 24, 2 decimals, description ≤ 2000, not before the activity date | `val04_*`–`val07_*`, UAT-04 |
| FR05 | Verification | Only pending submissions can be approved or rejected; the reviewer is recorded | `fr05_*`, UAT-05 |
| FR06 | Correction | A rejected submission shows its reason and can be resubmitted | `fr06_*`, UAT-06 |
| FR07 | Completion | Remaining = max(0, required − approved); complete when it reaches 0 | `fr07_*`, UAT-07 |
| FR08 | Progress statement | A signed statement verifies; any change is detected; it expires | `fr08_*`, `sec13_*`, UAT-08 |

## Required paths

| Path | Example | Expected behaviour |
|---|---|---|
| Normal | Full workflow above | Completes with "Requirement complete" |
| Invalid | 0 hours, 1.005 hours, bad date | 422 with field messages; the Flutter form blocks it first |
| Unauthorized | No or expired token | 401; Flutter returns to sign-in with a notice |
| Forbidden | Student calls a coordinator action | 403 with a clear message |
| Unavailable service | Database down, server 503 | Health 503; reservation retried up to 3 times, then routed as a permanent failure |
| Recovery | Transient 503 on attempt 1 | Succeeds on attempt 2 with the same request key, logged as `recovered` |

Non-functional requirements (security, reliability, interoperability) are listed with their tests in `docs/week15/TESTING_AND_HARDENING.md` §2.
