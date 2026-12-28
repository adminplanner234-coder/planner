<?php

namespace App\Models;

use Database\Factories\ActivityFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A planned activity with its schedule and budget (Activities & budget screen).
 * The budget is the total of its expenses, and each expense has its own fund source.
 */
#[Table(key: 'seq')]
#[Fillable(['id', 'plan_year', 'user_id', 'activity', 'from_month', 'to_month', 'source'])]
class Activity extends Model
{
    /** @use HasFactory<ActivityFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'from_month' => 'integer',
            'to_month' => 'integer',
        ];
    }

    /**
     * @return HasMany<ActivityExpense, $this>
     */
    public function expenses(): HasMany
    {
        return $this->hasMany(ActivityExpense::class, 'activity_id', 'id')->orderBy('seq');
    }

    /**
     * @return array<string, mixed>
     */
    public function toTracker(): array
    {
        return [
            'id' => $this->id,
            'userId' => $this->user_id,
            'activity' => $this->activity,
            'from' => $this->from_month,
            'to' => $this->to_month,
            'allocations' => $this->expenses->map->toTracker()->all(),
            // Only on an activity with no amounts yet: the fund source it was given before budgets had lines.
            'source' => (string) $this->source,
        ];
    }
}
