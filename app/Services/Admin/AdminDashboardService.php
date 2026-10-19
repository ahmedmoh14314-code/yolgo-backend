<?php

declare(strict_types=1);

namespace App\Services\Admin;

use App\Models\AdminAuditLog;
use App\Models\ModerationCase;
use App\Models\Trip;
use App\Models\User;
use Illuminate\Support\Carbon;

/**
 * Counts + lightweight analytics for the admin dashboard. Still cheap — a
 * handful of indexed aggregate queries (never N+1): top-line user/trip counts,
 * the moderation case funnel, the active-suspension count, a 14-day admin
 * activity series, and the most recent admin actions.
 */
final class AdminDashboardService
{
    private const ACTIVITY_DAYS = 14;

    private const RECENT_ACTIONS = 8;

    /**
     * @return array<string, mixed>
     */
    public function stats(): array
    {
        $casesByStatus = $this->casesByStatus();
        $userCounts = User::query()
            ->selectRaw(
                'COUNT(*) AS users_count,
                 SUM(CASE WHEN account_type = ? THEN 1 ELSE 0 END) AS drivers_count,
                 SUM(CASE WHEN account_type = ? THEN 1 ELSE 0 END) AS riders_count',
                ['driver', 'rider'],
            )
            ->first();

        $today = today()->startOfDay();

        return [
            'users_count' => (int) $userCounts->users_count,
            'drivers_count' => (int) $userCounts->drivers_count,
            'riders_count' => (int) $userCounts->riders_count,
            // Non-terminal trips — the ones that still matter operationally.
            'active_trips_count' => Trip::whereIn('status', [
                Trip::STATUS_PUBLISHED,
                Trip::STATUS_FULL,
                Trip::STATUS_IN_PROGRESS,
            ])->count(),
            // Trips DEPARTING today (the day's activity to watch), in the app
            // timezone — NOT "created today".
            'trips_today_count' => Trip::where('departure_at', '>=', $today)
                ->where('departure_at', '<', $today->copy()->addDay())
                ->count(),

            // --- Trust & Safety analytics ---
            'open_cases' => $casesByStatus[ModerationCase::STATUS_OPEN],
            'investigating_cases' => $casesByStatus[ModerationCase::STATUS_INVESTIGATING],
            'suspended_users' => $this->activeSuspensionsCount(),
            'cases_by_status' => $casesByStatus,
            'actions_last_14_days' => $this->activitySeries(),
            'recent_actions' => $this->recentActions(),
        ];
    }

    /**
     * Case count per status, every status present (0 when none) so the client
     * can render a stable breakdown.
     *
     * @return array<string, int>
     */
    private function casesByStatus(): array
    {
        $counts = ModerationCase::query()
            ->selectRaw('status, COUNT(*) as aggregate')
            ->groupBy('status')
            ->pluck('aggregate', 'status');

        $out = [];
        foreach (ModerationCase::STATUSES as $status) {
            $out[$status] = (int) ($counts[$status] ?? 0);
        }

        return $out;
    }

    /**
     * Mirrors User::isSuspended() in SQL: suspended_at set AND the suspension is
     * permanent (suspended_until null) or still in the future. A lapsed
     * temporary suspension is not counted.
     */
    private function activeSuspensionsCount(): int
    {
        return User::whereNotNull('suspended_at')
            ->where(function ($q): void {
                $q->whereNull('suspended_until')->orWhere('suspended_until', '>', now());
            })
            ->count();
    }

    /**
     * Admin-action counts per calendar day for the last ACTIVITY_DAYS days,
     * oldest -> newest, zero-filled so every day is present (ready for a chart).
     *
     * @return list<array{date: string, count: int}>
     */
    private function activitySeries(): array
    {
        $start = today()->subDays(self::ACTIVITY_DAYS - 1);

        $counts = AdminAuditLog::query()
            ->where('created_at', '>=', $start->copy()->startOfDay())
            ->selectRaw('DATE(created_at) as day, COUNT(*) as aggregate')
            ->groupBy('day')
            ->pluck('aggregate', 'day');

        $series = [];
        for ($i = 0; $i < self::ACTIVITY_DAYS; $i++) {
            $date = $start->copy()->addDays($i)->toDateString();
            $series[] = ['date' => $date, 'count' => (int) ($counts[$date] ?? 0)];
        }

        return $series;
    }

    /**
     * The most recent admin actions, newest first. Compact + non-PII (no
     * metadata blob): who, what, against which entity, when.
     *
     * @return list<array{id: int, admin_full_name: string|null, action: string, target_type: string, target_id: int, created_at: string|null}>
     */
    private function recentActions(): array
    {
        return AdminAuditLog::query()
            ->with('admin:id,first_name,last_name')
            ->latest('id')
            ->limit(self::RECENT_ACTIONS)
            ->get()
            ->map(fn (AdminAuditLog $log): array => [
                'id' => (int) $log->id,
                'admin_full_name' => $log->admin?->fullName(),
                'action' => $log->action,
                'target_type' => $log->target_type,
                'target_id' => (int) $log->target_id,
                'created_at' => $log->created_at instanceof Carbon ? $log->created_at->toIso8601String() : null,
            ])
            ->all();
    }
}
