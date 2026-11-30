<?php

/**
 * Week 16 controlled load test (no extra tools needed: PHP + curl).
 *
 * Usage (from the repository root, API running, DemoSeeder data loaded):
 *   php scripts/week16_loadtest.php ordinary http://127.0.0.1:8000/api [label]
 *   php scripts/week16_loadtest.php peak     http://127.0.0.1:8000/api [label]
 *   php scripts/week16_loadtest.php smoke    http://127.0.0.1:8000/api [label]
 *
 * "label" names the environment in the report, e.g. artisan-serve or artisan-serve-4-workers.
 *
 * Writes to docs/week16/evidence/:
 *   load-<profile>-<label>-<stamp>.md     summary table (paste into report)
 *   load-<profile>-<label>-<stamp>.json   all computed figures
 *   load-<profile>-<label>-<stamp>-requests.csv   one row per request
 *   load-<profile>-<label>-<stamp>-resources.csv  CPU / memory samples of
 *                                                 php, php-fpm and nginx
 *
 * IMPORTANT: results describe THIS machine, THIS data and THIS duration.
 * They are not evidence of production capacity.
 */

require __DIR__.'/lib/http.php';

$profiles = [
    // Normal school day: a handful of students checking activities/progress.
    'ordinary' => ['users' => 5, 'think_ms' => 2000, 'duration_s' => 120],
    // Deadline day: many students refreshing progress at the same time.
    'peak' => ['users' => 25, 'think_ms' => 500, 'duration_s' => 120],
    // Quick check that the script and server work (not for the report).
    'smoke' => ['users' => 2, 'think_ms' => 500, 'duration_s' => 10],
];

// Read-only request mix (weights add up to 100). Writes are excluded so a
// run does not change the controlled data used for UAT and the demo.
$mix = [
    ['GET', '/activities', 40],
    ['GET', '/progress', 25],
    ['GET', '/service-hours', 20],
    ['GET', '/reservations', 10],
    ['GET', '/health', 5],
];

$profileName = $argv[1] ?? 'smoke';
$base = rtrim($argv[2] ?? 'http://127.0.0.1:8000/api', '/');
$label = preg_replace('/[^a-z0-9_-]/i', '-', $argv[3] ?? 'local');

if (! isset($profiles[$profileName])) {
    fwrite(STDERR, "Profile must be one of: ".implode(', ', array_keys($profiles))."\n");
    exit(1);
}

$profile = $profiles[$profileName];
if (getenv('DURATION')) {
    $profile['duration_s'] = (int) getenv('DURATION');
}

$root = dirname(__DIR__);
$password = prompt_secret('Demo password (DEMO_PASSWORD): ');

// ---- Sign in the 10 demo students once (tokens shared across virtual users)
$tokens = [];
for ($i = 1; $i <= 10; $i++) {
    $r = api_request('POST', "$base/login", null, ['email' => "student{$i}@demo.test", 'password' => $password]);
    if ($r['status'] === 200) {
        $tokens[] = $r['json']['token'];
    }
}

if ($tokens === []) {
    fwrite(STDERR, "No demo student could sign in. Seed demo data and check DEMO_PASSWORD.\n");
    exit(1);
}

$health = api_request('GET', "$base/health");

printf("Profile %s: %d virtual users, think %d ms, %d s, %d signed-in accounts, target %s\n",
    $profileName, $profile['users'], $profile['think_ms'], $profile['duration_s'], count($tokens), $base);

// ---- Helpers
$pick = function () use ($mix): array {
    $roll = random_int(1, 100);
    foreach ($mix as [$method, $path, $weight]) {
        if (($roll -= $weight) <= 0) {
            return [$method, $path];
        }
    }

    return [$mix[0][0], $mix[0][1]];
};

$makeHandle = function (string $method, string $url, string $token) {
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_CUSTOMREQUEST => $method,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HTTPHEADER => ['Accept: application/json', 'Authorization: Bearer '.$token],
        CURLOPT_TIMEOUT => 30,
        CURLOPT_SSL_VERIFYPEER => getenv('INSECURE') !== '1',
        CURLOPT_SSL_VERIFYHOST => getenv('INSECURE') === '1' ? 0 : 2,
    ]);

    return $ch;
};

