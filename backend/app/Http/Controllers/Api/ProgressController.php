<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AutomationLog;
use App\Models\User;
use App\Services\ProgressCertificate;
use App\Services\ProgressService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ProgressController extends Controller
{
    public function __construct(
        private readonly ProgressService $progress,
        private readonly ProgressCertificate $certificates,
    ) {}

    // GET /api/progress           (student: own progress)
    // GET /api/progress?student_id=7   (admin: any student)
    public function show(Request $request): JsonResponse
    {
        $user = $request->user();

        if ($user->role === 'admin') {
            $validated = $request->validate([
                'student_id' => ['required', 'integer', 'min:1'],
            ]);

            $student = User::query()
                ->where('role', 'student')
                ->find($validated['student_id']);

            if (! $student) {
                return response()->json(['message' => 'Student not found.'], 404);
            }
        } else {
            // A student can only ever see their own progress; any
            // student_id they send is ignored.
            $student = $user;
        }

        return response()->json([
            'message' => 'Progress retrieved successfully.',
            'data' => $this->progress->summaryFor($student),
        ]);
    }

    // GET /api/progress/certificate   (student)
    public function certificate(Request $request): JsonResponse
    {
        $student = $request->user();
        $issued = $this->certificates->issue(
            $this->progress->summaryFor($student),
            $student->name
        );

        AutomationLog::create([
            'user_id' => $student->id,
            'event' => 'progress_certificate_issued',
            'attempt' => 1,
            'status' => 'success',
            'message' => 'Signed progress statement issued.',
            'context' => ['expires_at' => $issued['payload']['expires_at']],
        ]);

        return response()->json([
            'message' => 'Signed progress statement issued.',
            'data' => $issued,
        ]);
    }

    // POST /api/progress/certificate/verify   (admin)
    public function verify(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'certificate' => ['required', 'string', 'max:4096'],
        ]);

        $result = $this->certificates->verify($validated['certificate']);
        $valid = $result['status'] === ProgressCertificate::VALID;

        AutomationLog::create([
            'user_id' => $request->user()->id,
            'event' => 'progress_certificate_verification',
            'attempt' => 1,
            'status' => $valid ? 'success' : 'permanent_failure',
            'message' => 'Progress statement verification: '.$result['status'].'.',
            'context' => ['result' => $result['status']],
        ]);

        $messages = [
            ProgressCertificate::VALID => 'The progress statement is authentic and current.',
            ProgressCertificate::TAMPERED => 'The progress statement has been altered or was not issued by this system.',
            ProgressCertificate::EXPIRED => 'The progress statement is authentic but has expired. Ask the student for a new one.',
            ProgressCertificate::MALFORMED => 'The progress statement is not in a recognised format.',
        ];

        return response()->json([
            'message' => $messages[$result['status']],
            'valid' => $valid,
            'result' => $result['status'],
            // Only reveal the content of a statement whose signature checked out.
            'data' => in_array($result['status'], [ProgressCertificate::VALID, ProgressCertificate::EXPIRED], true)
                ? $result['payload']
                : null,
        ], $valid ? 200 : 422);
    }
}
