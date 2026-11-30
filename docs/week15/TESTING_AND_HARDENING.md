# Week 15 — Integration Testing and Security Hardening (IA6)

**Gate:** a hardening change is not complete until the original failing test and the relevant regression tests have been rerun and the output preserved.

## 1. How to run everything

```bash
# Backend PHPUnit suite (in-memory SQLite, no real data touched)
cd backend && php artisan test

# Flutter Web: validator, API-client state and widget tests
cd frontend && flutter test

# Regression evidence: before-fix failure -> after-fix pass -> full suite
bash scripts/week15_regression.sh
```

`week15_regression.sh` temporarily reverses `docs/week15/hardening-fixes.patch` (the four Week 15 fixes) and reruns the tests that exposed the defects (they should fail). It then restores the fixes and reruns them (they should pass), and runs the full backend and Flutter suites. Every output file is saved under `docs/week15/evidence/` with a timestamp, commit id, PHP and Flutter versions, and a JUnit XML file. **Commit before running it**, so the commit id in the evidence matches the code.

## 2. Requirements-to-test traceability matrix

Test IDs are part of each test's name, so `php artisan test --filter=sec02` runs one row.

| Req. | Requirement | Type | Automated tests (backend unless marked) | Manual / UAT |
|---|---|---|---|---|
| FR01 | Sign in returns an expiring session | Functional | `fr01_login_returns_expiring_token_and_minimal_user` · Flutter: `login keeps the token in memory with its expiry` | UAT-01 |
| FR02 | Coordinator registers and manages activities | Functional | `fr02_admin_creates_updates_lists_and_deletes_an_activity`, `fr02_student_can_list_and_view_activities`, `fr02_capacity_cannot_drop_below_existing_reservations`, `fr02_activity_with_reservations_cannot_be_deleted` | UAT-02 |
| FR03 | Student reserves an activity | Functional | `fr03_student_reserves_an_available_activity`, `fr03_full_activity_is_refused`, `fr03_duplicate_reservation_by_same_student_is_refused`, `fr03_unknown_activity_returns_404` | UAT-03 |
| FR04 | Student submits attendance and hours | Functional | `fr07_complete_normal_path_from_activity_to_completion`, `val04_hours_boundaries` | UAT-04 |
| FR05 | Coordinator verifies and approves or rejects | Functional | `fr05_pending_submission_cannot_be_submitted_twice`, `fr05_approved_submission_cannot_be_approved_again_or_rejected` | UAT-05 |
| FR06 | Correction after rejection | Functional | `fr06_rejected_submission_can_be_corrected_and_resubmitted`, `fr06_rejection_reason_is_stored_separately_from_student_description` | UAT-06 |
| FR07 | Remaining hours and completion | Functional, boundary | `fr07_complete_normal_path_from_activity_to_completion`, `fr07_only_approved_hours_count_toward_remaining_hours`, `fr07_boundary_exactly_required_hours_is_complete_and_never_negative`, `fr07_admin_can_view_a_students_progress_but_must_name_one` · Flutter: `progress summary is parsed` | UAT-07 |
| FR08 | Signed progress statement | Functional, security | `fr08_issued_statement_verifies_and_contains_no_email` | UAT-08 |
| SEC01 | Protected endpoints require a token | Authentication | `sec01_protected_endpoint_without_token_returns_401_json`, `sec01_malformed_token_returns_401` | Adverse A02–A03 |
| SEC02 | Tokens expire | Authentication | `sec02_expired_token_is_rejected`, `sec02_token_stops_working_after_configured_lifetime` · Flutter: `a 401 on an authenticated call clears the session`, `an already-expired session is not sent to the server`, widget `SEC02 expired-session notice…` | Adverse A04 |
| SEC03 | Logout revokes the token | Authentication | `sec03_logout_revokes_the_token_server_side` | UAT-01 |
| SEC04 | Role-based authorization | Authorization (forbidden) | `sec04_student_cannot_create_update_or_delete_activities`, `sec04_student_cannot_approve_or_reject_service_hours`, `sec04_student_cannot_verify_progress_statements`, `sec04_admin_cannot_submit_hours_or_reserve`, `sec04_role_sent_by_client_is_ignored` · Flutter: `a 403 forbidden response keeps the session…` | Adverse A06, A08, A14 |
| SEC05 | Object-level ownership | Authorization | `sec05_student_sees_only_their_own_reservations_and_hours`, `sec05_student_cannot_submit_hours_for_another_students_reservation`, `sec05_unknown_and_foreign_reservations_look_identical`, `sec05_student_progress_ignores_a_student_id_parameter` | Adverse A07 |
| SEC06 | HTTPS enforced | Security | `sec06_plain_http_is_refused_when_https_is_required`, `sec06_https_request_is_accepted_and_gets_hsts`, `sec06_login_over_http_is_refused_before_credentials_are_checked` | Adverse A17 |
| SEC07 | Security headers | Security | `sec07_api_responses_carry_security_headers` | Adverse A16 |
| SEC08 | CORS allow-list | Security, interoperability | `sec08_cors_allows_the_configured_flutter_origin`, `sec08_cors_does_not_allow_an_unknown_origin` | Browser console |
| SEC09 | Login throttling | Security | `sec09_repeated_failed_logins_are_throttled` | Adverse A15 |
| SEC10 | Password policy and hashing | Security | `sec10_passwords_are_stored_as_bcrypt_hashes`, `sec10_weak_password_is_rejected_at_registration` | — |
| SEC11 | Safe logging | Security | `sec11_*` (6 tests) | Secret scan |
| SEC12 | Data minimization | Security, privacy | `sec12_nested_student_records_expose_only_needed_fields`, `fr01_*` | — |
| SEC13 | Tamper and expiry detection | Security | `sec13_altered_hours_are_detected`, `sec13_altered_signature_is_detected`, `sec13_statement_signed_with_another_key_is_rejected`, `sec13_expired_statement_is_reported_as_expired`, `sec13_malformed_statement_is_rejected` | Adverse A13 |
| SEC14 | No account enumeration | Security | `sec14_wrong_password_and_unknown_email_get_the_same_generic_401` · Flutter: `wrong credentials show the server message…` | Adverse A05 |
| SEC15 | No privilege escalation at registration | Security | `sec15_registration_cannot_create_an_admin` | — |
| SEC16 | One account per email address | Security, boundary | `sec16_email_addresses_are_case_insensitive` (**D-02**) | — |
| REL01 | Retry is idempotent | Reliability | `rel01_retrying_with_the_same_request_key_does_not_duplicate`, `rel01_request_key_cannot_be_reused_by_another_student` · Flutter: `retries a 503 once with the same request key…` | — |
| REL02 | Transient failure recovered | Reliability, recovery | `rel02_transient_failure_is_recovered_on_retry` | Week 13 log |
| REL03 | Permanent failure stops and is routed | Reliability, dependency failure | `rel03_persistent_failure_stops_after_three_attempts_and_is_routed`, `rel03_attempt_header_is_bounded_to_three`, `rel03_failure_simulator_is_ignored_outside_local` · Flutter: `stops after three attempts…`, `does not retry a business-rule refusal (409)` | Week 13 log |
| REL04 | Health signal reflects the dependency | Reliability, dependency failure | `rel04_health_reports_ok_with_no_personal_data`, `rel04_health_reports_503_when_the_database_is_unavailable` | Week 16 drill |
| VAL01 | Sign-in input validated | Invalid input | `val01_login_with_invalid_input_returns_422` · widget `VAL01 empty sign-in…` | — |
| VAL02 | Activity field boundaries | Boundary | `val02_*` (5 tests: 0/1/24/25 hours, 0/1/1000/1001 capacity, 150/151 title, today/yesterday date, 2000/2001 description) | — |
| VAL03 | Reservation payload | Invalid input | `val03_invalid_reservation_payload_returns_422` | — |
| VAL04 | Hours range | Boundary | `val04_hours_boundaries` (0, −1, "abc", 0.5, 24, 24.01, 25) · Flutter: `validators_test.dart` · widget `VAL04 service-hour form…` | — |
| VAL05 | Hours precision | Boundary | `val05_hours_more_precise_than_two_decimals_are_rejected` (**D-03**) | — |
| VAL06 | Text lengths | Boundary | `val06_description_and_reason_lengths` | — |
| VAL07 | No hours before the activity date | Business rule | `val07_hours_cannot_be_submitted_before_the_activity_date` (**D-01**) | — |
| INT01 | Browser preflight works | Interoperability | `int01_cors_preflight_from_flutter_origin_succeeds` | — |
| INT02 | Errors are always JSON | Interoperability | `int02_errors_are_json_even_without_an_accept_header`, `int02_wrong_http_method_returns_json_405` | — |
| INT03 | Unknown resources are safe 404s | Interoperability | `int03_unknown_activity_returns_json_404` | — |
| INT04 | OpenAPI matches the implementation | Interoperability | `int04_*` (3 tests) | — |
| RESP01 | Responsive sign-in | UI state | Flutter widget `RESP01 … 375x812 / 768x1024 / 1440x900` | Screenshots |

