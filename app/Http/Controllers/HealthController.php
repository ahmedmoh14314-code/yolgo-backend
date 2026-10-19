<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

final class HealthController extends Controller
{
    public function show(): JsonResponse
    {
        try {
            DB::selectOne('select 1');
        } catch (Throwable $exception) {
            Log::warning('Health readiness check failed.', [
                'dependency' => 'database',
                'exception' => $exception::class,
            ]);

            return new JsonResponse([
                'data' => [
                    'status' => 'unavailable',
                ],
            ], 503);
        }

        return new JsonResponse([
            'data' => [
                'status' => 'ok',
                'time' => now()->toIso8601String(),
                'version' => config('app.version', '0.1.0'),
            ],
        ]);
    }
}
