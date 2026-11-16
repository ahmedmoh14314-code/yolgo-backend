<?php

declare(strict_types=1);

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

final class EmailVerificationController extends Controller
{
    public function __construct(
        private readonly AuditLogger $auditLogger,
    ) {}

    /**
     * Dispatches the standard Laravel VerifyEmail notification. Idempotent
     * for already-verified users: returns 204 without sending anything.
     */
    public function send(Request $request): Response
    {
        /** @var User $user */
        $user = $request->user();

        if (! $user->hasVerifiedEmail()) {
            $user->sendEmailVerificationNotification();
        }

        return response()->noContent();
    }

    /**
     * Handles the signed verification URL from the email. The signature is
     * validated manually (not via the `signed` middleware) so the response
     * can be HTML, not JSON — the user lands here from a tap in their email
     * client, not from an API call.
     *
     * Every rejection path returns the same HTML error page so there is no
     * enumeration oracle.
     */
    public function verify(Request $request, int $id, string $hash): Response
    {
        if (! $request->hasValidSignature()) {
            return $this->htmlPage('error', 403);
        }

        /** @var User|null $user */
        $user = User::find($id);

        if ($user === null) {
            return $this->htmlPage('error', 403);
        }

        if (! hash_equals(sha1($user->getEmailForVerification()), $hash)) {
            return $this->htmlPage('error', 403);
        }

        if ($user->hasVerifiedEmail()) {
            return $this->htmlPage('already', 200);
        }

        $user->markEmailAsVerified();

        $this->auditLogger->record('trust.transition.user.email_verified', $user->id, $user->id);

        return $this->htmlPage('success', 200);
    }

    private function htmlPage(string $state, int $status): Response
    {
        [$title, $headline, $body, $color] = match ($state) {
            'success' => [
                __('auth.email_verification.success_title'),
                __('auth.email_verification.success_headline'),
                __('auth.email_verification.success_body'),
                '#2D6A4F',
            ],
            'already' => [
                __('auth.email_verification.already_title'),
                __('auth.email_verification.already_headline'),
                __('auth.email_verification.already_body'),
                '#2D6A4F',
            ],
            default => [
                __('auth.email_verification.invalid_title'),
                __('auth.email_verification.invalid_headline'),
                __('auth.email_verification.invalid_body'),
                '#B91C1C',
            ],
        };

        // Defense-in-depth: these values come from the fixed match() above (no
        // user input today), but escape the text interpolated into HTML so a
        // future editable string can never introduce markup/XSS. $color is a
        // hardcoded hex from the same closed set and is interpolated into CSS,
        // not HTML, so htmlspecialchars wouldn't be the right tool there — it
        // stays trusted-by-construction.
        $title = htmlspecialchars($title, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $headline = htmlspecialchars($headline, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $body = htmlspecialchars($body, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $lang = htmlspecialchars(str_replace('_', '-', app()->getLocale()), ENT_QUOTES | ENT_HTML5, 'UTF-8');

        $html = <<<HTML
<!doctype html>
<html lang="{$lang}" dir="ltr">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{$title}</title>
    <style>
        body { font-family: -apple-system, system-ui, sans-serif; background: #FBF9F5; color: #1B1C1A; margin: 0; padding: 2rem 1rem; display: flex; align-items: center; justify-content: center; min-height: 100vh; }
        .card { max-width: 420px; width: 100%; background: #fff; border-radius: 16px; padding: 2rem; box-shadow: 0 4px 16px rgba(0,0,0,0.06); text-align: center; }
        h1 { color: {$color}; font-size: 1.5rem; margin: 0 0 1rem; }
        p { font-size: 1rem; line-height: 1.7; margin: 0; color: #404944; }
    </style>
</head>
<body>
    <div class="card">
        <h1>{$headline}</h1>
        <p>{$body}</p>
    </div>
</body>
</html>
HTML;

        return new Response($html, $status, [
            'Content-Type' => 'text/html; charset=UTF-8',
            // This page has no scripts and loads no external resources; lock it
            // down so an injected string (defense-in-depth) can't execute or
            // exfiltrate. inline styles only.
            'Content-Security-Policy' => "default-src 'none'; style-src 'unsafe-inline'; base-uri 'none'; form-action 'none'",
            'X-Content-Type-Options' => 'nosniff',
            'Referrer-Policy' => 'no-referrer',
            'X-Frame-Options' => 'DENY',
        ]);
    }
}
