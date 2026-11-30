<?php

namespace App\Services;

use App\Models\ServiceHour;
use App\Models\User;

/**
 * Calculates a student's service-hour progress from approved records.
 * Only approved hours count toward completion.
 */
class ProgressService
{
    public function summaryFor(User $student): array
    {
        $records = ServiceHour::query()
            ->whereHas('reservation', fn ($q) => $q->where('student_id', $student->id))
            ->get(['id', 'hours', 'approval_status']);

        $approved = (float) $records->where('approval_status', 'approved')->sum('hours');
        $pending = (float) $records->where('approval_status', 'pending')->sum('hours');
        $required = (float) config('tracker.required_hours');
        $remaining = max(0.0, round($required - $approved, 2));

        return [
            'student_id' => $student->id,
            'required_hours' => round($required, 2),
            'approved_hours' => round($approved, 2),
            'pending_hours' => round($pending, 2),
            'remaining_hours' => $remaining,
            'percent_complete' => $required > 0
                ? min(100.0, round($approved / $required * 100, 1))
                : 100.0,
            'completed' => $remaining <= 0.0,
            'pending_submissions' => $records->where('approval_status', 'pending')->count(),
            'rejected_submissions' => $records->where('approval_status', 'rejected')->count(),
        ];
    }
}
