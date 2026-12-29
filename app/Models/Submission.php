<?php

namespace App\Models;

use App\Support\Format;
use Database\Factories\SubmissionFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * A monthly accomplishment report for one indicator.
 */
#[Table(key: 'seq')]
#[Fillable(['id', 'plan_year', 'user_id', 'indicator_id', 'month', 'value', 'remarks', 'attachments', 'status', 'submitted_at', 'reviewed_at', 'reviewer_id', 'comment'])]
class Submission extends Model
{
    /** @use HasFactory<SubmissionFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'month' => 'integer',
            'value' => 'float',
            'attachments' => 'array',
            'submitted_at' => 'datetime',
            'reviewed_at' => 'datetime',
        ];
    }

    /**
     * Whether the admin sent this report back and it hasn't been submitted again yet. It can be
     * corrected even after its plan year has ended.
     */
    public function isForCorrection(): bool
    {
        return $this->status === 'returned' || ($this->status === 'draft' && $this->reviewed_at !== null);
    }

    /**
     * @return array<string, mixed>
     */
    public function toTracker(): array
    {
        return [
            'id' => $this->id,
            'userId' => $this->user_id,
            'indicatorId' => $this->indicator_id,
            'month' => $this->month,
            'value' => $this->value,
            'remarks' => (string) $this->remarks,
            'attachments' => $this->attachments ?? [],
            'status' => $this->status,
            'submittedAt' => Format::iso($this->submitted_at),
            'reviewedAt' => Format::iso($this->reviewed_at),
            'reviewerId' => $this->reviewer_id,
            'comment' => (string) $this->comment,
        ];
    }
}
