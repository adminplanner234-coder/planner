<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;

/**
 * A proof file uploaded with a report. The file is kept on the private disk.
 */
#[Table(keyType: 'string', incrementing: false)]
#[Fillable(['id', 'user_id', 'path', 'name', 'size', 'mime', 'description'])]
class ProofFile extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'size' => 'integer',
        ];
    }
}
