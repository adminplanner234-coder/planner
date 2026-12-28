<?php

namespace App\Models;

use Database\Factories\AllocationFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * One person's share of an indicator's annual target: 12 monthly targets.
 */
#[Table(key: 'seq')]
#[Fillable(['plan_year', 'indicator_id', 'user_id', 'months'])]
class Allocation extends Model
{
    /** @use HasFactory<AllocationFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'months' => 'array',
        ];
    }
}
