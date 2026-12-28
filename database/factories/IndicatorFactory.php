<?php

namespace Database\Factories;

use App\Models\Indicator;
use App\Models\Plan;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Indicator>
 */
class IndicatorFactory extends Factory
{
    /**
     * A reportable count indicator with an annual target.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'plan_year' => function () {
                $year = Plan::factory()->make()->year;

                return Plan::query()->whereKey($year)->exists() ? $year : Plan::factory()->create()->year;
            },
            'id' => 'i'.fake()->unique()->numberBetween(1000, 999999),
            'no' => fake()->numberBetween(1, 99),
            'category' => 'PGS',
            'division' => 'SDD',
            'name' => 'No. of '.fake()->words(3, true).' assisted',
            'baseline' => null,
            'target' => 120,
            'type' => 'count',
            'parent_id' => null,
            'computed' => null,
            'target_from' => null,
        ];
    }

    /**
     * A percentage indicator (values are stored as fractions: 0.75 = 75%).
     */
    public function percent(): static
    {
        return $this->state(fn (array $attributes) => ['type' => 'percent', 'target' => 0.9]);
    }
}
