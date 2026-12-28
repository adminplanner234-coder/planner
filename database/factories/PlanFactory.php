<?php

namespace Database\Factories;

use App\Models\Plan;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Plan>
 */
class PlanFactory extends Factory
{
    /**
     * A published plan for the tracker's current year (the demo date's year).
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'year' => (int) substr((string) (config('tracker.demo_today') ?: now()->toDateString()), 0, 4),
            'status' => 'published',
        ];
    }

    /**
     * A plan staff can't see yet.
     */
    public function draft(): static
    {
        return $this->state(fn (array $attributes) => ['status' => 'draft']);
    }
}
