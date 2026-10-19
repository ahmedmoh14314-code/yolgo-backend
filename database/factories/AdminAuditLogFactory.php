<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\AdminAuditLog;
use App\Models\AdminUser;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<AdminAuditLog>
 */
class AdminAuditLogFactory extends Factory
{
    protected $model = AdminAuditLog::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'admin_id' => AdminUser::factory(),
            'action' => 'user.suspended',
            'target_type' => 'user',
            'target_id' => fake()->numberBetween(1, 9999),
            'metadata' => null,
            'ip_address' => fake()->ipv4(),
            'created_at' => now(),
        ];
    }
}
