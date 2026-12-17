<?php

namespace App\Support\Exceptions;

use App\Support\Enums\ErrorCode;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Symfony\Component\HttpKernel\Exception\MethodNotAllowedHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Throwable;

/**
 * Renders every exception thrown under /api as the unified error body
 * { message, code, errors } so the mobile app parses exactly one shape.
 */
final class ApiExceptionRenderer
{
    public static function register(Exceptions $exceptions): void
    {
        $exceptions->shouldRenderJsonWhen(fn (Request $request) => self::isApi($request) || $request->expectsJson());

        $exceptions->render(function (Throwable $e, Request $request) {
            if (! self::isApi($request)) {
                return null;
            }

            return self::render($e);
        });
    }

    private static function isApi(Request $request): bool
    {
        return $request->is('api/*');
    }

    private static function render(Throwable $e): ?JsonResponse
    {
        return match (true) {
            $e instanceof ApiException => $e->render(),

            $e instanceof ValidationException => ErrorResponse::make(
                ErrorCode::ValidationFailed,
                $e->getMessage(),
                $e->errors(),
                422,
            ),

            $e instanceof AuthenticationException => ErrorResponse::make(ErrorCode::Unauthenticated),

            $e instanceof AuthorizationException,
            $e instanceof AccessDeniedHttpException => ErrorResponse::make(ErrorCode::Forbidden),

            $e instanceof ModelNotFoundException,
            $e instanceof NotFoundHttpException => ErrorResponse::make(ErrorCode::NotFound),

            $e instanceof MethodNotAllowedHttpException => ErrorResponse::make(
                ErrorCode::MethodNotAllowed,
                headers: $e->getHeaders(),
            ),

            $e instanceof ThrottleRequestsException => ErrorResponse::make(
                ErrorCode::TooManyRequests,
                headers: $e->getHeaders(),
            ),

            $e instanceof HttpExceptionInterface && $e->getStatusCode() < 500 => ErrorResponse::make(
                match ($e->getStatusCode()) {
                    401 => ErrorCode::Unauthenticated,
                    404 => ErrorCode::NotFound,
                    405 => ErrorCode::MethodNotAllowed,
                    422 => ErrorCode::ValidationFailed,
                    429 => ErrorCode::TooManyRequests,
                    default => ErrorCode::Forbidden,
                },
                status: $e->getStatusCode(),
                headers: $e->getHeaders(),
            ),

            // Unexpected failure: let Laravel report it, but never leak internals outside debug mode.
            default => config('app.debug') ? null : ErrorResponse::make(ErrorCode::ServerError),
        };
    }
}
