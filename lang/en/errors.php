<?php

return [
    'validation_failed' => 'The given data was invalid.',
    'unauthenticated' => 'Unauthenticated.',
    'forbidden' => 'You are not allowed to perform this action.',
    'not_found' => 'The requested resource was not found.',
    'method_not_allowed' => 'Method not allowed.',
    'too_many_requests' => 'Too many requests. Please try again later.',
    'server_error' => 'Something went wrong. Please try again later.',

    'idempotency_key_required' => 'The Idempotency-Key header is required for this request.',
    'idempotency_key_reused' => 'This Idempotency-Key was already used for a different request.',
    'idempotency_request_in_progress' => 'A request with this Idempotency-Key is still being processed.',

    'invalid_credentials' => 'The phone number or password is incorrect.',
    'account_locked' => 'Too many failed attempts. The account is temporarily locked, please try again later.',
    'account_disabled' => 'This account has been disabled.',
    'phone_taken' => 'This phone number is already registered.',
    'invalid_current_password' => 'The current password is incorrect.',
    'invalid_activation_code' => 'The activation code is invalid.',
    'activation_code_expired' => 'The activation code has expired. Ask the gym for a new one.',
    'activation_locked' => 'Too many wrong codes. Activation is locked for 15 minutes.',
    'activation_not_allowed' => 'This account is already activated or disabled, so it cannot get an activation code.',
    'invalid_program_request' => 'Invalid request: it must be a pending request of this player and of the same type.',
    'day_not_in_program' => 'This day does not belong to the program.',
    'exercise_not_in_session' => 'This exercise is not part of the session.',
    'already_pending_request' => 'You already have a pending request of this type.',
    'conflict' => 'This action is not allowed in the current state.',

    'already_checked_in' => 'The player has already checked in today.',
    'insufficient_stock' => 'Insufficient stock.',
    'over_receipt' => 'The received quantity exceeds the remaining quantity.',
    'over_payment' => 'The payment exceeds the remaining balance.',
    'duplicate_sku' => 'This SKU already exists.',
    'stocktake_already_open' => 'Another stocktake is already open.',
    'reason_required' => 'A reason is required.',
    'document_voided' => 'This document has been voided.',
];
