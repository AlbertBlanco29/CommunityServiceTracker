<?php

namespace Database\Factories;

use App\Models\Activity;
use App\Models\Reservation;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Reservation>
 */
class ReservationFactory extends Factory
{
    public function definition(): array
    {
        return [
            'activity_id' => Activity::factory(),
            'student_id' => User::factory()->student(),
            'status' => 'reserved',
            'request_key' => (string) Str::uuid(),
            'reserved_at' => now(),
        ];
    }
}
