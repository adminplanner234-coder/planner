<?php

namespace App\Models;

use App\Support\Format;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;

/**
 * One notification in someone's bell, e.g. "Juan Dela Cruz submitted a report".
 */
#[Table(key: 'seq')]
#[Fillable(['id', 'to_user_id', 'year', 'type', 'actor_id', 'submission_id', 'indicator_id', 'month', 'comment', 'at', 'read'])]
class UserNotification extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'year' => 'integer',
            'month' => 'integer',
            'at' => 'datetime',
            'read' => 'boolean',
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function toTracker(): array
    {
        $data = [
            'id' => $this->id,
            'to' => $this->to_user_id,
            'year' => $this->year,
            'type' => $this->type,
            'actorId' => $this->actor_id,
            'submissionId' => $this->submission_id,
            'indicatorId' => $this->indicator_id,
            'at' => Format::iso($this->at),
            'read' => $this->read,
        ];
        if ($this->month !== null) {
            $data['month'] = $this->month;
        }
        if ($this->comment !== null) {
            $data['comment'] = $this->comment;
        }

        return $data;
    }
}
