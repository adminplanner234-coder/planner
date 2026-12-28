<?php

namespace App\Models;

use Database\Factories\IndicatorFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * An indicator of one plan year. `id` is the short id the screens use ("i4");
 * the same id is kept when a plan is copied to a new year.
 */
#[Table(key: 'seq')]
#[Fillable(['plan_year', 'id', 'no', 'category', 'division', 'name', 'baseline', 'target', 'type', 'parent_id', 'computed', 'target_from'])]
class Indicator extends Model
{
    /** @use HasFactory<IndicatorFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'no' => 'integer',
            'baseline' => 'float',
            'target' => 'float',
            'computed' => 'array',
            'target_from' => 'array',
        ];
    }

    /**
     * The indicator in the shape the browser and the target rules use.
     *
     * @return array<string, mixed>
     */
    public function toTracker(): array
    {
        $data = [
            'id' => $this->id,
            'no' => $this->no,
            'category' => $this->category,
            'division' => $this->division,
            'name' => $this->name,
            'baseline' => $this->baseline,
            'target' => $this->target,
            'type' => $this->type,
            'parentId' => $this->parent_id,
            'computed' => $this->computed ?: null,
        ];
        if ($this->target_from) {
            $data['targetFrom'] = $this->target_from;
        }

        return $data;
    }
}
