<?php

declare(strict_types=1);

namespace App\Exceptions;

use RuntimeException;

/**
 * Thrown when a mobile user's credentials are valid (or their token is valid)
 * but the account is suspended. Rendered as `403 account_suspended` with a
 * GENERIC message — the suspension reason / note / acting admin are NEVER
 * exposed to the suspended user or any other user.
 *
 * Mirrors AdminAccountDisabledException: at login it is checked ONLY after
 * credentials verify, so it can never be used to enumerate accounts.
 */
final class AccountSuspendedException extends RuntimeException {}
