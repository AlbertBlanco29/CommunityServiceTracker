# ADR-003: HTTPS everywhere, refusing (not redirecting) plain-HTTP API calls

- **Status:** Accepted (Week 14)
- **Context:** Passwords and bearer tokens cross the network on every request. The Week 13 setup used `http://127.0.0.1:8000`.
- **Decision:** Serve the API over HTTPS locally with Laravel Herd (`herd secure backend` gives `https://backend.test` with a locally trusted certificate). The `RequireHttps` middleware returns `403 https_required` for plain-HTTP API calls when `SECURITY_REQUIRE_HTTPS=true` (the default in production). `SecurityHeaders` adds HSTS over HTTPS plus `nosniff`, `DENY` framing and `no-store` caching. `TRUSTED_PROXIES` lets a TLS-terminating proxy be recognised.
- **Alternatives:**
  - *Redirect HTTP to HTTPS:* fine for web pages, but for an API the credentials or token have already been sent in clear text by the time the redirect comes back.
  - *Self-signed certificate with `artisan serve`:* teaches users to click through warnings. Rejected.
- **Consequences:** Developers need Herd, or another local TLS proxy, to test with HTTPS. `SECURITY_REQUIRE_HTTPS` stays `false` by default locally so `php artisan serve` still works. It must be `true` in any shared environment.
- **Evidence:** tests `sec06_*`, `sec07_*`; adverse tests A16–A17; browser DevTools screenshot of `https://` requests.
- **Review condition:** At deployment: replace the Herd certificate with a CA-issued one and confirm HSTS on the real domain.
