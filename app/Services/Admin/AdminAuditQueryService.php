<?php

declare(strict_types=1);

namespace App\Services\Admin;

use App\Http\Requests\Admin\AdminAuditIndexRequest;
use App\Models\AdminAuditLog;
use App\Models\AdminUser;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

/**
 * Builds the read-only admin audit-trail list. All filtering + the per-role
 * visibility scope live here (the controller stays thin, the resource only
 * formats).
 *
 * Role scope (locked): a super_admin sees every row; a moderator sees ONLY the
 * rows they authored. The moderator scope is applied unconditionally and
 * overrides any admin_id filter — a moderator can never read another admin's
 * trail.
 */
final class AdminAuditQueryService
{
    private const PAGE_SIZE = 15;

    /** Whitelisted sort param => [column, direction]. */
    private const SORTS = [
        'created_at' => ['created_at', 'asc'],
        '-created_at' => ['created_at', 'desc'],
        'id' => ['id', 'asc'],
        '-id' => ['id', 'desc'],
    ];

    public function paginate(AdminAuditIndexRequest $request, AdminUser $actor): LengthAwarePaginator
    {
        $query = AdminAuditLog::query()->with('admin:id,first_name,last_name');

        if (! $actor->isSuperAdmin()) {
            // Hard scope — ignores any admin_id the moderator passes.
            $query->where('admin_id', $actor->getKey());
        } elseif ($request->filled('admin_id')) {
            $query->where('admin_id', (int) $request->input('admin_id'));
        }

        if ($request->filled('action')) {
            $query->where('action', $request->input('action'));
        }

        if ($request->filled('target_type')) {
            $query->where('target_type', $request->input('target_type'));
        }

        if ($request->filled('created_from')) {
            $query->whereDate('created_at', '>=', $request->date('created_from'));
        }
        if ($request->filled('created_to')) {
            $query->whereDate('created_at', '<=', $request->date('created_to'));
        }

        // Default: newest first. The FormRequest `in:` rule 422s junk; the ?? is
        // a defensive fallback only.
        [$column, $direction] = self::SORTS[(string) $request->input('sort')] ?? self::SORTS['-created_at'];
        $query->orderBy($column, $direction);
        if ($column !== 'id') {
            // Deterministic tie-break for same-timestamp rows.
            $query->orderBy('id', $direction);
        }

        return $query->paginate(self::PAGE_SIZE);
    }
}
