<?php

/**
 * Week 14 adverse-test record.
 *
 * Runs altered / expired / invalid / unauthorized requests against the
 * RUNNING API and writes the actual results to
 * docs/week14/evidence/adverse-tests-<timestamp>.md
 *
 * Prerequisites:
 *   1. API running (e.g. php artisan serve on http://127.0.0.1:8000)
 *   2. Demo data: DEMO_PASSWORD=... php artisan db:seed --class=DemoSeeder
 *
 * Usage (from the repository root):
 *   php scripts/week14_adverse_tests.php http://127.0.0.1:8000/api [http-url-when-SECURITY_REQUIRE_HTTPS=true]
 *
 * The optional second URL is the plain-HTTP address, used to show that
 * HTTP is refused when SECURITY_REQUIRE_HTTPS=true.
 * Tokens and signed statements are never written to the evidence file.
 */

require __DIR__.'/lib/http.php';

$base = rtrim($argv[1] ?? 'http://127.0.0.1:8000/api', '/');
$httpBase = isset($argv[2]) ? rtrim($argv[2], '/') : null;
$root = dirname(__DIR__);
$password = prompt_secret('Demo password (DEMO_PASSWORD): ');

$rows = [];
$record = function (string $id, string $case, int $expected, array $response, string $note = '') use (&$rows) {
    $pass = $response['status'] === $expected;
    $rows[] = [
        $id,
        $case,
        $expected,
        $response['status'] ?: 'no response: '.$response['error'],
        $pass ? 'PASS' : 'FAIL',
        redact($response['json']['message'] ?? $response['json']['result'] ?? ''),
        $note,
    ];
    printf("%-6s %-60s expected %d got %s  %s\n", $id, $case, $expected, $response['status'], $pass ? 'PASS' : 'FAIL');
};

$health = api_request('GET', "$base/health");
if ($health['status'] === 0) {
    fwrite(STDERR, "Cannot reach $base/health: {$health['error']}\n");
    exit(1);
}

// --- Sessions -----------------------------------------------------------
$studentLogin = api_request('POST', "$base/login", null, ['email' => 'student1@demo.test', 'password' => $password]);
$record('A01', 'Valid student login returns an expiring token', 200, $studentLogin,
    'expires_at present: '.(isset($studentLogin['json']['expires_at']) ? 'yes' : 'no'));
$studentToken = $studentLogin['json']['token'] ?? '';

$adminLogin = api_request('POST', "$base/login", null, ['email' => 'coordinator@demo.test', 'password' => $password]);
$adminToken = $adminLogin['json']['token'] ?? '';

if ($studentToken === '' || $adminToken === '') {
    fwrite(STDERR, "Demo logins failed. Seed demo data and check DEMO_PASSWORD.\n");
    exit(1);
}

$record('A02', 'Protected call with no token', 401, api_request('GET', "$base/user"));

$altered = substr($studentToken, 0, -1).(substr($studentToken, -1) === 'a' ? 'b' : 'a');
$record('A03', 'Protected call with an ALTERED token (last character changed)', 401, api_request('GET', "$base/user", $altered));

$expired = trim((string) shell_exec('php '.escapeshellarg("$root/backend/artisan").' security:expired-demo-token student1@demo.test 2>/dev/null'));
$record('A04', 'Protected call with an EXPIRED token', 401,
    $expired === '' ? ['status' => 0, 'error' => 'could not issue expired token (APP_ENV must be local)', 'json' => null] : api_request('GET', "$base/user", $expired));

$record('A05', 'Wrong password (generic message, no account enumeration)', 401,
    api_request('POST', "$base/login", null, ['email' => 'student1@demo.test', 'password' => 'definitely-wrong']));

// --- Authorization ------------------------------------------------------
$record('A06', 'Student tries an admin action (create activity)', 403,
    api_request('POST', "$base/activities", $studentToken, ['title' => 'Unauthorized', 'category' => 'x', 'location' => 'x',
        'activity_date' => date('Y-m-d'), 'estimated_hours' => 1, 'capacity' => 1]));

$hours = api_request('GET', "$base/service-hours", $adminToken)['json']['data'] ?? [];
$foreignReservation = null;
foreach ($hours as $h) {
    if (($h['reservation']['student']['email'] ?? '') !== 'student1@demo.test') {
        $foreignReservation = $h['reservation_id'];
        break;
    }
}
$record('A07', "Student submits hours for ANOTHER student's reservation", 404,
    api_request('POST', "$base/service-hours", $studentToken, ['reservation_id' => $foreignReservation ?? 999999, 'hours' => 2, 'description' => 'Not mine']));

