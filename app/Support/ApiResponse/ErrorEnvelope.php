<?php

declare(strict_types=1);

namespace App\Support\ApiResponse;

use Illuminate\Http\JsonResponse;

/**
 * Single source of truth for building the project's error response envelope.
 *
 * Shape (see .claude/rules/api-contract.md):
 *
 * {
 *   "error": {
 *     "code": "machine_readable",
 *     "message": "Human-readable message in the request locale",
 *     "reason": "trip_edit_window_closed",                          // optional, stable
 *     "details": [{"field": "...", "code": "...", "message": "..."}]  // optional
 *   }
 * }
 */
final class ErrorEnvelope
{
    /**
     * @param  array<int, array{field: string, code: string, message: string}>  $details
     */
    public static function make(
        string $code,
        string $message,
        int $status,
        array $details = [],
        ?string $reason = null,
    ): JsonResponse {
        $payload = [
            'error' => [
                'code' => $code,
                'message' => $message,
            ],
        ];

        if ($reason !== null) {
            $payload['error']['reason'] = $reason;
        }

        if ($details !== []) {
            $payload['error']['details'] = $details;
        }

        return new JsonResponse($payload, $status);
    }
}
