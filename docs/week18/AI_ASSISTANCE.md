# Acknowledgement of AI assistance and external sources

The course guide requires acknowledging permitted AI assistance, third-party code, libraries and documentation. **Edit this statement so it is accurate for your team before submitting.**

## AI assistance

An AI assistant (Claude, by Anthropic) was used during Weeks 14–17 (session on 29 November 2026) to draft:

- Week 14 security changes: token expiry, login throttling, role middleware, HTTPS enforcement and security headers, CORS restriction, log redaction, data minimization, the HMAC-signed progress statement, and the Flutter session-expiry handling.
- The backend PHPUnit tests and Flutter tests, and the fixes for defects D-01 to D-06.
- The OpenAPI file, the evidence scripts (`scripts/`), the demo seeder, and the documentation drafts in `docs/` (security design, ADRs, test plan, performance plan, UAT plan, architecture, limitations, maintenance plan, demo script, defense notes).

**What the team did and is responsible for:** reviewed every change, ran all tests and evidence scripts on our own machine, captured all screenshots and results, ran the UAT sessions, and made the final decisions. All results in `docs/**/evidence/` come from our own runs. None were produced or edited by the AI.

*(Add: which parts each member reviewed or rewrote, and anything you changed or rejected.)*

## Libraries and frameworks

Laravel 12, Laravel Sanctum 4, PHPUnit 11, Monolog 3, Symfony components (via Laravel); Flutter / Dart SDK, `package:http`, `package:uuid`, `flutter_test`. Licences: MIT / BSD (see `composer.lock`, `pubspec.lock`).

## Documentation consulted

- Laravel documentation: authentication (Sanctum), rate limiting, validation, logging, middleware.
- Flutter documentation: testing, web builds, `--dart-define`.
- OWASP Cheat Sheet Series: password storage, session management, logging, REST security.
- OpenAPI Specification 3.0.3.
