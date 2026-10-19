<?php

declare(strict_types=1);

namespace App\Exceptions;

use RuntimeException;

/**
 * Thrown by TripService (and any future service that gates on driver
 * eligibility) when the authenticated user fails
 * DriverEligibilityService::check().
 *
 * Maps to: HTTP 403, error.code = "driver_not_eligible".
 */
final class DriverNotEligibleException extends RuntimeException
{
    /**
     * @param  list<string>  $blockers
     */
    public function __construct(
        string $message = 'User is not eligible to publish a trip.',
        public readonly array $blockers = [],
    ) {
        parent::__construct($message);
    }
}
