<?php

namespace App\Models;

use App\Support\Format;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;

/**
 * One History entry: who did what, when, and what it was about.
 */
#[Table(key: 'seq')]
#[Fillable(['id', 'at', 'user_id', 'year', 'action', 'refs', 'detail'])]
class AuditLog extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'at' => 'datetime',
            'year' => 'integer',
            'refs' => 'array',
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function toTracker(): array
    {
        return [
            'id' => $this->id,
            'at' => Format::iso($this->at),
            'userId' => $this->user_id,
            'year' => $this->year,
            'action' => $this->action,
            'refs' => $this->refs ?: new \stdClass,
            'detail' => (string) $this->detail,
        ];
    }
}
