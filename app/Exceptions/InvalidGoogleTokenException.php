<?php

declare(strict_types=1);

namespace App\Exceptions;

use RuntimeException;

/**
 * Thrown when a Google ID token cannot be trusted: invalid signature, wrong
 * audience, wrong issuer, expired/malformed, or the verified profile lacks a
 * usable VERIFIED email. Deliberately carries no token detail.
 *
 * Maps to: HTTP 401, error.code = "invalid_google_token" (see bootstrap/app.php).
 */
final class InvalidGoogleTokenException extends RuntimeException {}
