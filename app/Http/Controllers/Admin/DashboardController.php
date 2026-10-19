<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\Admin\AdminDashboardService;
use Illuminate\Http\JsonResponse;

class DashboardController extends Controller
{
    /**
     * GET /v1/admin/dashboard/stats — top-line counts for the dashboard shell.
     */
    public function stats(AdminDashboardService $service): JsonResponse
    {
        return new JsonResponse(['data' => $service->stats()]);
    }
}
