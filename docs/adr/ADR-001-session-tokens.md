# ADR-001: Expiring Sanctum bearer tokens for the Flutter Web session

- **Status:** Accepted (Week 14)
- **Context:** Flutter Web calls a separate Laravel API. Before Week 14, tokens never expired (`sanctum.expiration = null`), so a leaked token worked forever. The UI must also behave clearly when a session ends.
- **Decision:** Keep Laravel Sanctum personal-access tokens, sent as `Authorization: Bearer`. Each token expires after `SANCTUM_TOKEN_EXPIRATION` (default 120 minutes) and is returned with `expires_at`. Flutter keeps the token **in memory only**. On a `401` it clears the session and shows "session expired" on the sign-in page. Logout deletes the token on the server.
- **Alternatives:**
  - *Sanctum SPA cookie sessions:* gives HttpOnly cookies (better against XSS), but needs the API and the web app on the same top-level domain, CSRF handling, and `supports_credentials`. Too much setup for local development on different ports. Revisit at deployment.
  - *JWT (e.g. tymon/jwt-auth):* stateless, but revoking a token needs a deny-list. It adds a signing key to manage and a dependency outside the course's approved stack.
  - *Long-lived tokens in localStorage:* rejected. They survive browser restarts and any script on the page can read them.
- **Consequences:** Students sign in again after 2 hours or after closing the tab (a usability cost; see the UAT feedback). Tokens are revocable. Expired tokens pile up in the table until that user's next sign-in. A scheduled `sanctum:prune-expired` job would clean them up (see the maintenance plan).
- **Evidence:** tests `sec01_*`, `sec02_*`, `sec03_*` and Flutter `api_service_test.dart`; adverse tests A02–A04.
- **Review condition:** At deployment, or if UAT shows the 2-hour expiry disrupts coordinators reviewing long queues.
