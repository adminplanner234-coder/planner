<?php

namespace Database\Factories;

use App\Models\Indicator;
use App\Models\Submission;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Submission>
 */
class SubmissionFactory extends Factory
{
    /**
     * A draft monthly report.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'id' => 's'.fake()->unique()->bothify('????####'),
            'indicator_id' => fn () => Indicator::factory()->create()->id,
            'plan_year' => fn (array $attributes) => Indicator::query()->where('id', $attributes['indicator_id'])->value('plan_year'),
            'user_id' => User::factory(),
            'month' => 3,
            'value' => fake()->numberBetween(1, 30),
            'remarks' => '',
            'attachments' => [],
            'status' => 'draft',
            'submitted_at' => null,
            'reviewed_at' => null,
            'reviewer_id' => null,
            'comment' => '',
        ];
    }

    /**
     * The report of the given indicator.
     */
    public function forIndicator(Indicator $indicator): static
    {
        return $this->state(fn (array $attributes) => ['plan_year' => $indicator->plan_year, 'indicator_id' => $indicator->id]);
    }

    /**
     * Waiting for the admin's review.
     */
    public function submitted(): static
    {
        return $this->state(fn (array $attributes) => ['status' => 'submitted', 'submitted_at' => now()]);
    }

    /**
     * Approved by the admin.
     */
    public function approved(): static
    {
        return $this->state(fn (array $attributes) => ['status' => 'approved', 'submitted_at' => now(), 'reviewed_at' => now()]);
    }
}
