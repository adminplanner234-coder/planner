<?php

namespace App\Models;

use Database\Factories\ActivityExpenseFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * One line of an activity's budget: a type of expense, its amount and its fund source.
 */
#[Table(key: 'seq')]
#[Fillable(['id', 'activity_id', 'uacs', 'expense', 'amount', 'source'])]
class ActivityExpense extends Model
{
    /** @use HasFactory<ActivityExpenseFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'amount' => 'float',
        ];
    }

    /**
     * @return array{id: string, uacs: string, expense: string, amount: float, source: string}
     */
    public function toTracker(): array
    {
        return [
            'id' => $this->id,
            'uacs' => (string) $this->uacs,
            'expense' => (string) $this->expense,
            'amount' => $this->amount,
            'source' => (string) $this->source,
        ];
    }
}