## 3. Defect record

| ID | Found by | Severity | Description | Root cause | Fix | Regression test | Status |
|---|---|---|---|---|---|---|---|
| D-01 | `val07` (new boundary test) | Medium (integrity) | A student could submit hours for an activity whose date had not arrived | No date rule in `ServiceHourController::store` | Reject with 422 when `activity_date` is after today; `APP_TIMEZONE` setting added | `val07_hours_cannot_be_submitted_before_the_activity_date` | Fixed: confirm with regression evidence |
| D-02 | `sec16` (new security test) | Medium (security) | `Alice@x.test` and `alice@x.test` created two accounts, and sign-in was case-sensitive | Exact-match `unique` rule and query | Emails lowercased on register and login; case-insensitive uniqueness | `sec16_email_addresses_are_case_insensitive` | Fixed: confirm with regression evidence |
| D-03 | `val05` (new boundary test) | Low (data integrity) | `hours = 0.001` passed `gt:0` but was stored as `0.00` | Validation allowed more precision than the `decimal(5,2)` column | `decimal:0,2` rule on the server and a matching Flutter validator | `val05_hours_more_precise_than_two_decimals_are_rejected`, Flutter `validators_test` | Fixed: confirm with regression evidence |
| D-04 | `fr06` (new functional test) | Medium (integrity / privacy) | Rejecting a submission appended the reason to the **student's own description**, and repeated rejections piled up | Reason was concatenated into `description` | New nullable `rejection_reason` column (migration); description left untouched; reason cleared on resubmission; shown in Flutter | `fr06_rejection_reason_is_stored_separately_from_student_description` | Fixed: confirm with regression evidence |
| D-05 | Week 16 recovery-drill design | Medium (observability) | The health check ran `select 1`, which succeeds even when the database file cannot be read | The query touched no table | Health query reads the `migrations` table | `rel04_health_reports_503_when_the_database_is_unavailable` + recovery drill | Fixed: confirm in the Week 16 drill |
| D-07 | Week 16 Flutter observation (error state with the API stopped) | Low (information exposure / usability) | The dashboard showed raw exception text, `ClientException: Failed to fetch, uri=http://127.0.0.1:8000/api/activities`, exposing the internal API address | Non-API exceptions were shown with `toString()` | `friendlyError()` shows a plain message; API messages are unchanged | Flutter `D-07 network failures show a friendly message without internal URLs` | Fixed and retested (Week 16, Figure 4) |
| D-06 | Baseline run of the original suite | Low (test) | `tests/Feature/ExampleTest` requested `/`, which needs built Vite assets, so the suite failed on a clean checkout | Default Laravel example test | Test now checks the `/up` health route | `the_application_health_route_responds` | Fixed |

