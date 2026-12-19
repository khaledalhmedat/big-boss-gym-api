<?php

namespace App\Support\Enums;

/**
 * Machine-readable error codes returned in the `code` field of every error response.
 * Flutter switches on these values, so they are part of the public API contract:
 * never rename an existing case.
 */
enum ErrorCode: string
{
    // Generic
    case ValidationFailed = 'validation_failed';
    case Unauthenticated = 'unauthenticated';
    case Forbidden = 'forbidden';
    case NotFound = 'not_found';
    case MethodNotAllowed = 'method_not_allowed';
    case TooManyRequests = 'too_many_requests';
    case ServerError = 'server_error';

    // Idempotency
    case IdempotencyKeyRequired = 'idempotency_key_required';
    case IdempotencyKeyReused = 'idempotency_key_reused';
    case IdempotencyRequestInProgress = 'idempotency_request_in_progress';

    // Auth & accounts (F01)
    case InvalidCredentials = 'invalid_credentials';
    case AccountLocked = 'account_locked';
    case AccountDisabled = 'account_disabled';
    case PhoneTaken = 'phone_taken';
    case InvalidCurrentPassword = 'invalid_current_password';
    case InvalidActivationCode = 'invalid_activation_code';
    case ActivationCodeExpired = 'activation_code_expired';
    case ActivationLocked = 'activation_locked';

    // Coaches & players (F02, F03)
    case ActivationNotAllowed = 'activation_not_allowed';

    // General (v2): a state change that is not allowed, and a duplicate pending request
    case Conflict = 'conflict';
    case AlreadyPendingRequest = 'already_pending_request';

    // Business rules used by later features
    case AlreadyCheckedIn = 'already_checked_in';
    case InsufficientStock = 'insufficient_stock';
    case OverReceipt = 'over_receipt';
    case OverPayment = 'over_payment';
    case DuplicateSku = 'duplicate_sku';
    case StocktakeAlreadyOpen = 'stocktake_already_open';
    case ReasonRequired = 'reason_required';
    case DocumentVoided = 'document_voided';

    public function status(): int
    {
        return match ($this) {
            self::Unauthenticated => 401,
            self::Forbidden, self::AccountDisabled => 403,
            self::NotFound => 404,
            self::MethodNotAllowed => 405,
            self::AlreadyCheckedIn,
            self::StocktakeAlreadyOpen,
            self::DocumentVoided,
            self::IdempotencyRequestInProgress,
            self::ActivationNotAllowed,
            self::Conflict,
            self::AlreadyPendingRequest => 409,
            self::TooManyRequests, self::AccountLocked, self::ActivationLocked => 429,
            self::ServerError => 500,
            default => 422,
        };
    }

    /** Localized human-readable message (lang/{locale}/errors.php). */
    public function message(): string
    {
        return __('errors.'.$this->value);
    }
}
