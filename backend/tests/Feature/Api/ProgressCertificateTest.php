<?php

namespace Tests\Feature\Api;

use App\Models\Reservation;
use App\Models\ServiceHour;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * FR08 / SEC13: HMAC-signed progress statements detect alteration,
 * forgery and expiry.
 */
class ProgressCertificateTest extends TestCase
{
    use RefreshDatabase;

    private User $student;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->student = User::factory()->student()->create(['name' => 'Juan Test']);
        $this->admin = User::factory()->admin()->create();

        ServiceHour::factory()->approved()->create([
            'reservation_id' => Reservation::factory()->create(['student_id' => $this->student->id])->id,
            'hours' => 12.5,
        ]);
    }

    private function issue(): string
    {
        Sanctum::actingAs($this->student);

        return $this->getJson('/api/progress/certificate')
            ->assertOk()
            ->json('data.certificate');
    }

    private function verify(string $certificate)
    {
        Sanctum::actingAs($this->admin);

        return $this->postJson('/api/progress/certificate/verify', ['certificate' => $certificate]);
    }

    private function b64url(string $raw): string
    {
        return rtrim(strtr(base64_encode($raw), '+/', '-_'), '=');
    }

    public function test_fr08_issued_statement_verifies_and_contains_no_email(): void
    {
        $certificate = $this->issue();

        $this->verify($certificate)
            ->assertOk()
            ->assertJsonPath('valid', true)
            ->assertJsonPath('result', 'valid')
            ->assertJsonPath('data.student_id', $this->student->id)
            ->assertJsonMissingPath('data.email');

        $this->assertEquals(12.5, $this->verify($certificate)->json('data.approved_hours'));
    }

    public function test_sec13_altered_hours_are_detected(): void
    {
        [$encoded, $signature] = explode('.', $this->issue());

        $payload = json_decode(base64_decode(strtr($encoded, '-_', '+/')), true);
        $payload['approved_hours'] = 400;
        $payload['completed'] = true;
        ksort($payload);

        $forged = $this->b64url(json_encode($payload, JSON_UNESCAPED_SLASHES)).'.'.$signature;

        $this->verify($forged)
            ->assertStatus(422)
            ->assertJsonPath('valid', false)
            ->assertJsonPath('result', 'tampered')
            ->assertJsonPath('data', null);
    }

    public function test_sec13_altered_signature_is_detected(): void
    {
        [$encoded, $signature] = explode('.', $this->issue());
        $flipped = ($signature[0] === 'A' ? 'B' : 'A').substr($signature, 1);

        $this->verify($encoded.'.'.$flipped)->assertStatus(422)->assertJsonPath('result', 'tampered');
    }

    public function test_sec13_statement_signed_with_another_key_is_rejected(): void
    {
        $certificate = $this->issue();

        // Simulates a forger's key, or a statement issued before APP_KEY rotation.
        config(['app.key' => 'base64:'.base64_encode(random_bytes(32))]);

        $this->verify($certificate)->assertStatus(422)->assertJsonPath('result', 'tampered');
    }

    public function test_sec13_expired_statement_is_reported_as_expired(): void
    {
        $certificate = $this->issue();

        $this->travel(config('security.certificate_ttl_days') + 1)->days();

        $this->verify($certificate)
            ->assertStatus(422)
            ->assertJsonPath('valid', false)
            ->assertJsonPath('result', 'expired');
    }

    public function test_sec13_malformed_statement_is_rejected(): void
    {
        foreach (['', 'no-dot-here', 'a.b.c', '***.***'] as $bad) {
            $response = $this->verify($bad);

            $this->assertContains($response->status(), [422], "Input [$bad] must be rejected.");
            $this->assertFalse((bool) $response->json('valid'));
        }
    }
}
