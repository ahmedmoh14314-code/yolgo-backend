<?php

declare(strict_types=1);

namespace App\Providers;

use App\Mail\VerifyEmailMail;
use App\Notifications\Channels\FcmChannel;
use App\Services\Auth\GoogleIdTokenVerifier;
use App\Services\Auth\GoogleTokenVerifier;
use App\Services\Otp\LogOtpSender;
use App\Services\Otp\NullOtpSender;
use App\Services\Otp\OtpSenderContract;
use App\Services\Otp\WhatsAppN8nSender;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Queue\Events\JobProcessing;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Kreait\Firebase\Contract\Messaging;
use RuntimeException;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(OtpSenderContract::class, function ($app): OtpSenderContract {
            $driver = config('otp.driver');

            // phpdotenv coerces the literal string "null" (unquoted) into PHP
            // null when reading OTP_DRIVER from the environment, so we treat
            // null / empty / 'null' as the same "no delivery" sentinel.
            if ($driver === null || $driver === '' || $driver === 'null') {
                return new NullOtpSender;
            }

            return match ((string) $driver) {
                'log' => new LogOtpSender,
                'whatsapp_n8n' => new WhatsAppN8nSender(
                    webhookUrl: (string) config('otp.drivers.whatsapp_n8n.webhook_url', ''),
                    // Allow an http:// webhook only in local/testing; everywhere
                    // else the plaintext OTP must transit over TLS.
                    requireHttps: ! $app->environment(['local', 'testing']),
                ),
                default => throw new RuntimeException("Unknown OTP driver: {$driver}"),
            };
        });

        // Real Google ID-token verifier (google/auth). Resolved only on the
        // /auth/google route; tests bind a fake, so this closure never runs
        // in the suite.
        $this->app->bind(GoogleTokenVerifier::class, function (): GoogleTokenVerifier {
            return new GoogleIdTokenVerifier((string) config('services.google.client_id', ''));
        });
    }

    public function boot(): void
    {
        $this->assertSafeOtpDriverInProduction();
        $this->configureRateLimiters();
        $this->registerFcmChannel();
        $this->registerVerificationEmail();
        $this->resetLocaleBeforeQueuedJobs();
    }

    /**
     * A queue worker is a long-lived process: start every job from the
     * default locale so one job's language can never leak into the next.
     * Notifications and mailables still switch to their recipient's locale
     * themselves (see User::preferredLocale()).
     *
     * `sync` jobs are skipped: they run inline inside the caller's HTTP
     * request, and resetting there would switch the rest of that request's
     * response away from the language the client asked for.
     */
    private function resetLocaleBeforeQueuedJobs(): void
    {
        Queue::before(static function (JobProcessing $event): void {
            if ($event->connectionName === 'sync') {
                return;
            }

            App::setLocale((string) config('app.default_locale', 'en'));
        });
    }

    /**
     * Refuse to boot in production with OTP_DRIVER=log. LogOtpSender writes
     * the plaintext code to laravel.log — acceptable in local dev, a mass
     * OTP-disclosure vector in production. Failing fast at boot is louder and
     * safer than silently logging codes. ("null" is allowed: it means delivery
     * is intentionally disabled, not leaked.)
     */
    private function assertSafeOtpDriverInProduction(): void
    {
        if ($this->app->environment('production') && config('otp.driver') === 'log') {
            throw new RuntimeException(
                'OTP_DRIVER=log is forbidden in production (it writes OTP codes to the log). '
                .'Set OTP_DRIVER=whatsapp_n8n.'
            );
        }
    }

    /**
     * Register the custom 'fcm' notification channel so any
     * Notification class declaring it in via() resolves to our
     * FcmChannel (which sends via Firebase Cloud Messaging).
     */
    private function registerFcmChannel(): void
    {
        // Firebase is resolved lazily inside the channel: without credentials
        // (local development, before the owner configures FCM) pushes are
        // skipped with one warning instead of failing every notification.
        // A single channel instance is reused, so the check happens once.
        $this->app->singleton(FcmChannel::class, static fn ($app): FcmChannel => new FcmChannel(
            static fn () => $app->make(Messaging::class),
        ));

        Notification::extend('fcm', function ($app): FcmChannel {
            return $app->make(FcmChannel::class);
        });
    }

    private function registerVerificationEmail(): void
    {
        VerifyEmail::toMailUsing(
            static fn (object $notifiable, string $url): VerifyEmailMail => (new VerifyEmailMail($url))
                ->to($notifiable->routeNotificationFor('mail')),
        );
    }

    private function configureRateLimiters(): void
    {
        // auth: register + login. Tight to blunt credential stuffing and spam
        // signups. Keyed by IP and — for login — also by submitted email so
        // an attacker can't mask their attack across many targets from one IP.
        RateLimiter::for('auth', function (Request $request) {
            $email = (string) $request->input('email', '');

            return [
                Limit::perMinute(10)->by('ip:'.$request->ip()),
                Limit::perMinute(10)->by('email:'.$email),
            ];
        });

        // email-verification-send: prevents a logged-in user from spamming
        // verification emails. Keyed by user id so it can't be bypassed by
        // rotating IPs. Tight cap: 1 per minute, 5 per hour.
        RateLimiter::for('email-verification-send', function (Request $request) {
            $userId = (string) ($request->user()?->getAuthIdentifier() ?? 'anon');

            return [
                Limit::perMinute(1)->by('user:'.$userId),
                Limit::perHour(5)->by('user:'.$userId),
            ];
        });

        // profile-email-change: PATCH /me can change the email (delegated to
        // the same AuthService path as /me/email), which sends a verification
        // email. Throttle ONLY when the request actually changes the address,
        // so ordinary name/phone edits stay unthrottled. Same caps as
        // email-verification-send (1/min, 5/hr per user).
        RateLimiter::for('profile-email-change', function (Request $request) {
            $user = $request->user();
            $email = $request->input('email');
            $changingEmail = is_string($email)
                && $user !== null
                && strtolower(trim($email)) !== strtolower($user->email);

            if (! $changingEmail) {
                return Limit::none();
            }

            $userId = (string) $user->getAuthIdentifier();

            return [
                Limit::perMinute(1)->by('user:'.$userId),
                Limit::perHour(5)->by('user:'.$userId),
            ];
        });

        // otp-send: protects the OTP send endpoint from SMS pumping / WhatsApp
        // spam abuse. Keyed on phone (to blunt attacks against a specific
        // target) AND on IP (to blunt broad scans from one source). The
        // phone comes from the authenticated user, not from request input —
        // the actual route is behind auth:sanctum so $request->user() is
        // resolved before this closure runs.
        RateLimiter::for('otp-send', function (Request $request) {
            $phone = (string) ($request->user()?->phone ?? 'nophone');
            $ip = (string) ($request->ip() ?? 'unknown');

            return [
                Limit::perMinute(1)->by('phone:'.$phone),
                Limit::perHour(5)->by('phone:'.$phone),
                Limit::perMinute(10)->by('ip:'.$ip),
            ];
        });

        // otp-verify: protects against brute-forcing a 6-digit code.
        // Combined with the per-OTP attempt counter (enforced in OtpService
        // in PR C2) this gives layered defense: the OTP row stops guessing
        // after N attempts; the limiter stops sustained grinding from the
        // same phone even across multiple issued OTPs.
        RateLimiter::for('otp-verify', function (Request $request) {
            $phone = (string) ($request->user()?->phone ?? 'nophone');

            return [
                Limit::perMinutes(5, 5)->by('phone:'.$phone),
            ];
        });

        // authenticated: broad backstop applied to every authenticated route
        // group. Deliberately generous — the mobile client fans out several
        // reads per screen plus refetch-on-focus, so this must NOT bite normal
        // navigation; it only stops a runaway client/abuse loop. Keyed by user
        // id so it can't be evaded by rotating IPs, and so one user can't
        // exhaust another's budget. Per-endpoint abuse vectors get their own
        // tighter limiters below.
        RateLimiter::for('authenticated', function (Request $request) {
            $userId = (string) ($request->user()?->getAuthIdentifier() ?? 'anon');

            return [Limit::perMinute(120)->by('user:'.$userId)];
        });

        // chat-send: stricter cap on message sending. Every message stores a
        // row AND triggers an FCM push to the counterpart, so this is the main
        // spam/harassment vector flagged by the security audit. 30/min is far
        // above any human typing rate but kills automated flooding. Keyed by
        // the sender's user id.
        RateLimiter::for('chat-send', function (Request $request) {
            $userId = (string) ($request->user()?->getAuthIdentifier() ?? 'anon');

            return [Limit::perMinute(30)->by('user:'.$userId)];
        });

        // media-upload: stricter cap on photo uploads (profile + vehicle). Each
        // upload can carry up to ~5 MB → CPU/storage pressure if hammered.
        // 10/min per user covers legitimate "add several vehicle photos" while
        // blocking upload floods. Keyed by user id.
        RateLimiter::for('media-upload', function (Request $request) {
            $userId = (string) ($request->user()?->getAuthIdentifier() ?? 'anon');

            return [Limit::perMinute(10)->by('user:'.$userId)];
        });

        // report: filing a safety report opens/feeds a moderation case — a
        // weighty action, capped well below chat. 6/min blocks burst spam;
        // 50/day stops sustained report-bombing. Keyed by the reporter's id.
        RateLimiter::for('report', function (Request $request) {
            $userId = (string) ($request->user()?->getAuthIdentifier() ?? 'anon');

            return [
                Limit::perMinute(6)->by('user:'.$userId),
                Limit::perDay(50)->by('user:'.$userId),
            ];
        });

        // admin: broad backstop on every authenticated admin route. Generous
        // (admins page through tables + run bulk reads) but stops a runaway
        // client. Keyed by the admin's id (resolved by the `admin` guard).
        RateLimiter::for('admin', function (Request $request) {
            $adminId = (string) ($request->user()?->getAuthIdentifier() ?? 'anon');

            return [Limit::perMinute(120)->by('admin:'.$adminId)];
        });

        // admin-auth: tight cap on the admin login endpoint (Phase 1) to blunt
        // credential stuffing against the privileged surface. Keyed by IP and
        // by submitted email so one IP can't spread an attack across accounts.
        RateLimiter::for('admin-auth', function (Request $request) {
            $email = (string) $request->input('email', '');

            return [
                Limit::perMinute(5)->by('ip:'.$request->ip()),
                Limit::perMinute(5)->by('admin-email:'.$email),
            ];
        });
    }
}