Severity: **High** = security breach or data loss; **Medium** = wrong or unfair records, or misuse possible; **Low** = cosmetic or limited impact.

## 4. Hardening summary (at least three justified improvements)

| # | Improvement | Weakness addressed | Justification | Verified by |
|---|---|---|---|---|
| H1 | Expiring, revocable tokens + Flutter session-expiry handling | Tokens never expired | A leaked token was valid forever | SEC02, SEC03 |
| H2 | Login throttling | Unlimited password guessing | Cheapest effective defence against brute force | SEC09 |
| H3 | Route-level `role:` middleware on top of the controller checks | A route added without a check would be open | Defence in depth; the authorization rule is visible in `routes/api.php` | SEC04 |
| H4 | HTTPS enforcement + security headers + CORS allow-list | `allowed_origins: *`, plain HTTP | Protects credentials in transit and limits which origins can call the API | SEC06–SEC08 |
| H5 | Log redaction and data minimization | Tokens/passwords could reach logs; full user models returned | Logs and screenshots are submitted as evidence | SEC11, SEC12 |
| H6 | Fixes D-01 to D-04 | Business-rule and integrity defects found by new tests | Each changes a record that decides whether a student completes the requirement | Regression evidence |
| H7 | Health check reads a real table (D-05) | Outage not visible to monitoring | Monitoring that says "ok" during an outage is worse than none | REL04 + drill |

## 5. Week 15 deliverable checklist

- [ ] Traceability matrix (§2)
- [ ] Backend test output: `docs/week15/evidence/*-3-backend-full-suite.txt` and JUnit XML
- [ ] Flutter test output: `docs/week15/evidence/*-4-flutter-tests.txt`
- [ ] Normal, invalid, boundary, unauthorized, forbidden, dependency-failure and recovery results (shown in the test output, grouped by ID)
- [ ] Hardening improvements (§4)
- [ ] Regression evidence: `*-1-before-fix-defect-tests.txt` (4 failures) and `*-2-after-fix-defect-tests.txt` (4 passes)
- [ ] Defect record (§3)
- [ ] Individual contribution note
