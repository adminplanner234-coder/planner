<?php

namespace Database\Factories;

use App\Models\Allocation;
use App\Models\Indicator;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Allocation>
 */
class AllocationFactory extends Factory
{
    /**
     * One person's monthly share of an indicator's target.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'indicator_id' => fn () => Indicator::factory()->create()->id,
            'plan_year' => fn (array $attributes) => Indicator::query()->where('id', $attributes['indicator_id'])->value('plan_year'),
            'user_id' => User::factory(),
            'months' => array_fill(0, 12, 10),
        ];
    }

    /**
     * The share of the given indicator.
     */
    public function forIndicator(Indicator $indicator): static
    {
        return $this->state(fn (array $attributes) => ['plan_year' => $indicator->plan_year, 'indicator_id' => $indicator->id]);
    }
}
