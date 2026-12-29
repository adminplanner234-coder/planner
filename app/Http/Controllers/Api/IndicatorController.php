<?php

namespace App\Http\Controllers\Api;

use App\Exceptions\TrackerException;
use App\Http\Controllers\Controller;
use App\Models\Indicator;
use App\Services\Tracker;
use App\Support\Format;
use App\Support\Targets;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Indicators and targets (admins only). Targets worked out from other targets (linked targets,
 * automatic totals and ratios) are recalculated after every change, like the Excel formulas.
 */
class IndicatorController extends Controller
{
    public function __construct(private Tracker $tracker) {}

    /**
     * POST /api/indicators
     */
    public function store(Request $request): JsonResponse
    {
        return $this->save($request, null);
    }

    /**
     * PUT /api/indicators/{id}
     */
    public function update(Request $request, string $id): JsonResponse
    {
        return $this->save($request, $id);
    }

    /**
     * DELETE /api/indicators/{id}
     */
    public function destroy(string $id): JsonResponse
    {
        $plan = $this->tracker->needPlan();
        $indicators = $this->tracker->indicatorArrays($plan);
        $ind = collect($indicators)->firstWhere('id', $id) ?? throw new TrackerException('That indicator no longer exists.');
        if (collect($indicators)->contains(fn ($x) => $x['parentId'] === $id)) {
            throw new TrackerException('Delete or move its sub-indicators first.');
        }
        $dependents = array_filter($indicators, fn ($x) => $x['id'] !== $id && $x['parentId'] !== $id
            && in_array($id, Targets::sources($x, $indicators), true)
            && ! (($x['computed']['kind'] ?? null) === 'sum'));
        if ($dependents) {
            $names = implode('; ', array_map(fn ($x) => trim($x['name']), $dependents));
            throw new TrackerException("These targets are worked out from this one: {$names}. Change them first.");
        }
        $staff = $this->tracker->assignees($plan, $id);

        DB::transaction(function () use ($plan, $id, $indicators) {
            // Its reports and staff targets are deleted with it.
            Indicator::query()->where('plan_year', $plan->year)->where('id', $id)->delete();
            $rest = array_values(array_filter($indicators, fn ($x) => $x['id'] !== $id));
            $this->tracker->saveTargets($plan, Targets::resolve($rest)); // a parent's total changes when a sub-indicator goes
        });
        $this->tracker->log('indicator.deleted', ['indicatorName' => $ind['name'], 'aboutUserIds' => $staff]);

        return response()->json(null);
    }

