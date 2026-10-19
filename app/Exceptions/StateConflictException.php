<?php

declare(strict_types=1);

namespace App\Exceptions;

use RuntimeException;

/**
 * Thrown when an operation is invalid in the current resource state.
 *
 * Examples: accepting a non-pending seat request, requesting a seat on a
 * full trip, accepting when no seats remain.
 *
 * Maps to: HTTP 409, error.code = "state_conflict".
 */
final class StateConflictException extends RuntimeException {}
