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
 * Role-based (SEC04) and object-level (SEC05) authorization.
 * Roles always come from the server-side user record.
 */
class AuthorizationTest extends TestCase
{
    use RefreshDatabase;

    public function test_sec04_student_cannot_create_update_or_delete_activities(): void
    {
        $this->actingAsStudent();
        $activity = Activity::factory()->create();

        $this->postJson('/api/activities', [])->assertStatus(403)->assertJsonPath('code', 'forbidden');
        $this->putJson("/api/activities/{$activity->id}", ['title' => 'Hacked'])->assertStatus(403);
        $this->deleteJson("/api/activities/{$activity->id}")->assertStatus(403);

        $this->assertNotSame('Hacked', $activity->fresh()->title);
    }

    public function test_sec04_student_cannot_approve_or_reject_service_hours(): void
    {
        $record = ServiceHour::factory()->create();
        $this->actingAsStudent();

        $this->patchJson("/api/service-hours/{$record->id}/approve")->assertStatus(403);
        $this->patchJson("/api/service-hours/{$record->id}/reject", ['reason' => 'No evidence given'])
            ->assertStatus(403);

        $this->assertSame('pending', $record->fresh()->approval_status);
    }

    public function test_sec04_student_cannot_verify_progress_statements(): void
    {
        $this->actingAsStudent();

        $this->postJson('/api/progress/certificate/verify', ['certificate' => 'a.b'])->assertStatus(403);
    }

    public function test_sec04_admin_cannot_submit_hours_or_reserve(): void
    {
        $this->actingAsAdmin();
        $activity = Activity::factory()->create();

        $this->postJson('/api/service-hours', [
            'reservation_id' => 1, 'hours' => 2, 'description' => 'x',
        ])->assertStatus(403);

        $this->postJson('/api/reservations', [
            'activity_id' => $activity->id, 'request_key' => (string) Str::uuid(),
        ])->assertStatus(403)->assertJsonPath('retryable', false);
    }

    public function test_sec04_role_sent_by_client_is_ignored(): void
    {
        $this->actingAsStudent();

        // Pretending to be an admin in the payload or a header changes nothing.
        $this->withHeaders(['X-Role' => 'admin'])
            ->postJson('/api/activities', ['role' => 'admin', 'title' => 'X'])
            ->assertStatus(403);
    }

    public function test_sec05_student_sees_only_their_own_reservations_and_hours(): void
    {
        $mine = User::factory()->student()->create();
        $other = User::factory()->student()->create();

        ServiceHour::factory()->create(['reservation_id' => Reservation::factory()->create(['student_id' => $mine->id])->id]);
        ServiceHour::factory()->create(['reservation_id' => Reservation::factory()->create(['student_id' => $other->id])->id]);

        Sanctum::actingAs($mine);

        $reservations = $this->getJson('/api/reservations')->assertOk()->json('data');
        $hours = $this->getJson('/api/service-hours')->assertOk()->json('data');

        $this->assertCount(1, $reservations);
        $this->assertSame($mine->id, $reservations[0]['student_id']);
        $this->assertCount(1, $hours);
        $this->assertSame($mine->id, $hours[0]['reservation']['student_id']);
    }

    public function test_sec05_student_cannot_submit_hours_for_another_students_reservation(): void
    {
        $otherReservation = Reservation::factory()->create();
        $this->actingAsStudent();

        $this->postJson('/api/service-hours', [
            'reservation_id' => $otherReservation->id,
            'hours' => 2,
            'description' => 'Not mine',
        ])->assertStatus(404);

        $this->assertDatabaseCount('service_hours', 0);
    }

    public function test_sec05_unknown_and_foreign_reservations_look_identical(): void
    {
        $foreign = Reservation::factory()->create();
        $this->actingAsStudent();

        $foreignResponse = $this->postJson('/api/service-hours', [
            'reservation_id' => $foreign->id, 'hours' => 1, 'description' => 'x',
        ]);
        $unknownResponse = $this->postJson('/api/service-hours', [
            'reservation_id' => 999999, 'hours' => 1, 'description' => 'x',
        ]);

        $this->assertSame($foreignResponse->status(), $unknownResponse->status());
        $this->assertSame($foreignResponse->json('message'), $unknownResponse->json('message'));
    }

    public function test_sec05_student_progress_ignores_a_student_id_parameter(): void
    {
        $other = User::factory()->student()->create();
        ServiceHour::factory()->approved()->create([
            'reservation_id' => Reservation::factory()->create(['student_id' => $other->id])->id,
            'hours' => 10,
        ]);

        $me = $this->actingAsStudent();

        $this->getJson("/api/progress?student_id={$other->id}")
            ->assertOk()
            ->assertJsonPath('data.student_id', $me->id)
            ->assertJsonPath('data.approved_hours', 0);
    }

    public function test_sec12_nested_student_records_expose_only_needed_fields(): void
    {
        $student = User::factory()->student()->create();
        ServiceHour::factory()->create([
            'reservation_id' => Reservation::factory()->create(['student_id' => $student->id])->id,
        ]);

        $this->actingAsAdmin();

        $reservation = $this->getJson('/api/reservations')->json('data.0');
        $hour = $this->getJson('/api/service-hours')->json('data.0');

        $this->assertSame(['id', 'name', 'email'], array_keys($reservation['student']));
        $this->assertSame(['id', 'name', 'email'], array_keys($hour['reservation']['student']));
        $this->assertArrayNotHasKey('password', $reservation['student']);
    }
}
