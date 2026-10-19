<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Exceptions\IdempotencyConflictException;
use Closure;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;

/**
 * Idempotency guard for state-changing endpoints.
 *
 *  - GET/HEAD/OPTIONS pass through.
 *  - POST/PUT/PATCH/DELETE require an Idempotency-Key by default. Routes may
 *    opt into compatibility mode, where requests without a key pass through.
 *  - The cache key is scoped by authenticated user id when present, else IP.
 *    Different users with the same Idempotency-Key do NOT collide.
 *  - A per-key cache lock serializes the first execution and concurrent retry.
 *  - On cache hit with the same method, URI, and body: returns the response
 *    bit-for-bit without re-executing the handler.
 *  - Reusing a key for a different request throws
 *    IdempotencyConflictException → 409 idempotency_conflict.
 *  - Completed responses expire after config('idempotency.ttl_hours').
 */
final class EnsureIdempotency
{
    private const WRITE_METHODS = ['POST', 'PUT', 'PATCH', 'DELETE'];

    private const LOCK_SECONDS = 30;

    private const LOCK_WAIT_SECONDS = 10;

    public function handle(Request $request, Closure $next, string $mode = 'required'): Response
    {
        if (! in_array($request->method(), self::WRITE_METHODS, true)) {
            return $next($request);
        }

        $key = $request->headers->get('Idempotency-Key');
        if ($key === null || $key === '') {
            if ($mode === 'optional') {
                return $next($request);
            }

            throw ValidationException::withMessages([
                'Idempotency-Key' => ['رأس Idempotency-Key مطلوب لهذه العملية.'],
            ]);
        }

        $scope = $this->scopeFor($request);
        $requestHash = hash('sha256', implode("\n", [
            $request->method(),
            $request->getRequestUri(),
            (string) $request->getContent(),
        ]));
        $cacheKey = "idempotency:{$scope}:{$key}";
        $lockKey = 'idempotency-lock:'.hash('sha256', $cacheKey);
        $cache = $this->cache();

        try {
            return $cache->lock($lockKey, self::LOCK_SECONDS)
                ->block(self::LOCK_WAIT_SECONDS, function () use ($cache, $cacheKey, $requestHash, $next, $request): Response {
                    $cached = $cache->get($cacheKey);

                    if (is_array($cached)) {
                        if (! hash_equals((string) ($cached['request_hash'] ?? ''), $requestHash)) {
                            throw new IdempotencyConflictException(
                                'Idempotency-Key reused with a different request.'
                            );
                        }

                        return $this->replayFromCache($cached);
                    }

                    /** @var Response $response */
                    $response = $next($request);

                    $cache->put(
                        $cacheKey,
                        [
                            'request_hash' => $requestHash,
                            'status' => $response->getStatusCode(),
                            'content' => $response->getContent(),
                            'content_type' => $response->headers->get('Content-Type', 'application/json'),
                        ],
                        now()->addHours($this->ttlHours()),
                    );

                    return $response;
                });
        } catch (LockTimeoutException) {
            throw new IdempotencyConflictException(
                'An identical request with this Idempotency-Key is still processing.'
            );
        }
    }

    private function scopeFor(Request $request): string
    {
        $user = $request->user();
        if ($user !== null) {
            return 'user:'.$user->getAuthIdentifier();
        }

        return 'ip:'.($request->ip() ?? 'unknown');
    }

    private function ttlHours(): int
    {
        return (int) config('idempotency.ttl_hours', 24);
    }

    private function cache()
    {
        $store = config('idempotency.store');

        return $store !== null && $store !== ''
            ? Cache::store($store)
            : Cache::store();
    }

    /**
     * @param  array{request_hash: string, status: int, content: string|false, content_type: string}  $cached
     */
    private function replayFromCache(array $cached): Response
    {
        return new Response(
            (string) $cached['content'],
            (int) $cached['status'],
            ['Content-Type' => $cached['content_type']],
        );
    }
}
