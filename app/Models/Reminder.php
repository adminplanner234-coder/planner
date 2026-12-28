<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;

/**
 * A reminder the admin sent to staff with missing reports.
 */
#[Table(key: 'seq')]
#[Fillable(['id', 'at', 'year', 'user_ids', 'month'])]
class Reminder extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'at' => 'datetime',
            'user_ids' => 'array',
        ];
    }
}
