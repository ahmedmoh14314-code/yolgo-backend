<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\AdminAuditIndexRequest;
use App\Http\Resources\Admin\AdminAuditLogResource;
use App\Models\AdminUser;
use App\Services\Admin\AdminAuditQueryService;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/**
 * Read-only admin audit-trail viewer. Available to BOTH roles, but
 * AdminAuditQueryService scopes a moderator to their own rows. Thin — all query
 * + scoping work lives in the service.
 */
class AuditController extends Controller
{
    public function __construct(
        private readonly AdminAuditQueryService $audit,
    ) {}

    public function index(AdminAuditIndexRequest $request): AnonymousResourceCollection
    {
        /** @var AdminUser $actor */
        $actor = $request->user();

        return AdminAuditLogResource::collection($this->audit->paginate($request, $actor));
    }
}
