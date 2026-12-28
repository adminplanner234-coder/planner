<?php

namespace Database\Factories;

use App\Models\Activity;
use App\Models\Plan;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Activity>
 */
class ActivityFactory extends Factory
{
    /**
     * An activity that runs all year, with no budget yet.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'id' => 'a'.Str::lower(Str::random(10)),
            'plan_year' => Plan::factory(),
            'user_id' => User::factory(),
            'activity' => fake()->sentence(),
            'from_month' => 0,
            'to_month' => 11,
        ];
    }
}
