# ADR-002: HMAC-signed progress statements

- **Status:** Accepted (Week 14)
- **Context:** Students may need to show a coordinator or adviser how many approved hours they have. A screenshot or a typed PDF is easy to alter. The protection objective is **integrity and authenticity**, not secrecy: the student already knows their own hours.
- **Decision:** `GET /api/progress/certificate` returns `base64url(canonical JSON payload) . base64url(HMAC-SHA256)`. The payload holds the student's id, name, approved and required hours, the completion flag, and issue/expiry times. It holds no email. The key is `HMAC-SHA256("csht-progress-v1", APP_KEY)`: a separate derived key, so `APP_KEY` is never used raw for a second purpose. Verification (`POST /progress/certificate/verify`, admin only) checks the MAC with `hash_equals` before reading any content, then checks expiry.
- **Alternatives:**
  - *Encrypt the payload (AES):* hides the numbers but does not by itself detect a change. Rejected because confidentiality is not the objective.
  - *Digital signature (Ed25519/RSA):* lets third parties verify offline with a public key. Today one server both signs and verifies, so a key pair adds key generation, storage and rotation work with no benefit.
  - *Store issued statements in the DB and give out a lookup code:* also valid. It adds a table and needs the API to be up for verification either way. HMAC needs no storage.
- **Consequences:** Rotating `APP_KEY` invalidates every outstanding statement (holders request a new one). Anyone who obtains `APP_KEY` can forge statements. A statement shows the hours at issue time. It is not live, so the expiry (30 days) limits how stale it can be.
- **Evidence:** tests `fr08_*`, `sec13_*` (altered hours, altered signature, other key, expired, malformed); adverse tests A11–A14.
- **Review condition:** If partner organisations must verify without access to our API, switch to Ed25519 signatures and publish the public key.