$sampleResources = function () {
    $out = (string) @shell_exec('ps -axo pid=,%cpu=,rss=,comm= 2>/dev/null');
    $cpu = 0.0;
    $rssKb = 0;
    $procs = 0;
    foreach (preg_split('/\n/', trim($out)) as $line) {
        if (preg_match('/^\s*(\d+)\s+([\d.]+)\s+(\d+)\s+(.+)$/', $line, $m)
            && preg_match('/(php-fpm|php|nginx)/i', basename($m[4]))
            && (int) $m[1] !== getmypid()) {
            $cpu += (float) $m[2];
            $rssKb += (int) $m[3];
            $procs++;
        }
    }

    return [round($cpu, 1), round($rssKb / 1024, 1), $procs];
};

// ---- Run
$multi = curl_multi_init();
$vus = array_fill(0, $profile['users'], ['next' => 0.0, 'busy' => false]);
$inflight = [];
$results = [];
$resources = [];
$start = microtime(true);
$end = $start + $profile['duration_s'];
$nextSample = $start;

while (true) {
    $now = microtime(true);

    if ($now >= $nextSample) {
        [$cpu, $mem, $procs] = $sampleResources();
        $resources[] = [round($now - $start, 1), $cpu, $mem, $procs];
        $nextSample = $now + 2;
    }

    if ($now < $end) {
        foreach ($vus as $id => $vu) {
            if (! $vu['busy'] && $now >= $vu['next']) {
                [$method, $path] = $pick();
                $ch = $makeHandle($method, $base.$path, $tokens[$id % count($tokens)]);
                curl_multi_add_handle($multi, $ch);
                $inflight[(int) $ch] = ['vu' => $id, 'method' => $method, 'path' => $path, 'started' => $now, 'ch' => $ch];
                $vus[$id]['busy'] = true;
            }
        }
    } elseif ($inflight === []) {
        break;
    }

    curl_multi_exec($multi, $running);
    curl_multi_select($multi, 0.02);

    while ($info = curl_multi_info_read($multi)) {
        $ch = $info['handle'];
        $meta = $inflight[(int) $ch];
        $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        $ms = curl_getinfo($ch, CURLINFO_TOTAL_TIME) * 1000;
        $results[] = [
            round($meta['started'] - $start, 3),
            $meta['method'].' '.$meta['path'],
            $status,
            round($ms, 1),
            $info['result'] === CURLE_OK ? '' : curl_strerror($info['result']),
        ];
        curl_multi_remove_handle($multi, $ch);
        curl_close($ch);
        unset($inflight[(int) $ch]);
        $vus[$meta['vu']]['busy'] = false;
        $vus[$meta['vu']]['next'] = microtime(true) + $profile['think_ms'] / 1000 * (0.5 + random_int(0, 100) / 100);
    }
}
curl_multi_close($multi);
$elapsed = microtime(true) - $start;

// ---- Analyse
$percentile = function (array $values, float $p): float {
    if ($values === []) {
        return 0.0;
    }
    sort($values);
    $index = (int) ceil($p / 100 * count($values)) - 1;

    return round($values[max(0, min($index, count($values) - 1))], 1);
};

$summarise = function (array $rows) use ($percentile, $elapsed): array {
    $latencies = array_column($rows, 3);
    $statuses = array_count_values(array_map('strval', array_column($rows, 2)));
    $ok = count(array_filter($rows, fn ($r) => $r[2] >= 200 && $r[2] < 300));
    ksort($statuses);

    return [
        'requests' => count($rows),
        'successful' => $ok,
        'error_rate_percent' => count($rows) ? round((count($rows) - $ok) / count($rows) * 100, 2) : 0,
        'throughput_rps' => round(count($rows) / max($elapsed, 0.001), 2),
        'p50_ms' => $percentile($latencies, 50),
        'p90_ms' => $percentile($latencies, 90),
        'p95_ms' => $percentile($latencies, 95),
        'p99_ms' => $percentile($latencies, 99),
        'max_ms' => $latencies ? round(max($latencies), 1) : 0,
        'statuses' => $statuses,
    ];
};

$overall = $summarise($results);
$byEndpoint = [];
foreach (array_unique(array_column($results, 1)) as $endpoint) {
    $byEndpoint[$endpoint] = $summarise(array_values(array_filter($results, fn ($r) => $r[1] === $endpoint)));
}
ksort($byEndpoint);