$record('A08', 'Student tries to approve hours', 403,
    api_request('PATCH', "$base/service-hours/".($hours[0]['id'] ?? 1).'/approve', $studentToken));

// --- Invalid input ------------------------------------------------------
$record('A09', 'Invalid hours (0.001 and description missing)', 422,
    api_request('POST', "$base/service-hours", $studentToken, ['reservation_id' => 1, 'hours' => 0.001]));

$record('A10', 'Invalid reservation (request_key not a UUID)', 422,
    api_request('POST', "$base/reservations", $studentToken, ['activity_id' => 1, 'request_key' => 'abc']));

// --- Message authentication (signed progress statement) -----------------
$issued = api_request('GET', "$base/progress/certificate", $studentToken);
$certificate = $issued['json']['data']['certificate'] ?? '';
$record('A11', 'Student obtains a signed progress statement', 200, $issued);

$record('A12', 'Coordinator verifies the UNALTERED statement', 200,
    api_request('POST', "$base/progress/certificate/verify", $adminToken, ['certificate' => $certificate]));

[$payloadPart, $signaturePart] = array_pad(explode('.', $certificate, 2), 2, '');
$payload = json_decode((string) base64_decode(strtr($payloadPart, '-_', '+/')), true) ?: [];
$payload['approved_hours'] = 400;
$payload['completed'] = true;
ksort($payload);
$forged = rtrim(strtr(base64_encode(json_encode($payload, JSON_UNESCAPED_SLASHES)), '+/', '-_'), '=').'.'.$signaturePart;
$record('A13', 'Coordinator verifies a statement with ALTERED hours (400)', 422,
    api_request('POST', "$base/progress/certificate/verify", $adminToken, ['certificate' => $forged]), 'expected result: tampered');

$record('A14', 'Student tries to verify statements (admin only)', 403,
    api_request('POST', "$base/progress/certificate/verify", $studentToken, ['certificate' => $certificate]));

// --- Brute force --------------------------------------------------------
$last = null;
for ($i = 0; $i < 6; $i++) {
    $last = api_request('POST', "$base/login", null, ['email' => 'nobody@demo.test', 'password' => 'guess'.$i]);
}
$record('A15', '6 rapid failed logins for one account', 429, $last);

// --- Transport / headers -----------------------------------------------
$headers = $health['headers'];
$rows[] = ['A16', 'Security headers on API response', '-', '-',
    (($headers['x-content-type-options'] ?? '') === 'nosniff' && ($headers['x-frame-options'] ?? '') === 'DENY') ? 'PASS' : 'FAIL',
    'HSTS: '.($headers['strict-transport-security'] ?? 'absent (expected only over HTTPS)'), ''];

if ($httpBase) {
    $record('A17', 'Plain HTTP call when SECURITY_REQUIRE_HTTPS=true', 403, api_request('GET', "$httpBase/health"),
        'Only meaningful if the server runs with SECURITY_REQUIRE_HTTPS=true');
}

// --- Write evidence -----------------------------------------------------
$stamp = date('Ymd-His');
$dir = "$root/docs/week14/evidence";
@mkdir($dir, 0777, true);
$file = "$dir/adverse-tests-$stamp.md";

$passed = count(array_filter($rows, fn ($r) => $r[4] === 'PASS'));
$out = "# Week 14 adverse-test record\n\n";
$out .= "- Run at: ".date('c')."\n";
$out .= "- API base: `$base`\n";
$out .= "- Build: git ".git_commit($root).", API version `".($health['json']['version'] ?? '?')."`, environment `".($health['json']['environment'] ?? '?')."`\n";
$out .= "- Data: controlled DemoSeeder accounts only. Tokens and statements are redacted.\n";
$out .= "- Result: **$passed / ".count($rows)." as expected**\n\n";
$out .= "| ID | Case | Expected | Actual | Result | Server message | Note |\n|---|---|---|---|---|---|---|\n";
foreach ($rows as $r) {
    $out .= '| '.implode(' | ', array_map('md_cell', $r))." |\n";
}
$out .= "\nGenerated by `scripts/week14_adverse_tests.php`. Do not edit results by hand.\n";

file_put_contents($file, $out);
echo "\nEvidence written to $file\n";
exit($passed === count($rows) ? 0 : 2);