    /**
     * Adds or edits an indicator, then recalculates every target that depends on it.
     */
    private function save(Request $request, ?string $id): JsonResponse
    {
        $plan = $this->tracker->needPlan();
        $indicators = $this->tracker->indicatorArrays($plan);
        $input = $this->input($request);
        if ($input['name'] === '') {
            throw new TrackerException('Enter the indicator name.');
        }
        $this->checkLink($input, $indicators);
        $this->checkCircle($input, $indicators, $id);

        if ($id !== null) {
            $index = collect($indicators)->search(fn ($x) => $x['id'] === $id);
            if ($index === false) {
                throw new TrackerException('That indicator no longer exists.');
            }
            $before = $indicators[$index];
            $type = $input['type'] ?: $before['type'];
            $show = fn ($v) => $v === null ? 'none' : Format::value($type, $v);
            $changes = [];
            if ($before['name'] !== $input['name']) {
                $changes[] = 'renamed';
            }
            if ($before['target'] !== $input['target']) {
                $changes[] = "target {$show($before['target'])} → {$show($input['target'])}";
            }
            if ($before['baseline'] !== $input['baseline']) {
                $changes[] = "baseline {$show($before['baseline'])} → {$show($input['baseline'])}";
            }
            foreach (['type', 'division', 'category'] as $field) {
                if ($before[$field] !== $input[$field]) {
                    $changes[] = "{$field} {$before[$field]} → {$input[$field]}";
                }
            }
            $indicators[$index] = array_merge($before, $input);
            $linked = Targets::resolve($indicators);
            $own = collect($linked)->firstWhere('id', $id);
            $targetLine = collect($changes)->search(fn ($c) => str_starts_with($c, 'target '));
            if ($own && $before['target'] !== $own['to']) {
                $line = "target {$show($before['target'])} → {$show($own['to'])}";
                if ($targetLine !== false) {
                    $changes[$targetLine] = $line;
                } else {
                    $changes[] = $line;
                }
            } elseif (! $own && $input['targetFrom'] && $targetLine !== false) {
                array_splice($changes, $targetLine, 1);
            }
            if ($this->sameLink($before['targetFrom'] ?? null, $input['targetFrom']) === false) {
                $changes[] = $input['targetFrom'] ? 'target linked to another indicator' : 'target no longer linked';
            }
            $others = array_values(array_filter($linked, fn ($c) => $c['id'] !== $id));
            if ($others) {
                $types = array_column($indicators, 'type', 'id');
                $showOther = fn (array $c, ?float $v) => $v === null ? 'none' : Format::value($types[$c['id']], $v);
                $changes[] = 'also updated '.implode(', ', array_map(fn ($c) => trim($c['name'])." {$showOther($c, $c['from'])} → {$showOther($c, $c['to'])}", $others));
            }
            $saved = $indicators[$index];
            DB::transaction(function () use ($plan, $saved, $linked) {
                Indicator::query()->where('plan_year', $plan->year)->where('id', $saved['id'])->firstOrFail()->update($this->columns($saved));
                $this->tracker->saveTargets($plan, $linked);
            });
            $this->tracker->log('indicator.edited', [
                'indicatorId' => $id,
                'indicatorName' => $input['name'],
                'aboutUserIds' => $this->tracker->assignees($plan, $id),
            ], implode('; ', $changes));
        } else {
            $id = $this->tracker->newId('i');
            $saved = ['id' => $id, 'no' => max(0, ...array_column($indicators, 'no')) + 1] + $input;
            $indicators[] = $saved;
            $linked = Targets::resolve($indicators);
            $saved = end($indicators);
            DB::transaction(function () use ($plan, $saved, $linked) {
                Indicator::create(['plan_year' => $plan->year, 'id' => $saved['id'], 'no' => $saved['no']] + $this->columns($saved));
                $this->tracker->saveTargets($plan, array_filter($linked, fn ($c) => $c['id'] !== $saved['id']));
            });
            $this->tracker->log('indicator.added', ['indicatorId' => $id, 'indicatorName' => $input['name']]);
        }

        $fresh = Indicator::query()->where('plan_year', $plan->year)->where('id', $id)->firstOrFail()->toTracker();

        return response()->json($fresh + ['linked' => array_values(array_filter($linked, fn ($c) => $c['id'] !== $id))]);
    }

    /**
     * The indicator as sent by the form, cleaned up.
     *
     * @return array<string, mixed>
     */
    private function input(Request $request): array
    {
        $number = fn ($v) => $v === null || $v === '' ? null : ($this->isNumber($v) ? (float) $v : throw new TrackerException('Use numbers only for the baseline and target.'));
        $pick = fn (string $key, array $allowed, string $fallback) => in_array($request->input($key), $allowed, true) ? $request->input($key) : $fallback;

        $computed = $request->input('computed');
        if (is_array($computed) && ($computed['kind'] ?? null) === 'sum') {
            $computed = ['kind' => 'sum'];
        } elseif (is_array($computed) && ($computed['kind'] ?? null) === 'ratio') {
            $computed = ['kind' => 'ratio', 'num' => $this->text($computed['num'] ?? ''), 'den' => $this->text($computed['den'] ?? '')];
        } else {
            $computed = null;
        }

        $link = $request->input('targetFrom');
        if (is_array($link) && ! empty($link['of'])) {
            $link = ! empty($link['factorOf'])
                ? ['of' => $this->text($link['of']), 'factorOf' => $this->text($link['factorOf'])]
                : ['of' => $this->text($link['of']), 'factor' => $this->isNumber($link['factor'] ?? null) ? (float) $link['factor'] : null];
        } else {
            $link = null;
        }

        return [
            'name' => $this->text($request->input('name')),
            'category' => $pick('category', config('tracker.categories'), 'PGS'),
            'division' => $pick('division', config('tracker.divisions'), 'SDD'),
            'type' => $pick('type', config('tracker.indicator_types'), 'count'),
            'parentId' => $this->text($request->input('parentId')) ?: null,
            'computed' => $computed,
            'baseline' => $number($request->input('baseline')),
            'target' => $number($request->input('target')),
            'targetFrom' => $link,
        ];
    }

