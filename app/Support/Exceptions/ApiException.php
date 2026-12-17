<?php

namespace App\Support\Exceptions;

use App\Support\Enums\ErrorCode;
use Illuminate\Http\JsonResponse;
use RuntimeException;

/**
 * A business-rule failure that maps 1:1 to the unified error body:
 * { message, code, errors }.
 *
 * Services throw it; the exception handler renders it. Controllers never build error responses.
 */
class ApiException extends RuntimeException
{
    /**
     * @param  array<string, list<string>>  $errors
     * @param  array<string, string>  $headers
     */
    public function __construct(
        public readonly ErrorCode $errorCode,
        public readonly array $errors = [],
        ?string $message = null,
        public readonly array $headers = [],
    ) {
        parent::__construct($message ?? $errorCode->message());
    }

    /**
     * @param  array<string, list<string>>  $errors
     * @param  array<string, string>  $headers
     */
    public static function of(ErrorCode $code, array $errors = [], ?string $message = null, array $headers = []): self
    {
        return new self($code, $errors, $message, $headers);
    }

    /** Attach the error to a single field, e.g. ApiException::forField(ErrorCode::PhoneTaken, 'phone'). */
    public static function forField(ErrorCode $code, string $field, ?string $message = null, array $headers = []): self
    {
        $message ??= $code->message();

        return new self($code, [$field => [$message]], $message, $headers);
    }

    public function status(): int
    {
        return $this->errorCode->status();
    }

    public function render(): JsonResponse
    {
        return ErrorResponse::make($this->errorCode, $this->getMessage(), $this->errors, $this->status(), $this->headers);
    }
}
