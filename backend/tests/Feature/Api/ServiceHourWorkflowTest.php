<?php

namespace Tests\Feature\Api;

use App\Models\Activity;
use App\Models\Reservation;
use App\Models\ServiceHour;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * FR04 evidence submission, FR05 verification/approval,
 * FR06 correction, FR07 completion, plus VAL04-VAL07 boundaries.
 */
class ServiceHourWorkflowTest extends TestCase
{
    use RefreshDatabase;

    private function reservationFor(User $student, array $activity = []): Reservation
    {
        return Reservation::factory()->create([
            'student_id' => $student->id,
            'activity_id' => Activity::factory()->create($activity)->id,
        ]);
    }

    private function submit(int $reservationId, mixed $hours = 3, string $description = 'Planted 20 seedlings.')
    {
        return $this->postJson('/api/service-hours', [
            'reservation_id' => $reservationId,
            'hours' => $hours,
            'description' => $description,
        ]);
    }

    public function test_fr07_complete_normal_path_from_activity_to_completion(): void
    {
        config(['tracker.required_hours' => 4]);

        $admin = User::factory()->admin()->create();
        $student = User::factory()->student()->create();

        // Coordinator registers an activity happening today.
        Sanctum::actingAs($admin);
        $activityId = $this->postJson('/api/activities', [
            'title' => 'Feeding Program', 'category' => 'Community', 'location' => 'Barangay Hall',
            'activity_date' => now()->toDateString(), 'estimated_hours' => 4, 'capacity' => 1,
        ])->assertCreated()->json('data.id');

        // Student reserves and submits attendance evidence.
        Sanctum::actingAs($student);
        $reservationId = $this->postJson('/api/reservations', [
            'activity_id' => $activityId, 'request_key' => (string) Str::uuid(),
        ])->assertCreated()->json('data.id');

        $hourId = $this->submit($reservationId, 4)->assertCreated()
            ->assertJsonPath('data.approval_status', 'pending')
            ->json('data.id');

        $this->getJson('/api/progress')->assertJsonPath('data.completed', false);

        // Coordinator verifies and approves.
        Sanctum::actingAs($admin);
        $this->patchJson("/api/service-hours/$hourId/approve")
            ->assertOk()
            ->assertJsonPath('data.approval_status', 'approved')
            ->assertJsonPath('data.reviewer.id', $admin->id);

        $this->assertSame('approved', Activity::find($activityId)->status);

        // Student requirement is now complete.
        Sanctum::actingAs($student);
        $progress = $this->getJson('/api/progress')->assertOk()->json('data');

        $this->assertEquals(4, $progress['approved_hours']);
        $this->assertEquals(0, $progress['remaining_hours']);
        $this->assertTrue($progress['completed']);
    }

    public function test_fr06_rejected_submission_can_be_corrected_and_resubmitted(): void
    {
        $student = User::factory()->student()->create();
        $reservation = $this->reservationFor($student);

        Sanctum::actingAs($student);
        $id = $this->submit($reservation->id, 6)->assertCreated()->json('data.id');

        $this->actingAsAdmin();
        $this->patchJson("/api/service-hours/$id/reject", ['reason' => 'Attendance sheet shows 3 hours.'])
            ->assertOk()
            ->assertJsonPath('data.approval_status', 'rejected');

        Sanctum::actingAs($student);
        $this->submit($reservation->id, 3, 'Corrected to match the attendance sheet.')
            ->assertCreated()
            ->assertJsonPath('data.approval_status', 'pending')
            ->assertJsonPath('data.id', $id);
    }

    public function test_fr06_rejection_reason_is_stored_separately_from_student_description(): void
    {
        $record = ServiceHour::factory()->create(['description' => 'Original student text.']);
        $this->actingAsAdmin();

        $this->patchJson("/api/service-hours/{$record->id}/reject", ['reason' => 'Missing supervisor signature.'])
            ->assertOk()
            ->assertJsonPath('data.description', 'Original student text.')
            ->assertJsonPath('data.rejection_reason', 'Missing supervisor signature.');
    }

    public function test_fr05_pending_submission_cannot_be_submitted_twice(): void
    {
        $student = User::factory()->student()->create();
        $reservation = $this->reservationFor($student);
        Sanctum::actingAs($student);

        $this->submit($reservation->id)->assertCreated();
        $this->submit($reservation->id)->assertStatus(409);
    }

    public function test_fr05_approved_submission_cannot_be_approved_again_or_rejected(): void
    {
        $record = ServiceHour::factory()->approved()->create();
        $this->actingAsAdmin();

        $this->patchJson("/api/service-hours/{$record->id}/approve")->assertStatus(409);
        $this->patchJson("/api/service-hours/{$record->id}/reject", ['reason' => 'Changed my mind'])->assertStatus(409);
    }

    public function test_val04_hours_boundaries(): void
    {
        $student = User::factory()->student()->create();
        Sanctum::actingAs($student);

        foreach ([[0, 422], [-1, 422], ['abc', 422], [24.01, 422], [25, 422], [24, 201], [0.5, 201]] as [$hours, $expected]) {
            $reservation = $this->reservationFor($student);
            $this->submit($reservation->id, $hours)->assertStatus($expected);
        }
    }

    public function test_val05_hours_more_precise_than_two_decimals_are_rejected(): void
    {
        $student = User::factory()->student()->create();
        Sanctum::actingAs($student);

        // 0.001 passes "greater than zero" but would be stored as 0.00 hours.
        $this->submit($this->reservationFor($student)->id, 0.001)
            ->assertStatus(422)
            ->assertJsonValidationErrors('hours');

        $this->submit($this->reservationFor($student)->id, 1.25)->assertCreated();
    }

    public function test_val06_description_and_reason_lengths(): void
    {
        $student = User::factory()->student()->create();
        Sanctum::actingAs($student);

        $this->submit($this->reservationFor($student)->id, 2, str_repeat('x', 2000))->assertCreated();
        $this->submit($this->reservationFor($student)->id, 2, str_repeat('x', 2001))->assertStatus(422);
        $this->submit($this->reservationFor($student)->id, 2, '')->assertStatus(422);

        $record = ServiceHour::factory()->create();
        $this->actingAsAdmin();
        $this->patchJson("/api/service-hours/{$record->id}/reject", ['reason' => 'no'])->assertStatus(422);
    }

    public function test_val07_hours_cannot_be_submitted_before_the_activity_date(): void
    {
        $student = User::factory()->student()->create();
        $future = $this->reservationFor($student, ['activity_date' => now()->addWeek()->toDateString()]);
        Sanctum::actingAs($student);

        $this->submit($future->id)->assertStatus(422);
        $this->assertDatabaseCount('service_hours', 0);
    }
}
