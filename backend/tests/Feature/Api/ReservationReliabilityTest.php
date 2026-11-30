<?php

namespace Tests\Feature\Api;

use App\Models\Activity;
use App\Models\AutomationLog;
use App\Models\Reservation;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * FR03 reservation and the Week 13 bounded retry automation
 * (REL01 idempotency, REL02 recovered transient failure,
 * REL03 permanent failure routed for human action).
 */
class ReservationReliabilityTest extends TestCase
{
    use RefreshDatabase;

    private function reserve(int $activityId, string $key, int $attempt = 1, ?string $testMode = null)
    {
        $headers = ['X-Automation-Attempt' => (string) $attempt];

        if ($testMode) {
            $headers['X-Test-Failure'] = $testMode;
        }

        return $this->withHeaders($headers)->postJson('/api/reservations', [
            'activity_id' => $activityId,
            'request_key' => $key,
        ]);
    }

    public function test_fr03_student_reserves_an_available_activity(): void
    {
        $activity = Activity::factory()->create(['capacity' => 2]);
        $this->actingAsStudent();

        $this->reserve($activity->id, (string) Str::uuid())
            ->assertCreated()
            ->assertJsonPath('data.status', 'reserved')
            ->assertJsonPath('recovered', false);

        $this->assertSame('success', AutomationLog::latest('id')->value('status'));
    }

    public function test_rel01_retrying_with_the_same_request_key_does_not_duplicate(): void
    {
        $activity = Activity::factory()->create();
        $this->actingAsStudent();
        $key = (string) Str::uuid();

        $this->reserve($activity->id, $key)->assertCreated();
        $this->reserve($activity->id, $key, 2)->assertOk()->assertJsonPath('replayed', true);

        $this->assertSame(1, Reservation::count());
    }

    public function test_rel01_request_key_cannot_be_reused_by_another_student(): void
    {
        $activity = Activity::factory()->create();
        $key = (string) Str::uuid();

        Sanctum::actingAs(User::factory()->student()->create());
        $this->reserve($activity->id, $key)->assertCreated();

        Sanctum::actingAs(User::factory()->student()->create());
        $this->reserve($activity->id, $key)->assertStatus(409)->assertJsonPath('retryable', false);
    }

    public function test_rel02_transient_failure_is_recovered_on_retry(): void
    {
        $this->app['env'] = 'local'; // the failure simulator only runs locally
        $activity = Activity::factory()->create();
        $this->actingAsStudent();
        $key = (string) Str::uuid();

        $this->reserve($activity->id, $key, 1, 'transient_once')
            ->assertStatus(503)
            ->assertJsonPath('retryable', true);

        $this->reserve($activity->id, $key, 2, 'transient_once')
            ->assertCreated()
            ->assertJsonPath('recovered', true);

        $this->assertSame(
            ['failed', 'recovered'],
            AutomationLog::orderBy('id')->pluck('status')->all()
        );
    }

    public function test_rel03_persistent_failure_stops_after_three_attempts_and_is_routed(): void
    {
        $this->app['env'] = 'local';
        $activity = Activity::factory()->create();
        $this->actingAsStudent();
        $key = (string) Str::uuid();

        foreach ([1 => true, 2 => true, 3 => false] as $attempt => $retryable) {
            $this->reserve($activity->id, $key, $attempt, 'persistent_transient')
                ->assertStatus(503)
                ->assertJsonPath('retryable', $retryable);
        }

        $final = AutomationLog::latest('id')->firstOrFail();
        $this->assertSame('permanent_failure', $final->status);
        $this->assertSame(3, $final->attempt);
        $this->assertSame(0, Reservation::count());
    }

    public function test_rel03_failure_simulator_is_ignored_outside_local(): void
    {
        $activity = Activity::factory()->create();
        $this->actingAsStudent();

        // In the testing/production environments the header has no effect.
        $this->reserve($activity->id, (string) Str::uuid(), 1, 'persistent_transient')->assertCreated();
    }

    public function test_rel03_attempt_header_is_bounded_to_three(): void
    {
        $this->app['env'] = 'local';
        $activity = Activity::factory()->create();
        $this->actingAsStudent();

        $this->reserve($activity->id, (string) Str::uuid(), 99, 'persistent_transient')
            ->assertStatus(503)
            ->assertJsonPath('attempt', 3)
            ->assertJsonPath('retryable', false);
    }

    public function test_fr03_full_activity_is_refused(): void
    {
        $activity = Activity::factory()->create(['capacity' => 1]);

        Sanctum::actingAs(User::factory()->student()->create());
        $this->reserve($activity->id, (string) Str::uuid())->assertCreated();

        Sanctum::actingAs(User::factory()->student()->create());
        $this->reserve($activity->id, (string) Str::uuid())
            ->assertStatus(409)
            ->assertJsonPath('retryable', false);
    }

    public function test_fr03_duplicate_reservation_by_same_student_is_refused(): void
    {
        $activity = Activity::factory()->create();
        $this->actingAsStudent();

        $this->reserve($activity->id, (string) Str::uuid())->assertCreated();
        $this->reserve($activity->id, (string) Str::uuid())->assertStatus(409);
    }

    public function test_val03_invalid_reservation_payload_returns_422(): void
    {
        $this->actingAsStudent();

        $this->postJson('/api/reservations', ['activity_id' => 0, 'request_key' => 'abc'])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['activity_id', 'request_key']);
    }

    public function test_fr03_unknown_activity_returns_404(): void
    {
        $this->actingAsStudent();

        $this->reserve(999999, (string) Str::uuid())->assertStatus(404);
    }
}
