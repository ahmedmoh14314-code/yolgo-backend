<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\AdminUser;
use App\Models\ModerationCase;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ModerationCase>
 */
class ModerationCaseFactory extends Factory
{
    protected $model = ModerationCase::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        // Factories bypass $fillable, so the non-fillable status / opener can be
        // set here directly. Subject defaults to a freshly-created user.
        return [
            'subject_type' => ModerationCase::SUBJECT_USER,
            'subject_id' => User::factory(),
            'category' => fake()->randomElement(ModerationCase::CATEGORIES),
            'summary' => fake()->sentence(),
            'source' => fake()->randomElement(ModerationCase::SOURCES),
            'status' => ModerationCase::STATUS_OPEN,
            'opened_by_admin_id' => AdminUser::factory(),
        ];
    }
}
