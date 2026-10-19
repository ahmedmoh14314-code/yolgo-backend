<?php

declare(strict_types=1);

namespace App\Support\Sentry;

use Sentry\Event;
use Sentry\EventHint;

/**
 * Last-resort PII scrubber run on every Sentry event before it leaves the
 * server (wired via config/sentry.php `before_send`).
 *
 * `send_default_pii` is already false, so the SDK does not attach the request
 * body, cookies, user identity, or IP. This class is defence in depth: it
 * strips those explicitly in case an integration re-adds them, and redacts
 * phone / email / token / OTP patterns from the exception messages and the
 * event message (e.g. a driver exception whose message happened to interpolate
 * a value). Mirrors the mobile `scrubPii` so both sides redact the same shapes.
 */
final class BeforeSend
{
    private const REDACTED = '[redacted]';

    /**
     * Over-matching is acceptable — a false positive only redacts a harmless
     * number, it never leaks PII.
     *
     * @var list<string>
     */
    private const PII_PATTERNS = [
        '/[\w.+-]+@[\w-]+\.[\w.-]+/i',       // email addresses
        '/\b\d+\|[A-Za-z0-9]{20,}\b/',       // Sanctum tokens (id|hash)
        '/Bearer\s+[A-Za-z0-9._-]+/i',       // bearer tokens
        '/\+?\d[\d\s-]{7,}\d/',              // phone-like digit runs (E.164 + local)
        '/\b\d{6}\b/',                        // 6-digit OTP codes
    ];

    public static function handle(Event $event, ?EventHint $hint): ?Event
    {
        // Never ship request payloads, user identity, or auth material.
        $event->setRequest([]);
        $event->setUser(null);

        $message = $event->getMessage();
        if ($message !== null) {
            $event->setMessage(self::scrub($message));
        }

        foreach ($event->getExceptions() as $exception) {
            $exception->setValue(self::scrub($exception->getValue()));
        }

        return $event;
    }

    public static function scrub(string $value): string
    {
        return (string) preg_replace(self::PII_PATTERNS, self::REDACTED, $value);
    }
}
