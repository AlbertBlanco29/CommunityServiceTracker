<?php

namespace Database\Factories;

use App\Models\Activity;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Controlled test data only. Never contains real personal records.
 *
 * @extends Factory<Activity>
 */
class ActivityFactory extends Factory
{
    public function definition(): array
    {
        return [
            'title' => 'Test Activity '.fake()->unique()->numberBetween(1, 99999),
            'category' => 'Environment',
            'description' => 'Controlled test activity.',
            'location' => 'Test Location',
            'activity_date' => now()->subDay()->toDateString(),
            'estimated_hours' => 4,
            'capacity' => 10,
            'status' => 'available',
        ];
    }

    public function upcoming(): static
    {
        return $this->state(fn () => ['activity_date' => now()->addWeek()->toDateString()]);
    }
}
