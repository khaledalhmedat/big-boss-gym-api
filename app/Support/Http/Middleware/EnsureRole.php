<?php

namespace App\Support\Http\Middleware;

use App\Modules\Core\Enums\UserRole;
use App\Modules\Core\Models\User;
use App\Support\Enums\ErrorCode;
use App\Support\Exceptions\ApiException;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Route-level role gate: ->middleware('role:admin,coach').
 * Object-level rules (a player reading only their own data) live in Policies.
 */
class EnsureRole
{
    public function handle(Request $request, Closure $next, string ...$roles): Response
    {
        $user = $request->user();

        if (! $user instanceof User) {
            throw ApiException::of(ErrorCode::Unauthenticated);
        }

        $allowed = array_map(fn (string $role) => UserRole::from($role), $roles);

        if (! in_array($user->role, $allowed, true)) {
            throw ApiException::of(ErrorCode::Forbidden);
        }

        return $next($request);
    }
}
