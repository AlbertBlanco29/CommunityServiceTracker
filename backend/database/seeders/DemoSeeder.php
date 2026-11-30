<?php

namespace Database\Seeders;

use App\Models\Activity;
use App\Models\Reservation;
use App\Models\ServiceHour;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Controlled demonstration / UAT / load-test data (Weeks 16-18).
 *
 *   DEMO_PASSWORD='choose-your-own' php artisan db:seed --class=DemoSeeder
 *
 * - All people are fictional and use the reserved .test domain.
 * - The password comes from the environment; it is never in the code.
 * - Safe to re-run: records are matched by email/title.
 */
class DemoSeeder extends Seeder
{
    public function run(): void
    {
        $password = (string) env('DEMO_PASSWORD', '');

        if (strlen($password) < 8) {
            throw new RuntimeException('Set DEMO_PASSWORD (8+ characters) in .env or the shell before seeding demo data.');
        }

        if (app()->environment('production')) {
            throw new RuntimeException('DemoSeeder must not run in production.');
        }

        $admin = $this->user('Coordinator Demo', 'coordinator@demo.test', 'admin', $password);

        $students = collect(range(1, 10))->map(fn (int $i) => $this->user(
            "Student Demo {$i}",
            "student{$i}@demo.test",
            'student',
            $password,
        ));

        $past = $this->activity('Barangay Clean-up Drive', 'Environment', now()->subDays(3), 4, 15);
        $today = $this->activity('Feeding Program', 'Community', now(), 3, 10);
        $this->activity('Tree Planting', 'Environment', now()->addDays(7), 5, 20);
        $this->activity('Library Book Sorting', 'Education', now()->addDays(14), 2, 1);

        // Student 1: approved hours (shows progress and a valid statement).
        $this->hours($students[0], $past, 4, 'approved', $admin);

        // Student 2: pending submission (coordinator approval demo).
        $this->hours($students[1], $past, 4, 'pending');

        // Student 3: rejected submission (correction / resubmission demo).
        $this->hours($students[2], $past, 6, 'rejected', $admin, 'Attendance sheet shows 4 hours.');

        // Student 4: reserved today's activity, nothing submitted yet.
        $this->reservation($students[3], $today);

        $this->command?->info('Demo data ready: coordinator@demo.test and student1..10@demo.test (password from DEMO_PASSWORD).');
    }

    private function user(string $name, string $email, string $role, string $password): User
    {
        return User::updateOrCreate(
            ['email' => $email],
            ['name' => $name, 'role' => $role, 'password' => $password],
        );
    }

    private function activity(string $title, string $category, $date, int $hours, int $capacity): Activity
    {
        return Activity::updateOrCreate(
            ['title' => $title],
            [
                'category' => $category,
                'description' => 'Controlled demonstration activity.',
                'location' => 'Demo Location',
                'activity_date' => $date->toDateString(),
                'estimated_hours' => $hours,
                'capacity' => $capacity,
                'status' => 'available',
            ],
        );
    }

    private function reservation(User $student, Activity $activity): Reservation
    {
        return Reservation::firstOrCreate(
            ['activity_id' => $activity->id, 'student_id' => $student->id],
            ['status' => 'reserved', 'request_key' => (string) Str::uuid(), 'reserved_at' => now()],
        );
    }

    private function hours(User $student, Activity $activity, float $hours, string $status, ?User $reviewer = null, ?string $reason = null): void
    {
        $reservation = $this->reservation($student, $activity);
        $reservation->update(['status' => 'completed']);

        ServiceHour::updateOrCreate(
            ['reservation_id' => $reservation->id],
            [
                'hours' => $hours,
                'description' => 'Controlled demo submission.',
                'approval_status' => $status,
                'rejection_reason' => $reason,
                'reviewed_by' => $reviewer?->id,
                'reviewed_at' => $reviewer ? now() : null,
            ],
        );
    }
}
