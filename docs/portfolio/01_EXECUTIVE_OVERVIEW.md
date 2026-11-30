# 01 Executive overview and bounded problem statement

**Project 20: Community Service Hours Tracker** · Flutter Web + Laravel 12 API · First Semester AY 2026–2027

## Problem

Students must complete a required number of community-service hours. Records kept on paper or in chat groups are easy to lose, hard to verify, and hard to total. Students cannot easily see how many hours they still need, and coordinators cannot easily see which submissions are waiting for verification.

## Intended users

| User | Need |
|---|---|
| Student | Find activities, reserve a slot, submit attended hours, see remaining hours, correct rejected submissions |
| Coordinator (`admin` role) | Register activities, verify and approve or reject submissions with a reason, check a student's progress and the authenticity of a progress statement |
| Partner supervisor, adviser | Planned roles (see limitations). The coordinator verifies on their behalf in this prototype |

## Bounded workflow (what the prototype does)

Activity registration → reservation (bounded retry, max 3 attempts, idempotent) → attendance hours submission → coordinator verification → approval, or rejection with a reason → correction and resubmission → completion when approved hours reach the requirement (`REQUIRED_SERVICE_HOURS`, default 40).

**Out of scope:** file or photo evidence upload, notifications, password reset, production hosting, real student records.

## What was demonstrated

- One complete normal path with controlled demo data (`DemoSeeder`).
- Invalid, unauthorized, forbidden, unavailable-service and recovery paths, backed by automated tests and the evidence scripts.
- Security: expiring revocable sessions, HTTPS enforcement, role and ownership checks, rate limiting, log redaction, data minimization, HMAC-signed progress statements.
- Reliability: idempotent bounded retry, routed permanent failures, a health signal, a rehearsed rollback and recovery.

## Status and recommendation

A working local prototype. Recommended only as a **candidate for a supervised pilot with controlled data**, under the conditions in `docs/week16/PERFORMANCE_AND_DEPLOYMENT.md` §8. It has not been deployed and is not approved for real student records (`docs/week17/KNOWN_LIMITATIONS.md`).
