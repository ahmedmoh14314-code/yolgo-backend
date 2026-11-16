<?php

declare(strict_types=1);

namespace App\Services\Admin;

use App\Models\AdminUser;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Owns the admin-account lifecycle: list, create, role/active updates, and
 * force-logout (token revocation). Keeps AdminsController thin — every rule,
 * transaction and audit row lives here.
 *
 * Two invariants enforced regardless of input:
 *   - Self-protection: an admin may NOT demote or disable their own account
 *     (would let a super_admin lock the platform out of admin management).
 *   - Disabling an admin is only checked at login, so a disable here also
 *     revokes the target's live tokens — the off switch takes effect at once.
 */
final class AdminManagementService
{
    private const PAGE_SIZE = 15;

    public function __construct(
        private readonly AdminAuditLogger $audit,
    ) {}

    public function paginate(): LengthAwarePaginator
    {
        return AdminUser::query()
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate(self::PAGE_SIZE);
    }

    /**
     * Create a new admin account. Password is hashed by the model's `hashed`
     * cast. Audits `admin.created` with non-PII context only.
     *
     * @param  array<string, mixed>  $data  validated StoreAdminRequest payload
     */
    public function create(AdminUser $actor, array $data, ?string $ip = null): AdminUser
    {
        $admin = DB::transaction(function () use ($data): AdminUser {
            return AdminUser::create([
                'first_name' => $data['first_name'],
                'last_name' => $data['last_name'],
                'email' => $data['email'],
                'password' => $data['password'], // hashed by the model cast
                'role' => $data['role'],
                'is_active' => $data['is_active'] ?? true,
            ]);
        });

        $this->audit->record(
            actor: $actor,
            action: 'admin.created',
            targetType: 'admin',
            targetId: (int) $admin->getKey(),
            metadata: ['role' => $admin->role, 'is_active' => $admin->is_active],
            ip: $ip,
        );

        return $admin;
    }

    /**
     * Update a target admin's role and/or active flag. Enforces self-protection,
     * revokes tokens when disabling, and writes exactly one audit row when
     * something actually changed (`admin.disabled` when switched off, otherwise
     * `admin.updated`). A no-op call (same values) succeeds without auditing.
     *
     * @param  array<string, mixed>  $data  validated UpdateAdminRequest payload
     */
    public function update(AdminUser $actor, AdminUser $target, array $data, ?string $ip = null): AdminUser
    {
        $this->guardSelf($actor, $target, $data);

        $changes = [];
        if (array_key_exists('role', $data) && $data['role'] !== $target->role) {
            $changes['role'] = $data['role'];
        }
        if (array_key_exists('is_active', $data) && (bool) $data['is_active'] !== $target->is_active) {
            $changes['is_active'] = (bool) $data['is_active'];
        }

        if ($changes === []) {
            return $target; // nothing to do — don't write a hollow audit row
        }

        $disabling = ($changes['is_active'] ?? null) === false;

        DB::transaction(function () use ($target, $changes, $disabling): void {
            $target->forceFill($changes)->save();

            // is_active is only honoured at login, so killing live tokens makes
            // the disable effective immediately (next request → 401).
            if ($disabling) {
                $target->tokens()->delete();
            }
        });

        $this->audit->record(
            actor: $actor,
            action: $disabling ? 'admin.disabled' : 'admin.updated',
            targetType: 'admin',
            targetId: (int) $target->getKey(),
            metadata: $changes,
            ip: $ip,
        );

        return $target->refresh();
    }

    /**
     * Revoke all of the target admin's Sanctum tokens (force every session to
     * re-authenticate). The account itself is untouched — only the sessions.
     * Audits `admin.force_logout`.
     */
    public function forceLogout(AdminUser $actor, AdminUser $target, ?string $ip = null): void
    {
        $revoked = DB::transaction(fn (): int => $target->tokens()->delete());

        $this->audit->record(
            actor: $actor,
            action: 'admin.force_logout',
            targetType: 'admin',
            targetId: (int) $target->getKey(),
            metadata: ['tokens_revoked' => $revoked],
            ip: $ip,
        );
    }

    /**
     * Block an admin from demoting or disabling THEIR OWN account. Setting the
     * same values (a no-op) is allowed; only an actual self-demotion or
     * self-disable is rejected (422 via the validation envelope).
     *
     * @param  array<string, mixed>  $data
     */
    private function guardSelf(AdminUser $actor, AdminUser $target, array $data): void
    {
        if (! $actor->is($target)) {
            return;
        }

        if (array_key_exists('role', $data) && $data['role'] !== $actor->role) {
            throw ValidationException::withMessages([
                'role' => __('admin.errors.cannot_change_own_role'),
            ]);
        }

        if (array_key_exists('is_active', $data) && (bool) $data['is_active'] === false) {
            throw ValidationException::withMessages([
                'is_active' => __('admin.errors.cannot_disable_self'),
            ]);
        }
    }
}
