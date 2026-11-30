<?php

namespace Tests\Feature\Api;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Log;
use Tests\TestCase;

/**
 * Authentication, session lifetime and credential handling.
 */
class AuthenticationTest extends TestCase
{
    use RefreshDatabase;

    private function makeUser(string $role = 'student'): User
    {
        return User::factory()->create([
            'email' => 'student1@test.local',
            'password' => 'Passw0rd!',
            'role' => $role,
        ]);
    }

    public function test_fr01_login_returns_expiring_token_and_minimal_user(): void
    {
        $this->makeUser();

        $response = $this->postJson('/api/login', [
            'email' => 'student1@test.local',
            'password' => 'Passw0rd!',
        ]);

        $response->assertOk()
            ->assertJsonStructure(['token', 'expires_at', 'user' => ['id', 'name', 'email', 'role']]);

        $this->assertSame(['id', 'name', 'email', 'role'], array_keys($response->json('user')));
        $this->assertNotNull(
            User::first()->tokens()->first()->expires_at,
            'Issued tokens must carry an expiry.'
        );
    }

    public function test_sec14_wrong_password_and_unknown_email_get_the_same_generic_401(): void
    {
        $this->makeUser();

        $wrongPassword = $this->postJson('/api/login', ['email' => 'student1@test.local', 'password' => 'nope']);
        $unknownEmail = $this->postJson('/api/login', ['email' => 'nobody@test.local', 'password' => 'nope']);

        $wrongPassword->assertStatus(401);
        $unknownEmail->assertStatus(401);
        $this->assertSame($wrongPassword->json('message'), $unknownEmail->json('message'));
    }

    public function test_val01_login_with_invalid_input_returns_422(): void
    {
        $this->postJson('/api/login', ['email' => 'not-an-email'])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['email', 'password']);
    }

    public function test_sec01_protected_endpoint_without_token_returns_401_json(): void
    {
        $this->getJson('/api/activities')
            ->assertStatus(401)
            ->assertJsonPath('code', 'unauthenticated');
    }

    public function test_sec01_malformed_token_returns_401(): void
    {
        $this->withHeaders(['Authorization' => 'Bearer 999|not-a-real-token'])
            ->getJson('/api/user')
            ->assertStatus(401);
    }

    public function test_sec02_expired_token_is_rejected(): void
    {
        $user = $this->makeUser();

        $this->withHeaders($this->bearerFor($user, now()->subMinute()))
            ->getJson('/api/user')
            ->assertStatus(401)
            ->assertJsonPath('code', 'unauthenticated');
    }

    public function test_sec02_token_stops_working_after_configured_lifetime(): void
    {
        $this->makeUser();
        $token = $this->postJson('/api/login', [
            'email' => 'student1@test.local',
            'password' => 'Passw0rd!',
        ])->json('token');

        $this->withHeaders(['Authorization' => "Bearer $token"])->getJson('/api/user')->assertOk();

        $this->travel(config('sanctum.expiration') + 1)->minutes();
        $this->app['auth']->forgetGuards();

        $this->withHeaders(['Authorization' => "Bearer $token"])->getJson('/api/user')->assertStatus(401);
    }

    public function test_sec03_logout_revokes_the_token_server_side(): void
    {
        $user = $this->makeUser();
        $headers = $this->bearerFor($user);

        $this->withHeaders($headers)->postJson('/api/logout')->assertOk();
        $this->app['auth']->forgetGuards();

        $this->withHeaders($headers)->getJson('/api/user')->assertStatus(401);
        $this->assertSame(0, $user->tokens()->count());
    }

    public function test_sec09_repeated_failed_logins_are_throttled(): void
    {
        $this->makeUser();
        $limit = config('security.login_max_attempts');

        for ($i = 0; $i < $limit; $i++) {
            $this->postJson('/api/login', ['email' => 'student1@test.local', 'password' => 'wrong'])
                ->assertStatus(401);
        }

        $this->postJson('/api/login', ['email' => 'student1@test.local', 'password' => 'wrong'])
            ->assertStatus(429)
            ->assertJsonPath('code', 'too_many_attempts');
    }

    public function test_sec10_passwords_are_stored_as_bcrypt_hashes(): void
    {
        $this->postJson('/api/register', [
            'name' => 'New Student',
            'email' => 'new@test.local',
            'password' => 'Passw0rd1',
            'password_confirmation' => 'Passw0rd1',
        ])->assertCreated();

        $stored = User::where('email', 'new@test.local')->value('password');

        $this->assertNotSame('Passw0rd1', $stored);
        $this->assertStringStartsWith('$2y$', $stored);
    }

    public function test_sec10_weak_password_is_rejected_at_registration(): void
    {
        $this->postJson('/api/register', [
            'name' => 'Weak',
            'email' => 'weak@test.local',
            'password' => 'password',
            'password_confirmation' => 'password',
        ])->assertStatus(422)->assertJsonValidationErrors('password');
    }

    public function test_sec15_registration_cannot_create_an_admin(): void
    {
        $this->postJson('/api/register', [
            'name' => 'Sneaky',
            'email' => 'sneaky@test.local',
            'password' => 'Passw0rd1',
            'password_confirmation' => 'Passw0rd1',
            'role' => 'admin',
        ])->assertCreated()->assertJsonPath('user.role', 'student');
    }

    public function test_sec16_email_addresses_are_case_insensitive(): void
    {
        $this->postJson('/api/register', [
            'name' => 'Alice',
            'email' => 'Alice@Test.Local',
            'password' => 'Passw0rd1',
            'password_confirmation' => 'Passw0rd1',
        ])->assertCreated();

        // Same address with different capitalisation must not create a second account.
        $this->postJson('/api/register', [
            'name' => 'Alice Again',
            'email' => 'alice@test.local',
            'password' => 'Passw0rd1',
            'password_confirmation' => 'Passw0rd1',
        ])->assertStatus(422)->assertJsonValidationErrors('email');

        // And the owner can sign in however they type it.
        $this->postJson('/api/login', ['email' => 'ALICE@test.local', 'password' => 'Passw0rd1'])
            ->assertOk();
    }

    public function test_sec11_failed_login_log_contains_no_password_or_raw_email(): void
    {
        $this->makeUser();
        Log::spy();

        $this->postJson('/api/login', ['email' => 'student1@test.local', 'password' => 'MySecret#1']);

        Log::shouldHaveReceived('warning')->withArgs(function ($message, $context) {
            $flat = json_encode($context);

            return $message === 'auth.login_failed'
                && ! str_contains($flat, 'MySecret#1')
                && ! str_contains($flat, 'student1@test.local')
                && isset($context['email_hash']);
        })->once();
    }
}
