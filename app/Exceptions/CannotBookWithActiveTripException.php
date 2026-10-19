<?php

declare(strict_types=1);

namespace App\Exceptions;

use RuntimeException;

/**
 * Thrown when a user who currently owns an ACTIVE driver trip
 * (published / full / in_progress) attempts to book a seat as a rider.
 *
 * Self-dealing / conflict guard: a driver must finish or cancel their own
 * active trip before booking a ride from someone else. Enforced
 * server-side regardless of the caller's current account_type.
 *
 * Maps to: HTTP 409, error.code = "cannot_book_with_active_trip"
 * (see bootstrap/app.php).
 */
final class CannotBookWithActiveTripException extends RuntimeException {}
