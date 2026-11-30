<?php

namespace Database\Factories;

use App\Models\Reservation;
use App\Models\ServiceHour;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ServiceHour>
 */
class ServiceHourFactory extends Factory
{
    public function definition(): array
    {
        return [
            'reservation_id' => Reservation::factory()->state(['status' => 'completed']),
            'hours' => 4,
            'description' => 'Controlled test submission.',
            'approval_status' => 'pending',
        ];
    }

    public function approved(): static
    {
        return $this->state(fn () => ['approval_status' => 'approved', 'reviewed_at' => now()]);
    }

    public function rejected(): static
    {
        return $this->state(fn () => ['approval_status' => 'rejected', 'reviewed_at' => now()]);
    }
}
