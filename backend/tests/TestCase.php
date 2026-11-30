<?php

namespace Tests;

use App\Models\User;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Laravel\Sanctum\Sanctum;

abstract class TestCase extends BaseTestCase
{
    /**
     * Test IDs in method names (e.g. test_SEC02_...) map to the
     * requirements-to-test traceability matrix in docs/week15.
     */
    protected function actingAsStudent(array $attributes = []): User
    {
        $user = User::factory()->student()->create($attributes);
        Sanctum::actingAs($user);

        return $user;
    }

    protected function actingAsAdmin(array $attributes = []): User
    {
        $user = User::factory()->admin()->create($attributes);
        Sanctum::actingAs($user);

        return $user;
    }

    /** Real bearer-token headers, for tests that exercise the token itself. */
    protected function bearerFor(User $user, ?\DateTimeInterface $expiresAt = null): array
    {
        $token = $user->createToken('test', ['*'], $expiresAt ?? now()->addHour())->plainTextToken;

        return ['Authorization' => 'Bearer '.$token, 'Accept' => 'application/json'];
    }
}
