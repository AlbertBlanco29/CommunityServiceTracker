<?php

namespace Tests\Feature\Api;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * HTTPS enforcement, defensive headers, CORS and interoperability.
 */
class TransportAndHeadersTest extends TestCase
{
    use RefreshDatabase;

    public function test_sec06_plain_http_is_refused_when_https_is_required(): void
    {
        config(['security.require_https' => true]);

        $this->getJson('http://localhost/api/health')
            ->assertStatus(403)
            ->assertJsonPath('code', 'https_required');
    }

    public function test_sec06_https_request_is_accepted_and_gets_hsts(): void
    {
        config(['security.require_https' => true]);

        $this->getJson('https://localhost/api/health')
            ->assertOk()
            ->assertHeader('Strict-Transport-Security');
    }

    public function test_sec06_login_over_http_is_refused_before_credentials_are_checked(): void
    {
        config(['security.require_https' => true]);

        $this->postJson('http://localhost/api/login', ['email' => 'a@test.local', 'password' => 'x'])
            ->assertStatus(403)
            ->assertJsonPath('code', 'https_required');
    }

    public function test_sec07_api_responses_carry_security_headers(): void
    {
        $this->getJson('/api/health')
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('X-Frame-Options', 'DENY')
            ->assertHeader('Referrer-Policy', 'no-referrer');

        $this->assertStringContainsString(
            'no-store',
            $this->getJson('/api/health')->headers->get('Cache-Control')
        );
    }

    public function test_sec08_cors_allows_the_configured_flutter_origin(): void
    {
        $this->withHeaders(['Origin' => 'http://localhost:5050'])
            ->getJson('/api/health')
            ->assertHeader('Access-Control-Allow-Origin', 'http://localhost:5050');
    }

    public function test_sec08_cors_does_not_allow_an_unknown_origin(): void
    {
        $response = $this->withHeaders(['Origin' => 'https://evil.example'])->getJson('/api/health');

        $this->assertNull($response->headers->get('Access-Control-Allow-Origin'));
    }

    public function test_int01_cors_preflight_from_flutter_origin_succeeds(): void
    {
        $this->call('OPTIONS', '/api/reservations', [], [], [], [
            'HTTP_ORIGIN' => 'http://localhost:5050',
            'HTTP_ACCESS_CONTROL_REQUEST_METHOD' => 'POST',
            'HTTP_ACCESS_CONTROL_REQUEST_HEADERS' => 'authorization,content-type,x-automation-attempt',
        ])->assertNoContent()
            ->assertHeader('Access-Control-Allow-Origin', 'http://localhost:5050');
    }

    public function test_int02_errors_are_json_even_without_an_accept_header(): void
    {
        $response = $this->get('/api/does-not-exist');

        $response->assertStatus(404)->assertJsonPath('code', 'not_found');
        $this->assertStringContainsString('application/json', $response->headers->get('Content-Type'));
    }

    public function test_int02_wrong_http_method_returns_json_405(): void
    {
        $this->deleteJson('/api/login')->assertStatus(405)->assertJsonPath('code', 'method_not_allowed');
    }
}
