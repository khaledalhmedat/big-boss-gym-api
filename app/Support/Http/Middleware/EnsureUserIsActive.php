<?php

namespace App\Support\Http\Middleware;

use App\Modules\Core\Models\User;
use App\Support\Enums\ErrorCode;
use App\Support\Exceptions\ApiException;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Defence in depth: disabling an account revokes its tokens, but if a token
 * slipped through (race, manual DB edit) the request is still refused.
 */
class EnsureUserIsActive
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user instanceof User && $user->isDisabled()) {
            $user->currentAccessToken()?->delete();

            throw ApiException::of(ErrorCode::AccountDisabled);
        }

        return $next($request);
    }
}
