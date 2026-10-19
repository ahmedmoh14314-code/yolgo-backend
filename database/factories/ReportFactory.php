<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\ModerationCase;
use App\Models\Report;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Report>
 */
class ReportFactory extends Factory
{
    protected $model = Report::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        // A user-sourced report by default: a real reporter feeding a fresh case.
        // Category/subject vocabulary is kept canonical on ModerationCase.
        return [
            'moderation_case_id' => ModerationCase::factory(),
            'source' => Report::SOURCE_USER,
            'reporter_id' => User::factory(),
            'subject_type' => ModerationCase::SUBJECT_USER,
            'subject_id' => User::factory(),
            'category' => fake()->randomElement(ModerationCase::CATEGORIES),
            'reason' => fake()->sentence(),
        ];
    }

    /** A system-generated report — an automated signal with no human reporter. */
    public function system(): static
    {
        return $this->state(fn (): array => [
            'source' => Report::SOURCE_SYSTEM,
            'reporter_id' => null,
        ]);
    }
}
