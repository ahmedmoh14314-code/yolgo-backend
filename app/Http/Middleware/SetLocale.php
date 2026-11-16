<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\App;
use Symfony\Component\HttpFoundation\Response;

/**
 * Selects the response language for every web and API request.
 *
 * The locale is negotiated from the `Accept-Language` header against
 * `app.supported_locales`; a missing header or an unsupported language
 * falls back to `app.default_locale` (English). It is set unconditionally
 * on every request — never inherited from the previous one — so a locale
 * cannot leak between requests in a long-lived worker.
 *
 * Only human-readable copy follows the locale. Error codes, enum/status
 * values and JSON field names are language-neutral and never change.
 *
 * Registered as global middleware so that errors raised before routing
 * (404, 405, maintenance) are localized as well.
 */
final class SetLocale
{
    public function handle(Request $request, Closure $next): Response
    {
        $locale = self::negotiate($request);

        App::setLocale($locale);

        $response = $next($request);
        $response->headers->set('Content-Language', $locale);

        return $response;
    }

    public static function negotiate(Request $request): string
    {
        $default = (string) config('app.default_locale', 'en');

        if (! $request->headers->has('Accept-Language')) {
            return $default;
        }

        // Default first: Symfony returns the first entry when nothing matches.
        $supported = array_values(array_unique([
            $default,
            ...array_map('strval', (array) config('app.supported_locales', [])),
        ]));

        $preferred = $request->getPreferredLanguage($supported);

        return in_array($preferred, $supported, true) ? $preferred : $default;
    }
}
