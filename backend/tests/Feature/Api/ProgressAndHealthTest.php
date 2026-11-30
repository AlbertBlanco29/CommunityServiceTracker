<?php

namespace Tests\Feature\Api;

use App\Models\Reservation;
use App\Models\ServiceHour;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * FR07 progress summary (remaining-hour calculation) and REL04 health.
 */
class ProgressAndHealthTest extends TestCase
{
    use RefreshDatabase;

    private function hoursFor(User $student, float $hours, string $status): void
    {
        ServiceHour::factory()->create([
            'reservation_id' => Reservation::factory()->create(['student_id' => $student->id])->id,
            'hours' => $hours,
            'approval_status' => $status,
        ]);
    }

    public function test_fr07_only_approved_hours_count_toward_remaining_hours(): void
    {
        config(['tracker.required_hours' => 40]);
        $student = User::factory()->student()->create();

        $this->hoursFor($student, 10, 'approved');
        $this->hoursFor($student, 5.5, 'approved');
        $this->hoursFor($student, 8, 'pending');
        $this->hoursFor($student, 3, 'rejected');

        Sanctum::actingAs($student);
        $data = $this->getJson('/api/progress')->assertOk()->json('data');

        $this->assertEquals(15.5, $data['approved_hours']);
        $this->assertEquals(8, $data['pending_hours']);
        $this->assertEquals(24.5, $data['remaining_hours']);
        $this->assertEquals(38.8, $data['percent_complete']);
        $this->assertFalse($data['completed']);
        $this->assertSame(1, $data['pending_submissions']);
        $this->assertSame(1, $data['rejected_submissions']);
    }

    public function test_fr07_boundary_exactly_required_hours_is_complete_and_never_negative(): void
    {
        config(['tracker.required_hours' => 10]);
        $exact = User::factory()->student()->create();
        $over = User::factory()->student()->create();

        $this->hoursFor($exact, 10, 'approved');
        $this->hoursFor($over, 12, 'approved');

        Sanctum::actingAs($exact);
        $this->assertTrue($this->getJson('/api/progress')->json('data.completed'));

        Sanctum::actingAs($over);
        $data = $this->getJson('/api/progress')->json('data');
        $this->assertEquals(0, $data['remaining_hours']);
        $this->assertEquals(100, $data['percent_complete']);
    }

    public function test_fr07_admin_can_view_a_students_progress_but_must_name_one(): void
    {
        $student = User::factory()->student()->create();
        $this->hoursFor($student, 4, 'approved');
        $this->actingAsAdmin();

        $this->getJson('/api/progress')->assertStatus(422);
        $this->getJson('/api/progress?student_id=999999')->assertStatus(404);
        $this->getJson("/api/progress?student_id={$student->id}")->assertOk();
    }

    public function test_rel04_health_reports_ok_with_no_personal_data(): void
    {
        $response = $this->getJson('/api/health')
            ->assertOk()
            ->assertJsonPath('status', 'ok')
            ->assertJsonPath('checks.database', 'ok');

        $this->assertSame(
            ['status', 'checks', 'database_latency_ms', 'version', 'environment', 'time'],
            array_keys($response->json())
        );
    }

    public function test_rel04_health_reports_503_when_the_database_is_unavailable(): void
    {
        // Simulate the database dependency failing for the health query only.
        DB::partialMock()
            ->shouldReceive('scalar')
            ->once()
            ->andThrow(new \RuntimeException('Simulated database outage'));

        $this->getJson('/api/health')
            ->assertStatus(503)
            ->assertJsonPath('status', 'degraded')
            ->assertJsonPath('checks.database', 'unavailable');
    }
}
