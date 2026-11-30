<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response;

/**
 * Role-based authorization at the route level.
 *
 * Usage: ->middleware('role:admin') or ->middleware('role:admin,student')
 *
 * The role is read from the authenticated user record on the server,
 * never from anything the client sends.
 */
class EnsureUserHasRole
{
    public function handle(Request $request, Closure $next, string ...$roles): Response
    {
        $user = $request->user();

        if (! $user || ! in_array($user->role, $roles, true)) {
            Log::warning('authz.denied', [
                'user_id' => $user?->id,
                'role' => $user?->role,
                'required_roles' => $roles,
                'method' => $request->method(),
                'path' => $request->path(),
            ]);

            return response()->json([
                'message' => 'You do not have permission to perform this action.',
                'code' => 'forbidden',
            ], Response::HTTP_FORBIDDEN);
        }

        return $next($request);
    }
}
