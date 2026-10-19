<?php

declare(strict_types=1);

namespace App\Exceptions;

use RuntimeException;

/**
 * Thrown when an admin's email + password are valid but the account is
 * deactivated (`is_active = false`). Rendered as `403 account_disabled`.
 *
 * Checked ONLY after credentials verify, so it can never be used to enumerate
 * which emails belong to admins.
 */
final class AdminAccountDisabledException extends RuntimeException {}
