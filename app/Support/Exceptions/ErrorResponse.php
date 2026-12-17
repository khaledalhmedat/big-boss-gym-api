<?php

namespace App\Support\Exceptions;

use App\Support\Enums\ErrorCode;
use Illuminate\Http\JsonResponse;

final class ErrorResponse
{
    /**
     * @param  array<string, list<string>>  $errors
     * @param  array<string, string>  $headers
     */
    public static function make(
        ErrorCode $code,
        ?string $message = null,
        array $errors = [],
        ?int $status = null,
        array $headers = [],
    ): JsonResponse {
        return new JsonResponse([
            'message' => $message ?? $code->message(),
            'code' => $code->value,
            'errors' => (object) $errors,
        ], $status ?? $code->status(), $headers);
    }
}
