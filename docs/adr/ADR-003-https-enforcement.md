# ADR-003: HTTPS everywhere outside the developer laptop; refuse (not redirect) plain-HTTP API calls

- **Status:** Accepted (Week 14)
- **Context:** Passwords and bearer tokens cross the network on every request. Local development runs `php artisan serve` on `http://127.0.0.1:8000`, which cannot serve TLS. Traffic on the loopback interface never leaves the machine.
- **Decision:** The `RequireHttps` middleware returns `403 https_required` for any plain-HTTP API call when `SECURITY_REQUIRE_HTTPS=true` (the default when `APP_ENV=production`). `SecurityHeaders` sends HSTS on HTTPS responses, plus `nosniff`, `DENY` framing and `no-store` caching on all of them. Any shared or deployed environment must terminate TLS with a CA-issued certificate at the web server (nginx/Apache + php-fpm) or a reverse proxy (`TRUSTED_PROXIES`). Locally, `SECURITY_REQUIRE_HTTPS=false` keeps `artisan serve` usable, and the enforcement is verified by automated tests.
- **Alternatives:**
  - *Redirect HTTP to HTTPS:* fine for web pages, but for an API the credentials or token have already been sent in clear text by the time the redirect comes back.
  - *Self-signed certificate locally:* teaches users to click through browser warnings. Rejected.
  - *Local TLS proxy (Herd, Caddy, mkcert):* possible, but not installed on the team machine; not required to prove the control.
- **Consequences:** Local evidence runs over HTTP, so HSTS appears only in the automated tests (`sec06_https_request_is_accepted_and_gets_hsts`), not in the local adverse-test run. Deployment must set `SECURITY_REQUIRE_HTTPS=true` and use a real certificate.
- **Evidence:** tests `sec06_*` (HTTP refused, HTTPS accepted with HSTS, login over HTTP refused before credentials are checked) and `sec07_*`; adverse test A16.
- **Review condition:** At deployment: confirm HTTPS-only access and HSTS on the real domain.
