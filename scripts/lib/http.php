<?php

date_default_timezone_set(getenv('TZ') ?: 'Asia/Manila');

/**
 * Small HTTP + evidence helpers shared by the evidence scripts.
 * Uses only PHP's bundled curl and json extensions.
 */

function api_request(string $method, string $url, ?string $token = null, ?array $body = null, array $headers = []): array
{
    $ch = curl_init($url);
    $sendHeaders = array_merge(['Accept: application/json'], $headers);

    if ($token !== null) {
        $sendHeaders[] = 'Authorization: Bearer '.$token;
    }

    if ($body !== null) {
        $sendHeaders[] = 'Content-Type: application/json';
        curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($body));
    }

    curl_setopt_array($ch, [
        CURLOPT_CUSTOMREQUEST => $method,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HTTPHEADER => $sendHeaders,
        CURLOPT_HEADER => true,
        CURLOPT_TIMEOUT => 20,
        CURLOPT_SSL_VERIFYPEER => getenv('INSECURE') !== '1',
        CURLOPT_SSL_VERIFYHOST => getenv('INSECURE') === '1' ? 0 : 2,
    ]);

    $started = microtime(true);
    $raw = curl_exec($ch);
    $elapsedMs = (microtime(true) - $started) * 1000;

    if ($raw === false) {
        $error = curl_error($ch);
        curl_close($ch);

        return ['status' => 0, 'headers' => [], 'json' => null, 'body' => '', 'error' => $error, 'ms' => $elapsedMs];
    }

    $headerSize = curl_getinfo($ch, CURLINFO_HEADER_SIZE);
    $status = curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
    curl_close($ch);

    $headerLines = preg_split('/\r?\n/', trim(substr($raw, 0, $headerSize)));
    $parsedHeaders = [];
    foreach ($headerLines as $line) {
        if (str_contains($line, ':')) {
            [$k, $v] = explode(':', $line, 2);
            $parsedHeaders[strtolower(trim($k))] = trim($v);
        }
    }

    $bodyText = substr($raw, $headerSize);

    return [
        'status' => $status,
        'headers' => $parsedHeaders,
        'json' => json_decode($bodyText, true),
        'body' => $bodyText,
        'error' => null,
        'ms' => $elapsedMs,
    ];
}

/** Removes tokens and statements from anything written to evidence. */
function redact(mixed $value): mixed
{
    if (is_array($value)) {
        foreach ($value as $k => $v) {
            $value[$k] = in_array(strtolower((string) $k), ['token', 'certificate', 'password', 'authorization'], true)
                ? '[REDACTED]'
                : redact($v);
        }

        return $value;
    }

    if (is_string($value)) {
        $value = preg_replace('/\b\d+\|[A-Za-z0-9]{20,}\b/', '[REDACTED]', $value);
        $value = preg_replace('/[A-Za-z0-9_-]{40,}\.[A-Za-z0-9_-]{20,}/', '[REDACTED-STATEMENT]', $value);
    }

    return $value;
}

function git_commit(string $repoRoot): string
{
    $commit = trim((string) @shell_exec('git -C '.escapeshellarg($repoRoot).' rev-parse --short HEAD 2>/dev/null'));
    $dirty = trim((string) @shell_exec('git -C '.escapeshellarg($repoRoot).' status --porcelain 2>/dev/null')) !== '';

    return $commit === '' ? 'not-a-git-checkout' : $commit.($dirty ? ' (uncommitted changes present)' : '');
}

function prompt_secret(string $label): string
{
    $fromEnv = getenv('DEMO_PASSWORD');
    if ($fromEnv !== false && $fromEnv !== '') {
        return $fromEnv;
    }

    fwrite(STDOUT, $label);
    @shell_exec('stty -echo 2>/dev/null');
    $value = trim((string) fgets(STDIN));
    @shell_exec('stty echo 2>/dev/null');
    fwrite(STDOUT, PHP_EOL);

    return $value;
}

function md_cell(mixed $value): string
{
    $text = is_string($value) ? $value : json_encode($value, JSON_UNESCAPED_SLASHES);

    return str_replace(['|', "\n"], ['\\|', ' '], (string) $text);
}
