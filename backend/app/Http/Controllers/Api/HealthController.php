<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * GET /api/health
 *
 * Readiness signal for monitoring and rollback decisions (Week 16).
 * Returns 200 when the API and database respond, 503 otherwise.
 * Contains no personal data and no configuration secrets.
 */
class HealthController extends Controller
{
    public function __invoke(): JsonResponse
    {
        $started = hrtime(true);
        $database = 'ok';

        try {
            // Reads a real table: "select 1" would succeed even when the
            // database file is unreadable, because it touches no data.
            DB::scalar('select count(*) from migrations');
        } catch (Throwable $e) {
            $database = 'unavailable';
            Log::error('health.database_unavailable', ['error_type' => class_basename($e)]);
        }

        $healthy = $database === 'ok';

        return response()->json([
            'status' => $healthy ? 'ok' : 'degraded',
            'checks' => [
                'database' => $database,
            ],
            'database_latency_ms' => round((hrtime(true) - $started) / 1e6, 2),
            'version' => (string) config('app.version'),
            'environment' => app()->environment(),
            'time' => now()->toIso8601String(),
        ], $healthy ? 200 : 503);
    }
}
