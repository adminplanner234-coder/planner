<?php

namespace Database\Factories;

use App\Models\Activity;
use App\Models\ActivityExpense;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<ActivityExpense>
 */
class ActivityExpenseFactory extends Factory
{
    /**
     * One line of an activity's budget.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'id' => 'b'.Str::lower(Str::random(10)),
            'activity_id' => fn () => Activity::factory()->create()->id,
            'uacs' => '5020101000',
            'expense' => 'Traveling Expenses - Local',
            'amount' => 5000,
            'source' => 'DTI-NC',
        ];
    }
}