$cpuValues = array_column($resources, 1);
$memValues = array_column($resources, 2);
$resourceSummary = [
    'samples' => count($resources),
    'server_cpu_percent_avg' => $cpuValues ? round(array_sum($cpuValues) / count($cpuValues), 1) : null,
    'server_cpu_percent_max' => $cpuValues ? max($cpuValues) : null,
    'server_memory_mb_max' => $memValues ? max($memValues) : null,
    'note' => 'Sum over php / php-fpm / nginx processes on this machine (includes this load generator only if it is named differently). 100% = one CPU core.',
];

// ---- Write evidence
$stamp = date('Ymd-His');
$dir = "$root/docs/week16/evidence";
@mkdir($dir, 0777, true);
$prefix = "$dir/load-$profileName-$label-$stamp";

$meta = [
    'profile' => $profileName,
    'environment_label' => $label,
    'target' => $base,
    'virtual_users' => $profile['users'],
    'think_time_ms' => $profile['think_ms'],
    'planned_duration_s' => $profile['duration_s'],
    'actual_duration_s' => round($elapsed, 1),
    'signed_in_accounts' => count($tokens),
    'request_mix' => array_map(fn ($m) => "$m[0] $m[1] ($m[2]%)", $mix),
    'build' => git_commit($root),
    'api_version' => $health['json']['version'] ?? null,
    'api_environment' => $health['json']['environment'] ?? null,
    'client_machine' => php_uname('s').' '.php_uname('m'),
    'php' => PHP_VERSION,
    'run_at' => date('c'),
];

file_put_contents("$prefix.json", json_encode(['meta' => $meta, 'overall' => $overall, 'by_endpoint' => $byEndpoint, 'resources' => $resourceSummary], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));

$csv = fopen("$prefix-requests.csv", 'w');
fputcsv($csv, ['t_offset_s', 'endpoint', 'status', 'latency_ms', 'transport_error']);
foreach ($results as $row) {
    fputcsv($csv, $row);
}
fclose($csv);

$csv = fopen("$prefix-resources.csv", 'w');
fputcsv($csv, ['t_offset_s', 'server_cpu_percent', 'server_memory_mb', 'server_processes']);
foreach ($resources as $row) {
    fputcsv($csv, $row);
}
fclose($csv);

$md = "# Load test: $profileName on $label\n\n";
foreach ($meta as $k => $v) {
    $md .= "- **$k**: ".(is_array($v) ? implode(', ', $v) : $v)."\n";
}
$md .= "\n## Overall\n\n| Requests | OK | Error % | Throughput (req/s) | p50 ms | p90 ms | p95 ms | p99 ms | max ms | Status codes |\n|---|---|---|---|---|---|---|---|---|---|\n";
$md .= sprintf("| %d | %d | %s | %s | %s | %s | %s | %s | %s | %s |\n", $overall['requests'], $overall['successful'], $overall['error_rate_percent'],
    $overall['throughput_rps'], $overall['p50_ms'], $overall['p90_ms'], $overall['p95_ms'], $overall['p99_ms'], $overall['max_ms'], md_cell($overall['statuses']));
$md .= "\n## By endpoint\n\n| Endpoint | Requests | Error % | p50 ms | p95 ms | max ms | Status codes |\n|---|---|---|---|---|---|---|\n";
foreach ($byEndpoint as $endpoint => $s) {
    $md .= sprintf("| %s | %d | %s | %s | %s | %s | %s |\n", $endpoint, $s['requests'], $s['error_rate_percent'], $s['p50_ms'], $s['p95_ms'], $s['max_ms'], md_cell($s['statuses']));
}
$md .= "\n## Server resource use (sampled every 2 s)\n\n";
foreach ($resourceSummary as $k => $v) {
    $md .= "- **$k**: $v\n";
}
$md .= "\n> Limitation: one local machine, controlled demo data, ".round($elapsed)." s run, load generator on the same machine as the server. Not a measure of production capacity.\n";
$md .= "\nGenerated by `scripts/week16_loadtest.php`. Do not edit figures by hand.\n";
file_put_contents("$prefix.md", $md);

printf("\n%d requests, %.2f req/s, error %.2f%%, p95 %.1f ms\nEvidence: %s.{md,json} and CSV files\n",
    $overall['requests'], $overall['throughput_rps'], $overall['error_rate_percent'], $overall['p95_ms'], $prefix);
