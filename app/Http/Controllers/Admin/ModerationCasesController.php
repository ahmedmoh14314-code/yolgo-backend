<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\AdminModerationCaseIndexRequest;
use App\Http\Requests\Admin\AssignCaseRequest;
use App\Http\Requests\Admin\CancelTripRequest;
use App\Http\Requests\Admin\CloseCaseRequest;
use App\Http\Requests\Admin\StoreCaseNoteRequest;
use App\Http\Requests\Admin\StoreModerationCaseRequest;
use App\Http\Requests\Admin\SuspendUserRequest;
use App\Http\Resources\Admin\AdminModerationCaseListResource;
use App\Http\Resources\Admin\AdminModerationCaseResource;
use App\Models\AdminUser;
use App\Models\ModerationCase;
use App\Services\Admin\AdminModerationCaseQueryService;
use App\Services\Admin\ModerationCaseActionService;
use App\Services\Admin\ModerationCaseNoteService;
use App\Services\Admin\ModerationCaseService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/**
 * Moderation cases — the moderator work queue (Phase 3 reports workflow,
 * Slice 1). Read the queue, read one case, and OPEN a case (intake).
 * Triage/resolve and linking external reports land in later slices. Thin:
 * query/write logic in services.
 */
class ModerationCasesController extends Controller
{
    public function __construct(
        private readonly AdminModerationCaseQueryService $query,
        private readonly ModerationCaseService $service,
        private readonly ModerationCaseActionService $actions,
        private readonly ModerationCaseNoteService $notes,
    ) {}

    public function index(AdminModerationCaseIndexRequest $request): AnonymousResourceCollection
    {
        return AdminModerationCaseListResource::collection($this->query->paginate($request));
    }

    public function store(StoreModerationCaseRequest $request): JsonResponse
    {
        /** @var AdminUser $actor */
        $actor = $request->user();

        $case = $this->service->open(
            actor: $actor,
            subjectType: (string) $request->validated('subject_type'),
            subjectId: (int) $request->validated('subject_id'),
            category: (string) $request->validated('category'),
            summary: (string) $request->validated('summary'),
            source: (string) ($request->validated('source') ?? ModerationCase::SOURCE_PROACTIVE),
            ip: $request->ip(),
        );

        return (new AdminModerationCaseResource($case))->response()->setStatusCode(201);
    }

    public function show(int $id): AdminModerationCaseResource
    {
        // detail() findOrFail()s -> the existing 404 not_found envelope.
        return new AdminModerationCaseResource($this->query->detail($id));
    }

    /**
     * Suspend the case's subject user — reuses SuspendUserService (no duplicated
     * logic) and records the action on the case. Returns the refreshed case
     * detail incl. the updated actions ledger.
     */
    public function suspendSubject(SuspendUserRequest $request, int $id): AdminModerationCaseResource
    {
        $case = ModerationCase::findOrFail($id);
        /** @var AdminUser $actor */
        $actor = $request->user();

        $this->actions->suspendSubject(
            actor: $actor,
            case: $case,
            reason: (string) $request->validated('reason'),
            until: $request->date('until'),
            note: $request->validated('note'),
            ip: $request->ip(),
        );

        return new AdminModerationCaseResource($this->query->detail($id));
    }

    /**
     * Cancel the case's subject trip — reuses TripService's cancellation
     * mechanics (no duplicated logic) and records the action on the case.
     */
    public function cancelTripSubject(CancelTripRequest $request, int $id): AdminModerationCaseResource
    {
        $case = ModerationCase::findOrFail($id);
        /** @var AdminUser $actor */
        $actor = $request->user();

        $this->actions->cancelSubjectTrip(
            actor: $actor,
            case: $case,
            reason: (string) $request->validated('reason'),
            ip: $request->ip(),
        );

        return new AdminModerationCaseResource($this->query->detail($id));
    }

    /**
     * Resolve the case (close after acting). Reuses the case-action service; the
     * status change + action + audit happen there.
     */
    public function resolveCase(CloseCaseRequest $request, int $id): AdminModerationCaseResource
    {
        $case = ModerationCase::findOrFail($id);
        /** @var AdminUser $actor */
        $actor = $request->user();

        $this->actions->resolveCase(
            actor: $actor,
            case: $case,
            reason: (string) $request->validated('reason'),
            ip: $request->ip(),
        );

        return new AdminModerationCaseResource($this->query->detail($id));
    }

    /**
     * Dismiss the case (close without action). Reuses the case-action service.
     */
    public function dismissCase(CloseCaseRequest $request, int $id): AdminModerationCaseResource
    {
        $case = ModerationCase::findOrFail($id);
        /** @var AdminUser $actor */
        $actor = $request->user();

        $this->actions->dismissCase(
            actor: $actor,
            case: $case,
            reason: (string) $request->validated('reason'),
            ip: $request->ip(),
        );

        return new AdminModerationCaseResource($this->query->detail($id));
    }

    /**
     * Start reviewing the case — move it from open to investigating. Reuses the
     * case-action service (the transition + action + audit happen there). No body.
     */
    public function investigate(Request $request, int $id): AdminModerationCaseResource
    {
        $case = ModerationCase::findOrFail($id);
        /** @var AdminUser $actor */
        $actor = $request->user();

        $this->actions->markInvestigating(
            actor: $actor,
            case: $case,
            ip: $request->ip(),
        );

        return new AdminModerationCaseResource($this->query->detail($id));
    }

    /**
     * Add an internal note to the case (append-only). Returns the refreshed case
     * detail incl. the notes.
     */
    public function storeNote(StoreCaseNoteRequest $request, int $id): AdminModerationCaseResource
    {
        $case = ModerationCase::findOrFail($id);
        /** @var AdminUser $actor */
        $actor = $request->user();

        $this->notes->add($actor, $case, (string) $request->validated('body'), $request->ip());

        return new AdminModerationCaseResource($this->query->detail($id));
    }

    /**
     * Assign the case to an admin — to the acting admin by default, or to
     * `assignee_id` if provided. Returns the refreshed case detail.
     */
    public function assign(AssignCaseRequest $request, int $id): AdminModerationCaseResource
    {
        $case = ModerationCase::findOrFail($id);
        /** @var AdminUser $actor */
        $actor = $request->user();

        $assigneeId = $request->validated('assignee_id');
        $assignee = $assigneeId === null ? $actor : AdminUser::findOrFail((int) $assigneeId);

        $this->actions->assign($actor, $case, $assignee, $request->ip());

        return new AdminModerationCaseResource($this->query->detail($id));
    }

    /**
     * Clear the case's assignment. Returns the refreshed case detail.
     */
    public function unassign(Request $request, int $id): AdminModerationCaseResource
    {
        $case = ModerationCase::findOrFail($id);
        /** @var AdminUser $actor */
        $actor = $request->user();

        $this->actions->unassign($actor, $case, $request->ip());

        return new AdminModerationCaseResource($this->query->detail($id));
    }
}
