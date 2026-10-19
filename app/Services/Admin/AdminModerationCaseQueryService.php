<?php

declare(strict_types=1);

namespace App\Services\Admin;

use App\Http\Requests\Admin\AdminModerationCaseIndexRequest;
use App\Models\ModerationCase;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

/**
 * Builds the moderation-case queue read model. All filtering lives here so the
 * controller stays thin and the resource only formats. The subject entity is
 * NOT resolved on the list (the row carries subject_type + id); detail loads it.
 */
final class AdminModerationCaseQueryService
{
    private const PAGE_SIZE = 15;

    /** @var array<string, array{0: string, 1: string}> */
    private const SORTS = [
        'created_at' => ['created_at', 'asc'],
        '-created_at' => ['created_at', 'desc'],
        'id' => ['id', 'asc'],
        '-id' => ['id', 'desc'],
    ];

    public function paginate(AdminModerationCaseIndexRequest $request): LengthAwarePaginator
    {
        // Light list: opener + assignee names for display.
        $query = ModerationCase::query()->with([
            'openedByAdmin:id,first_name,last_name',
            'assignedAdmin:id,first_name,last_name',
        ]);

        if ($request->filled('q')) {
            $pattern = '%'.$this->escapeLike((string) $request->input('q')).'%';
            // ESCAPE '!' is honoured by MySQL (prod) + SQLite (tests), so a
            // literal % or _ in the term can't act as a wildcard.
            $query->whereRaw("summary LIKE ? ESCAPE '!'", [$pattern]);
        }

        foreach (['status', 'category', 'source', 'subject_type'] as $exact) {
            if ($request->filled($exact)) {
                $query->where($exact, $request->input($exact));
            }
        }

        if ($request->filled('subject_id')) {
            $query->where('subject_id', (int) $request->input('subject_id'));
        }

        if ($request->filled('created_from')) {
            $query->whereDate('created_at', '>=', $request->date('created_from'));
        }
        if ($request->filled('created_to')) {
            $query->whereDate('created_at', '<=', $request->date('created_to'));
        }

        // Default: newest first. The FormRequest `in:` rule already 422s junk.
        [$column, $direction] = self::SORTS[(string) $request->input('sort')] ?? self::SORTS['-created_at'];
        $query->orderBy($column, $direction);

        return $query->paginate(self::PAGE_SIZE);
    }

    /**
     * Load one case for the detail endpoint. findOrFail() lets the existing 404
     * not_found envelope handle a missing id. The subject (user|trip) is
     * referenced by its alias + id; resolving the subject entity itself is a
     * later slice.
     */
    public function detail(int $id): ModerationCase
    {
        return ModerationCase::query()
            ->with([
                'openedByAdmin:id,first_name,last_name',
                'assignedAdmin:id,first_name,last_name',
                'actions.performedByAdmin:id,first_name,last_name',
                'notes.author:id,first_name,last_name',
                'reports.reporter:id,first_name,last_name',
            ])
            ->findOrFail($id);
    }

    /**
     * Escape LIKE wildcards using '!' so a literal % or _ in the search term
     * matches literally instead of acting as a wildcard.
     */
    private function escapeLike(string $value): string
    {
        return str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $value);
    }
}
