<?php

declare(strict_types=1);

namespace App\Exceptions;

use RuntimeException;
use Throwable;

/**
 * Thrown when an operation is invalid in the current resource state.
 *
 * Examples: accepting a non-pending seat request, requesting a seat on a
 * full trip, accepting when no seats remain.
 *
 * Maps to: HTTP 409, error.code = "state_conflict". When a `reason` is set it
 * is exposed as `error.reason`: a stable, language-neutral identifier that
 * clients branch on instead of parsing the (translated) message.
 */
final class StateConflictException extends RuntimeException
{
    public function __construct(
        string $message = '',
        public readonly ?string $reason = null,
        ?Throwable $previous = null,
    ) {
        parent::__construct($message, 0, $previous);
    }

    public static function because(string $reason, string $message): self
    {
        return new self($message, $reason);
    }
}
