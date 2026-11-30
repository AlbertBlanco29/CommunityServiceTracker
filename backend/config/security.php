<?php

/*
|--------------------------------------------------------------------------
| Week 14 security configuration
|--------------------------------------------------------------------------
|
| Every value comes from the environment so that no secret or
| environment-specific setting is hard-coded. See .env.example.
|
*/

$csv = static fn (?string $value): array => array_values(array_filter(
    array_map('trim', explode(',', (string) $value))
));

return [

    // Reject plain-HTTP API calls. Defaults to ON in production.
    // Locally, serve the API over HTTPS with `herd secure` (see README)
    // and set SECURITY_REQUIRE_HTTPS=true to rehearse the production rule.
    'require_https' => (bool) env(
        'SECURITY_REQUIRE_HTTPS',
        env('APP_ENV') === 'production'
    ),

    // Strict-Transport-Security max-age (seconds); only sent over HTTPS.
    'hsts_max_age' => (int) env('SECURITY_HSTS_MAX_AGE', 31536000),

    // Comma-separated proxy IPs allowed to set X-Forwarded-Proto
    // (needed when TLS is terminated by a reverse proxy).
    'trusted_proxies' => $csv(env('TRUSTED_PROXIES', '')),

    // Failed-login limiter: attempts per minute per email + IP.
    'login_max_attempts' => (int) env('LOGIN_MAX_ATTEMPTS', 5),

    // Authenticated API limiter: requests per minute per user.
    'api_rate_limit_per_minute' => (int) env('API_RATE_LIMIT_PER_MINUTE', 300),

    // Lifetime of a signed progress statement (days).
    'certificate_ttl_days' => (int) env('CERTIFICATE_TTL_DAYS', 30),

];
