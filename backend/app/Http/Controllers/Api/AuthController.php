<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rules\Password;

class AuthController extends Controller
{
    // STUDENT REGISTRATION

    public function register(Request $request): JsonResponse
    {
        $this->normalizeEmail($request);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => [
                'required', 'email', 'max:255',
                // D-02 fix: uniqueness ignores capitalisation, including
                // older rows that were saved with capitals.
                function (string $attribute, mixed $value, \Closure $fail) {
                    if (User::whereRaw('LOWER(email) = ?', [$value])->exists()) {
                        $fail('The email has already been taken.');
                    }
                },
            ],
            // Week 14: minimum strength. Stored with bcrypt (see User casts).
            'password' => ['required', 'string', 'confirmed', Password::min(8)->letters()->numbers()],
        ]);

        // Public registration can only create student accounts.
        $user = User::create([
            'name' => $validated['name'],
            'email' => $validated['email'],
            'password' => Hash::make($validated['password']),
            'role' => 'student',
        ]);

        Log::info('auth.registered', ['user_id' => $user->id]);

        return $this->sessionResponse($user, 'Student account created successfully.', 201);
    }

    // LOGIN

    public function login(Request $request): JsonResponse
    {
        $this->normalizeEmail($request);

        $validated = $request->validate([
            'email' => ['required', 'email', 'max:255'],
            'password' => ['required', 'string', 'max:255'],
        ]);

        $user = User::whereRaw('LOWER(email) = ?', [$validated['email']])->first();

        if (! $user || ! Hash::check($validated['password'], $user->password)) {
            // Same message whether the email exists or not (no account
            // enumeration). The email is pseudonymised in the log.
            Log::warning('auth.login_failed', [
                'email_hash' => hash_hmac('sha256', strtolower($validated['email']), (string) config('app.key')),
                'ip' => $request->ip(),
            ]);

            return response()->json([
                'message' => 'Invalid email or password.',
                'code' => 'invalid_credentials',
            ], 401);
        }

        // Housekeeping: remove this user's expired tokens.
        $user->tokens()
            ->whereNotNull('expires_at')
            ->where('expires_at', '<', now())
            ->delete();

        Log::info('auth.login_succeeded', ['user_id' => $user->id]);

        return $this->sessionResponse($user, 'Login successful.');
    }

    // GET LOGGED-IN USER (data minimization: only what the UI needs)

    public function me(Request $request): JsonResponse
    {
        return response()->json([
            'user' => $this->publicUser($request->user()),
        ]);
    }

    // LOGOUT (revokes the current token server-side)

    public function logout(Request $request): JsonResponse
    {
        $request->user()->currentAccessToken()->delete();

        Log::info('auth.logout', ['user_id' => $request->user()->id]);

        return response()->json([
            'message' => 'Logout successful.',
        ]);
    }

    /** D-02 fix: one account per address, however it is typed. */
    private function normalizeEmail(Request $request): void
    {
        if (is_string($request->input('email'))) {
            $request->merge(['email' => strtolower(trim($request->input('email')))]);
        }
    }

    private function sessionResponse(User $user, string $message, int $status = 200): JsonResponse
    {
        $expiresAt = now()->addMinutes((int) config('sanctum.expiration'));

        $token = $user->createToken('community-service-app', ['*'], $expiresAt)
            ->plainTextToken;

        return response()->json([
            'message' => $message,
            'token' => $token,
            'expires_at' => $expiresAt->toIso8601String(),
            'user' => $this->publicUser($user),
        ], $status);
    }

    private function publicUser(User $user): array
    {
        return [
            'id' => $user->id,
            'name' => $user->name,
            'email' => $user->email,
            'role' => $user->role,
        ];
    }
}
