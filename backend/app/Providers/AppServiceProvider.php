<?php

namespace App\Providers;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Week 14: brute-force protection for login and registration.
        // Keyed by email + IP so one attacker cannot lock out everyone.
        RateLimiter::for('login', function (Request $request) {
            $email = strtolower(trim((string) $request->input('email')));

            return Limit::perMinute(config('security.login_max_attempts'))
                ->by($email.'|'.$request->ip())
                ->response(fn () => response()->json([
                    'message' => 'Too many sign-in attempts. Please wait a minute and try again.',
                    'code' => 'too_many_attempts',
                    'retryable' => true,
                ], 429));
        });

        // Week 14: general limit for authenticated API calls.
        RateLimiter::for('api', function (Request $request) {
            return Limit::perMinute(config('security.api_rate_limit_per_minute'))
                ->by($request->user()?->id ?: $request->ip())
                ->response(fn () => response()->json([
                    'message' => 'Too many requests. Please slow down and retry shortly.',
                    'code' => 'rate_limited',
                    'retryable' => true,
                ], 429));
        });
    }
}