    /**
     * Checks a linked target: its source exists, and so does the percentage to multiply by.
     *
     * @param  array<string, mixed>  $input
     * @param  array<int, array<string, mixed>>  $indicators
     */
    private function checkLink(array $input, array $indicators): void
    {
        $link = $input['targetFrom'];
        if (! $link) {
            return;
        }
        $byId = collect($indicators)->keyBy('id');
        if (! $byId->has($link['of'])) {
            throw new TrackerException('Pick the indicator the target comes from.');
        }
        if (! empty($link['factorOf']) && ! $byId->has($link['factorOf'])) {
            throw new TrackerException('Pick the percentage to multiply by.');
        }
        if (empty($link['factorOf']) && ! (($link['factor'] ?? 0) > 0)) {
            throw new TrackerException('Enter a percentage above 0.');
        }
    }

    /**
     * Checks that an indicator isn't inside its own sub-indicators, and that its target doesn't depend on
     * itself, directly or through other indicators. The indicators are checked the way they'd be saved.
     *
     * @param  array<string, mixed>  $input
     * @param  array<int, array<string, mixed>>  $indicators
     */
    private function checkCircle(array $input, array $indicators, ?string $id): void
    {
        $id ??= '(new)';
        $saved = ['id' => $id] + $input;
        $byId = collect($indicators)->keyBy('id')->put($id, $saved);
        $indicators = $byId->values()->all();

        if ($input['parentId'] !== null && ! $byId->has($input['parentId'])) {
            throw new TrackerException('The indicator this one is part of no longer exists. Pick another one.');
        }
        $parents = fn (array $ind): array => array_filter([$ind['parentId']]);
        if ($this->reaches($id, $byId, $parents)) {
            throw new TrackerException("An indicator can't be part of itself or of its own sub-indicators. Pick another one.");
        }
        if ($this->reaches($id, $byId, fn (array $ind): array => Targets::sources($ind, $indicators))) {
            throw new TrackerException('That would make this target depend on itself. Pick another indicator.');
        }
    }

    /**
     * Whether following the indicators that $next returns, starting from $id, leads back to $id.
     *
     * @param  Collection<string, array<string, mixed>>  $byId
     * @param  callable(array<string, mixed>): array<int, string>  $next
     */
    private function reaches(string $id, Collection $byId, callable $next): bool
    {
        $waiting = $next($byId[$id]);
        $seen = [];
        while ($waiting) {
            $current = array_pop($waiting);
            if ($current === $id) {
                return true;
            }
            if (isset($seen[$current]) || ! $byId->has($current)) {
                continue;
            }
            $seen[$current] = true;
            array_push($waiting, ...array_values($next($byId[$current])));
        }

        return false;
    }

    /**
     * Whether two target links are the same (a factor of 1 and 1.0 count as the same).
     *
     * @param  array<string, mixed>|null  $a
     * @param  array<string, mixed>|null  $b
     */
    private function sameLink(?array $a, ?array $b): bool
    {
        $normal = fn (?array $link) => $link ? array_map(fn ($v) => is_numeric($v) && ! is_string($v) ? (float) $v : $v, $link) : null;

        return $normal($a) == $normal($b);
    }

    /**
     * Database columns for an indicator array.
     *
     * @param  array<string, mixed>  $ind
     * @return array<string, mixed>
     */
    private function columns(array $ind): array
    {
        return [
            'category' => $ind['category'],
            'division' => $ind['division'],
            'name' => $ind['name'],
            'baseline' => $ind['baseline'],
            'target' => $ind['target'],
            'type' => $ind['type'],
            'parent_id' => $ind['parentId'],
            'computed' => $ind['computed'],
            'target_from' => $ind['targetFrom'] ?? null,
        ];
    }
}
