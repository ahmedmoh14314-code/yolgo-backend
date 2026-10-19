<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Requests\StoreReportRequest;
use App\Http\Resources\ReportResource;
use App\Services\Report\ReportSubmissionService;
use Illuminate\Http\JsonResponse;

/**
 * In-app reporting (mobile). A signed-in user files a report against a user or a
 * trip; the service auto-attaches it to (or opens) a moderation case. Read/triage
 * lives entirely on the admin side — this controller only produces.
 */
class ReportController extends Controller
{
    public function store(StoreReportRequest $request, ReportSubmissionService $reports): JsonResponse
    {
        $data = $request->validated();

        $report = $reports->submit(
            reporter: $request->user(),
            subjectType: $data['subject_type'],
            subjectId: (int) $data['subject_id'],
            category: $data['category'],
            reason: $data['reason'],
        );

        return ReportResource::make($report)
            ->response()
            ->setStatusCode(201);
    }
}
