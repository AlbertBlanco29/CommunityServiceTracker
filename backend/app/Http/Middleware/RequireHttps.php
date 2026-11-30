<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response;

/**
 * Refuses API requests that did not arrive over HTTPS when
 * SECURITY_REQUIRE_HTTPS is enabled.
 *
 * An API refuses rather than redirects: a redirect would already have
 * sent the bearer token in clear text, and clients should fail loudly.
 */
class RequireHttps
{
    public function handle(Request $request, Closure $next): Response
    {
        if (config('security.require_https') && ! $request->secure()) {
            Log::warning('transport.insecure_request_rejected', [
                'method' => $request->method(),
                'path' => $request->path(),
            ]);

            return response()->json([
                'message' => 'HTTPS is required for this API.',
                'code' => 'https_required',
            ], Response::HTTP_FORBIDDEN);
        }

        return $next($request);
    }
}
