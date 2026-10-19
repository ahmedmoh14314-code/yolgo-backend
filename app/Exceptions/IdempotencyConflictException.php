<?php

declare(strict_types=1);

namespace App\Exceptions;

use RuntimeException;

/**
 * Thrown by the EnsureIdempotency middleware when the same Idempotency-Key is
 * replayed with a *different* request body — a signal the client is reusing
 * a key across distinct operations.
 *
 * Maps to: HTTP 409, error.code = "idempotency_conflict".
 *
 * Note: deliberately NOT "state_conflict" — this failure is about the
 * idempotency contract itself, not about the resource state.
 */
final class IdempotencyConflictException extends RuntimeException {}
