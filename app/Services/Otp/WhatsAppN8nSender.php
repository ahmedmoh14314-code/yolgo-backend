<?php

declare(strict_types=1);

namespace App\Services\Otp;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Production-intent OTP driver: POSTs the phone+code pair to an n8n webhook
 * that owns the actual WhatsApp Business Cloud API call.
 *
 * Intentionally thin: this class knows nothing about WhatsApp template IDs,
 * Meta API auth, or any other provider internals. The payload shape is the
 * project's stable contract with the n8n workflow, not with WhatsApp itself.
 * If that contract changes, only this file changes.
 *
 * Fails fast at CONSTRUCTION time if the webhook URL is empty (or not https
 * when required) — misconfigured environments crash on boot, not silently at
 * send time. The OTP code transits in the POST body, so plaintext http would
 * expose it on the wire; `requireHttps` is true everywhere except local/testing
 * (the caller in AppServiceProvider decides based on the environment).
 */
final class WhatsAppN8nSender implements OtpSenderContract
{
    public function __construct(
        private readonly string $webhookUrl,
        bool $requireHttps = true,
    ) {
        if (trim($this->webhookUrl) === '') {
            throw new RuntimeException(
                'WhatsAppN8nSender requires a non-empty webhook URL. '
                .'Set OTP_WHATSAPP_N8N_WEBHOOK_URL or change OTP_DRIVER.'
            );
        }

        if ($requireHttps && ! str_starts_with(strtolower(trim($this->webhookUrl)), 'https://')) {
            throw new RuntimeException(
                'WhatsAppN8nSender requires an https:// webhook URL outside local/testing '
                .'(the OTP code is sent in the request body). '
                .'Set OTP_WHATSAPP_N8N_WEBHOOK_URL to an https URL.'
            );
        }
    }

    public function send(string $phone, string $code): void
    {
        try {
            $response = Http::timeout(10)
                ->acceptJson()
                ->asJson()
                ->post($this->webhookUrl, [
                    'phone' => $phone,
                    'code' => $code,
                ]);
        } catch (ConnectionException $e) {
            // Re-wrap as a generic provider error — no connection details leak.
            throw new RuntimeException('OTP delivery failed: provider unreachable.');
        }

        if (! $response->successful()) {
            throw new RuntimeException('OTP delivery failed: provider returned an error.');
        }
    }
}
