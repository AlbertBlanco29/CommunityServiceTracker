# Week 17 UAT results: developer-run UAT walkthrough

## Basis of this UAT

| Item | Record |
|---|---|
| Type | **Developer-run UAT walkthrough.** The developer ran every scenario. No external participants took part. Each result is backed by the automated test results and screenshots produced on 1 December 2026. |
| Approval | Verbal approval from the instructor to complete Week 17 with a developer-run walkthrough (reported by the student; recorded 1 December 2026) |
| Build | `dd3f9b4` (main branch, pushed to GitHub) |
| Environment | Flutter Web on `localhost:5050` → Laravel API on `127.0.0.1:8000` (`php artisan serve`), local MySQL, `DemoSeeder` demo accounts only |
| What this does **not** show | How real students and coordinators find the app: task times, confusion, ease ratings and spontaneous comments were **not** collected. A real session with representative users is still needed before any pilot. |

## Scenario results

| ID | Role | Scenario | Result | Evidence |
|---|---|---|---|---|
| UAT-01 | Student | Sign in, view hours, sign out | **Pass** | `fr01_login_returns_expiring_token_and_minimal_user`, `sec03_logout_revokes_the_token_server_side`; Week 14 Figures 1, 2, 7 |
| UAT-02 | Coordinator | Add an activity; 0 hours refused | **Pass** | `fr02_admin_creates_updates_lists_and_deletes_an_activity`, `val02_estimated_hours_boundaries` |
| UAT-03 | Student | Reserve an activity; no second reservation | **Pass** | `fr03_student_reserves_an_available_activity`, `fr03_duplicate_reservation_by_same_student_is_refused` |
| UAT-04 | Student | Submit hours; 0 and 25 refused | **Pass** | `fr07_complete_normal_path_from_activity_to_completion`, `val04_hours_boundaries`; Week 14 Figures 4, 5 |
| UAT-05 | Coordinator | Approve one, reject one with a reason | **Pass** | `fr05_*`, `val06_description_and_reason_lengths` (reason ≥ 5 characters) |
| UAT-06 | Student | Find the rejection reason and resubmit | **Pass** | `fr06_rejected_submission_can_be_corrected_and_resubmitted`, `fr06_rejection_reason_is_stored_separately_from_student_description` |
| UAT-07 | Student | Read the remaining hours | **Pass** | `fr07_only_approved_hours_count_toward_remaining_hours`; Week 14 Figure 7 (36 of 40 hours remaining) |
| UAT-08 | Coordinator | Check a genuine and an edited progress statement | **Pass (API only)** | Week 14 adverse tests A12 (genuine accepted) and A13 (edited rejected). No admin screen yet: limitation L5 |
| UAT-09 | Student | Submit hours for a future activity | **Pass** | `val07_hours_cannot_be_submitted_before_the_activity_date` (fix D-01) |
| UAT-10 | Student | Session expires while the app is open | **Pass** | Week 14 Figure 6 |
| UAT-11 | Student | Use the app at phone size | **Pass** | Week 14 Figure 9 (400 px); Flutter `RESP01` at 375, 768 and 1440 px |
| UAT-12 | Student | Reservation during a temporary server failure | **Pass** | `rel02_transient_failure_is_recovered_on_retry`; Flutter `retries a 503 once with the same request key and recovers` |

All 12 scenarios passed against the recorded evidence. UAT-08 passed through the API only, because there is no screen for it yet.

## Findings and dispositions

| Finding | Scenario | Severity | Description | Decision | Retest |
|---|---|---|---|---|---|
| F-01 (D-07) | Error handling (Week 16 walkthrough) | Minor | With the API stopped, the dashboard showed raw error text including the internal API address | **Fixed**: friendly message, no internal address | Passed: Week 16 Figure 4, Flutter test `D-07 …` |
| F-02 | UAT-08 | Major (coordinator usability) | Coordinators cannot check a progress statement in the app; it needs the API or a script | **Defer**: add a "Verify statement" page (limitation L5) | Not applicable |
| F-03 | UAT-03 | Minor | A student cannot cancel a reservation to free the slot | **Defer**: add cancellation before the activity date (limitation L3) | Not applicable |
| F-04 | All | Minor | The first load of the debug build is 53.7 MB, which would be slow on mobile data | **Defer**: measure and use the `--release` build for any deployment (Week 16 §5) | Not applicable |

## UAT summary

- **Type:** developer-run UAT walkthrough, backed by recorded evidence. No external participants.
- **Scenarios passed:** 12 / 12, one of them through the API only.
- **Findings:** 0 critical, 1 major (deferred), 3 minor (1 fixed and retested, 2 deferred).
- **Decision:** accepted **for demonstration with controlled data only**, with the condition that a UAT session with real students and a coordinator is held before any pilot.
- This acceptance does **not** authorize use with real student records or deployment.
