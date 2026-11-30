<?php

namespace Tests\Feature\Api;

use App\Models\Activity;
use App\Models\Reservation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * FR02 activity registration by a coordinator (admin), with
 * validation boundaries (VAL02).
 */
class ActivityManagementTest extends TestCase
{
    use RefreshDatabase;

    private function validActivity(array $overrides = []): array
    {
        return array_merge([
            'title' => 'Coastal Clean-up',
            'category' => 'Environment',
            'description' => 'Bring gloves.',
            'location' => 'Santiago City Riverside',
            'activity_date' => now()->addDays(3)->toDateString(),
            'estimated_hours' => 4,
            'capacity' => 20,
        ], $overrides);
    }

    public function test_fr02_admin_creates_updates_lists_and_deletes_an_activity(): void
    {
        $this->actingAsAdmin();

        $id = $this->postJson('/api/activities', $this->validActivity())
            ->assertCreated()
            ->assertJsonPath('data.status', 'available')
            ->json('data.id');

        $this->patchJson("/api/activities/$id", ['capacity' => 25])
            ->assertOk()
            ->assertJsonPath('data.capacity', 25);

        $this->getJson('/api/activities')
            ->assertOk()
            ->assertJsonPath('data.0.remaining_slots', 25);

        $this->deleteJson("/api/activities/$id")->assertOk();
        $this->assertDatabaseMissing('activities', ['id' => $id]);
    }

    public function test_fr02_student_can_list_and_view_activities(): void
    {
        $activity = Activity::factory()->create();
        $this->actingAsStudent();

        $this->getJson('/api/activities')->assertOk()->assertJsonCount(1, 'data');
        $this->getJson("/api/activities/{$activity->id}")->assertOk()->assertJsonPath('data.id', $activity->id);
    }

    public function test_val02_missing_required_fields_return_422_with_field_errors(): void
    {
        $this->actingAsAdmin();

        $this->postJson('/api/activities', [])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['title', 'category', 'location', 'activity_date', 'estimated_hours', 'capacity']);
    }

    public function test_val02_estimated_hours_boundaries(): void
    {
        $this->actingAsAdmin();

        foreach ([0 => 422, 1 => 201, 24 => 201, 25 => 422] as $hours => $expected) {
            $this->postJson('/api/activities', $this->validActivity(['estimated_hours' => $hours]))
                ->assertStatus($expected);
        }
    }

    public function test_val02_capacity_boundaries(): void
    {
        $this->actingAsAdmin();

        foreach ([0 => 422, 1 => 201, 1000 => 201, 1001 => 422] as $capacity => $expected) {
            $this->postJson('/api/activities', $this->validActivity(['capacity' => $capacity]))
                ->assertStatus($expected);
        }
    }

    public function test_val02_title_length_and_date_boundaries(): void
    {
        $this->actingAsAdmin();

        $this->postJson('/api/activities', $this->validActivity(['title' => str_repeat('a', 150)]))->assertCreated();
        $this->postJson('/api/activities', $this->validActivity(['title' => str_repeat('a', 151)]))->assertStatus(422);
        $this->postJson('/api/activities', $this->validActivity(['activity_date' => now()->toDateString()]))->assertCreated();
        $this->postJson('/api/activities', $this->validActivity(['activity_date' => now()->subDay()->toDateString()]))->assertStatus(422);
        $this->postJson('/api/activities', $this->validActivity(['activity_date' => 'next friday-ish']))->assertStatus(422);
    }

    public function test_val02_description_length_is_capped(): void
    {
        $this->actingAsAdmin();

        $this->postJson('/api/activities', $this->validActivity(['description' => str_repeat('d', 2000)]))->assertCreated();
        $this->postJson('/api/activities', $this->validActivity(['description' => str_repeat('d', 2001)]))->assertStatus(422);
    }

    public function test_fr02_capacity_cannot_drop_below_existing_reservations(): void
    {
        $activity = Activity::factory()->create(['capacity' => 5]);
        Reservation::factory()->count(3)->create(['activity_id' => $activity->id]);
        $this->actingAsAdmin();

        $this->patchJson("/api/activities/{$activity->id}", ['capacity' => 2])->assertStatus(422);
        $this->patchJson("/api/activities/{$activity->id}", ['capacity' => 3])->assertOk();
    }

    public function test_fr02_activity_with_reservations_cannot_be_deleted(): void
    {
        $activity = Activity::factory()->create();
        Reservation::factory()->create(['activity_id' => $activity->id]);
        $this->actingAsAdmin();

        $this->deleteJson("/api/activities/{$activity->id}")->assertStatus(409);
        $this->assertDatabaseHas('activities', ['id' => $activity->id]);
    }

    public function test_int03_unknown_activity_returns_json_404(): void
    {
        $this->actingAsStudent();

        $this->getJson('/api/activities/999999')->assertStatus(404)->assertJsonPath('code', 'not_found');
    }
}
