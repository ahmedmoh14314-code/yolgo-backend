<?php

declare(strict_types=1);

use Illuminate\Routing\Route;
use Illuminate\Support\Facades\Route as RouteFacade;

it('protects booking and trip transitions with backward-compatible idempotency', function (string $method, string $uri) {
    /** @var Route|null $route */
    $route = collect(RouteFacade::getRoutes()->getRoutes())
        ->first(fn (Route $candidate): bool => $candidate->uri() === $uri
            && in_array($method, $candidate->methods(), true));

    expect($route)->not->toBeNull();
    expect($route->middleware())->toContain('idempotency:optional');
})->with([
    'accept booking' => ['POST', 'v1/seat-requests/{id}/accept'],
    'reject booking' => ['POST', 'v1/seat-requests/{id}/reject'],
    'cancel booking' => ['POST', 'v1/seat-requests/{id}/cancel'],
    'cancel trip' => ['POST', 'v1/trips/{id}/cancel'],
    'start trip' => ['POST', 'v1/trips/{id}/start'],
    'complete trip' => ['POST', 'v1/trips/{id}/complete'],
    'update trip' => ['PATCH', 'v1/trips/{id}'],
]);
