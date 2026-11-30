# Week 17 — User Acceptance Testing (SA9)

**Gate:** UAT acceptance does not authorize production deployment. It records whether representative users could complete the bounded workflow with controlled data.

## 1. Plan

| Item | Plan |
|---|---|
| Objective | Confirm that students and a coordinator can complete the normal path, understand error and recovery messages, and use the app on a phone and a laptop |
| Build under test | Commit `dd3f9b4` (main branch on GitHub) |
| Environment | Flutter Web (`flutter run -d chrome --web-port 5050 --release`) → `http://127.0.0.1:8000/api` (`php artisan serve`), demo data from `DemoSeeder` |
| Participants | At least 3 students (classmates outside the team) and 1 person acting as coordinator. Record a **role and a code only** (S1, S2, C1), never names or contact details |
| Consent | Read the consent line aloud and tick it in the session sheet: *"You are testing software with made-up data. You can stop any time. We record what happens, not who you are."* |
| Facilitator rule | Give the scenario card, then observe. Do not help unless the participant is stuck for more than 2 minutes (record it as an assist) |
| Approval | Verbal approval from the instructor to complete Week 17 with a developer-run walkthrough (reported by the student; recorded 1 December 2026) |
| How it was run | No external participants were available before the deadline. The developer ran all 12 scenarios; results are in `UAT_RESULTS.md`. Sections 4 and 5 stay as the template for a real session with users |
| Exit criteria | All **must-pass** scenarios pass for ≥ 3 of 4 participants; no open *critical* finding; every finding has a disposition |

## 2. Roles and controlled data

| Role | Account | Starting state (from DemoSeeder) |
|---|---|---|
| Coordinator (admin) | `coordinator@demo.test` | manages all activities |
| Student with approved hours | `student1@demo.test` | 4 approved hours |
| Student with a pending submission | `student2@demo.test` | 4 hours pending |
| Student with a rejected submission | `student3@demo.test` | rejected: "Attendance sheet shows 4 hours." |
| Student with a reservation today | `student4@demo.test` | reserved "Feeding Program" (today) |
| Fresh students | `student5..10@demo.test` | nothing yet |

Reset between sessions: `DEMO_PASSWORD=… php artisan migrate:fresh --seed --seeder=DemoSeeder` (this wipes the local demo database only).

## 3. Scenarios and acceptance criteria

| ID | Role | Scenario (card text) | Acceptance criteria | Must pass |
|---|---|---|---|---|
| UAT-01 | Student (S) | "Sign in, look at your hours, then sign out." | Signs in within 1 minute; sees approved/remaining hours; signs out and cannot go back | ✔ |
| UAT-02 | Coordinator (C) | "Add a clean-up activity next Saturday for 15 people, 4 hours." | Activity appears in the list with 15 slots; invalid values (0 hours) show a clear message | ✔ |
| UAT-03 | S (student5) | "Reserve the Feeding Program." | Reservation confirmed; the button changes to *Already Reserved*; a second reservation is not possible | ✔ |
| UAT-04 | S (student4) | "You attended today's Feeding Program for 3 hours. Submit your hours." | Submission shows *pending*; entering 0 or 25 hours shows a message before sending | ✔ |
| UAT-05 | C | "Review the pending submissions. Approve one, reject one with a reason." | Approve and reject both work; the reason is required (≥ 5 characters) | ✔ |
| UAT-06 | S (student3) | "Your submission was rejected. Find out why and fix it." | Finds the reason; resubmits; status becomes *pending* | ✔ |
| UAT-07 | S (student1) | "How many more hours do you need?" | Reads the remaining hours from the progress card without help | ✔ |
| UAT-08 | C | "A student sent you a progress statement code. Check that it is genuine. Then check one that was edited." | Valid → accepted; edited → *altered* message. (Run with `scripts/week14_adverse_tests.php` or Postman if no UI yet: note this) | |
| UAT-09 | S | "Try to submit hours for next week's Tree Planting." | Clear refusal explaining the activity date | |
| UAT-10 | S | "Leave the app open, come back after your session expires, and refresh." | Lands on sign-in with an *expired session* message, not a crash (`SANCTUM_TOKEN_EXPIRATION=1` for this session) | ✔ |
| UAT-11 | S (phone) | Repeat UAT-03 and UAT-07 on a phone-sized screen (Chrome device toolbar or a real phone on the same Wi-Fi) | No cut-off text or buttons; everything reachable | ✔ |
| UAT-12 | S | "The server is having problems. Try to reserve." (facilitator enables `transient_once`) | The app retries and the reservation succeeds; the participant understands what happened | |

## 4. Session sheet (template for a real session with users; not yet used)

| Participant code | Role | Device / browser | Date | Consent ✔ | Facilitator |
|---|---|---|---|---|---|
| | | | | | |

| Scenario | Pass / Fail / Assist | Time (mm:ss) | Observation (what they did or said) | Finding ID |
|---|---|---|---|---|
| UAT-01 | | | | |
| UAT-02 | | | | |
| … | | | | |

Ease rating after the session (1 = very hard, 5 = very easy): ____ · One thing to improve: ________________

## 5. Findings log and dispositions (template; this week's findings F-01 to F-04 are in `UAT_RESULTS.md`)

Severity: **Critical** = blocks the normal path or exposes data · **Major** = workaround needed · **Minor** = cosmetic or wording.
Disposition: **Fix now** (retest before the final build) · **Defer** (goes to known limitations, with a reason) · **Reject** (with a reason, e.g. out of scope).

| Finding | Scenario | Participants | Severity | Description | Disposition | Owner | Fix commit | Retest result (date) |
|---|---|---|---|---|---|---|---|---|
| F-01 | | | | | | | | |
| F-02 | | | | | | | | |

**Retest:** for every *Fix now* finding, rerun the scenario with at least one participant (or the facilitator, if the participant is unavailable; mark it as such), plus `php artisan test` and `flutter test`. Record the date and result in the table above.

## 6. UAT summary (developer-run walkthrough, 1 December 2026)

- Participants: 0 external; developer only · Build: `dd3f9b4`
- Scenarios passed: 12 / 12 (UAT-08 through the API only) · Findings: 0 critical, 1 major, 3 minor · Fixed and retested: 1 (F-01) · Deferred: 3
- Decision: ☑ Accepted for demonstration with controlled data, on condition that a session with real students and a coordinator is held before any pilot
- This acceptance covers the prototype with demo data only. It does **not** authorize use with real student records or deployment.
