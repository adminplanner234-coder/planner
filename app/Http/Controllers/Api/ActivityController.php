<?php

namespace App\Http\Controllers\Api;

use App\Exceptions\TrackerException;
use App\Http\Controllers\Controller;
use App\Models\Activity;
use App\Models\ActivityExpense;
use App\Models\Plan;
use App\Services\Tracker;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Activities & budget. Employees manage their own activities; admins can change any.
 *
 * The budget isn't a typed amount: it's the total of the activity's expenses, saved with it.
 */
class ActivityController extends Controller
{
    /** The largest amount one line of a budget can hold. */
    private const MAX_AMOUNT = 999_999_999_999;

    public function __construct(private Tracker $tracker) {}

    /**
     * POST /api/activities { activity, from, to, allocations: [{ uacs, amount, source }] }
     */
    public function store(Request $request): JsonResponse
    {
        $plan = $this->tracker->needPlan();
        $data = $this->input($request);
        $lines = $this->lines($request, new Collection);

        $activity = DB::transaction(function () use ($request, $plan, $data, $lines) {
            $activity = Activity::create($data + [
                'id' => $this->tracker->newId('a'),
                'plan_year' => $plan->year,
                'user_id' => $request->user()->id,
            ]);
            $this->tracker->log('activity.added', $this->refs($activity));
            $this->saveLines($activity, new Collection, $lines);

            return $activity;
        });

        return response()->json($activity->load('expenses')->toTracker());
    }

    /**
     * PUT /api/activities/{id}  Leave out allocations to keep the budget as it is.
     */
    public function update(Request $request, string $id): JsonResponse
    {
        $plan = $this->tracker->needPlan();
        $activity = $this->find($request, $plan, $id);
        $data = $this->input($request);
        $before = $activity->expenses;
        $lines = $request->has('allocations') ? $this->lines($request, $before) : null;

        DB::transaction(function () use ($activity, $data, $before, $lines) {
            $activity->fill($data);
            if ($activity->isDirty()) {
                $activity->save();
                $this->tracker->log('activity.edited', $this->refs($activity));
            }
            if ($lines !== null) {
                $this->saveLines($activity, $before, $lines);
            }
        });

        return response()->json($activity->load('expenses')->toTracker());
    }

    /**
     * DELETE /api/activities/{id}  Its budget goes with it.
     */
    public function destroy(Request $request, string $id): JsonResponse
    {
        $plan = $this->tracker->needPlan();
        $activity = $this->tracker->activity($plan, $id);
        if ($activity) {
            $this->find($request, $plan, $id);
            $activity->delete();
            $this->tracker->log('activity.deleted', $this->refs($activity));
        }

        return response()->json(null);
    }

    private function find(Request $request, Plan $plan, string $id): Activity
    {
        $activity = $this->tracker->activity($plan, $id);
        $user = $request->user();
        if (! $activity || (! $user->isAdmin() && $activity->user_id !== $user->id)) {
            throw new TrackerException('That activity no longer exists.');
        }

        return $activity;
    }

    /**
     * @return array{activity: string, from_month: int, to_month: int}
     */
    private function input(Request $request): array
    {
        $activity = trim((string) $request->input('activity'));
        $from = (int) $request->input('from');
        $to = (int) $request->input('to');
        if ($activity === '') {
            throw new TrackerException('Describe the activity.');
        }
        if ($from < 0 || $from > 11 || $to < 0 || $to > 11 || $to < $from) {
            throw new TrackerException('The end month must be the same as or after the start month.');
        }

        return ['activity' => $activity, 'from_month' => $from, 'to_month' => $to];
    }

    /**
     * Checks the lines of the budget: [{ id?, uacs, amount, source }]. The expense's name is looked up here,
     * not taken from the page.
     *
     * @param  Collection<int, ActivityExpense>  $before
     * @return array<int, array{line: ?ActivityExpense, uacs: string, expense: string, amount: float, source: string}>
     */
    private function lines(Request $request, Collection $before): array
    {
        $lines = [];
        foreach ((array) $request->input('allocations', []) as $input) {
            $input = (array) $input;
            $line = $before->firstWhere('id', $input['id'] ?? '');
            if ($line && in_array($line, array_column($lines, 'line'), true)) {
                throw new TrackerException('An expense is listed twice.');
            }
            $lines[] = $this->checkLine($input, $line);
        }

        return $lines;
    }

    /**
     * A line that hasn't changed is kept exactly as it was saved, even if it has no type or fund source yet.
     *
     * @param  array<string, mixed>  $input
     * @return array{line: ?ActivityExpense, uacs: string, expense: string, amount: float, source: string}
     */
    private function checkLine(array $input, ?ActivityExpense $line): array
    {
        $uacs = is_scalar($input['uacs'] ?? null) ? (string) $input['uacs'] : '';
        $amount = is_numeric($input['amount'] ?? null) ? round((float) $input['amount'], 2) : 0.0;
        $source = is_scalar($input['source'] ?? null) ? trim((string) $input['source']) : '';
        if ($line && $line->uacs === $uacs && $line->amount === $amount && $line->source === $source) {
            return ['line' => $line, 'uacs' => $uacs, 'expense' => $line->expense, 'amount' => $amount, 'source' => $source];
        }

        // A type taken off the list later still works for budgets that already use it.
        $expense = $uacs === '' ? null : (config('tracker.expense_types')[$uacs] ?? ($line?->uacs === $uacs ? $line->expense : null));
        if ($expense === null) {
            throw new TrackerException('Choose the type of expense.');
        }
        if ($amount <= 0) {
            throw new TrackerException('Enter the amount as a number above 0, like 5000.');
        }
        if ($amount > self::MAX_AMOUNT) {
            throw new TrackerException('That amount is too large. Check it for extra digits.');
        }
        if ($source === '') {
            throw new TrackerException('Choose the fund source of each expense.');
        }
        if (mb_strlen($source) > 100) {
            throw new TrackerException('Use a shorter name for the fund source.');
        }

        return ['line' => $line, 'uacs' => $uacs, 'expense' => $expense, 'amount' => $amount, 'source' => $source];
    }

    /**
     * Saves the budget, with one History entry for each expense added, changed or taken out.
     *
     * @param  Collection<int, ActivityExpense>  $before
     * @param  array<int, array{line: ?ActivityExpense, uacs: string, expense: string, amount: float, source: string}>  $lines
     */
    private function saveLines(Activity $activity, Collection $before, array $lines): void
    {
        foreach ($lines as ['line' => $line, 'uacs' => $uacs, 'expense' => $expense, 'amount' => $amount, 'source' => $source]) {
            $isNew = $line === null;
            $line ??= new ActivityExpense(['id' => $this->tracker->newId('b'), 'activity_id' => $activity->id]);
            $line->fill(['uacs' => $uacs, 'expense' => $expense, 'amount' => $amount, 'source' => $source]);
            if ($line->isDirty()) {
                $line->save();
                $this->tracker->log($isNew ? 'budget.added' : 'budget.edited', $this->budgetRefs($activity, $line));
            }
        }

        $kept = array_filter(array_column($lines, 'line'));
        foreach ($before->reject(fn (ActivityExpense $line) => in_array($line, $kept, true)) as $line) {
            $line->delete();
            $this->tracker->log('budget.deleted', $this->budgetRefs($activity, $line));
        }

        if ($lines && $activity->source) {
            $activity->update(['source' => null]); // the fund sources are on the expenses
        }
    }

    /**
     * @return array{activity: string, aboutUserId: ?string}
     */
    private function refs(Activity $activity): array
    {
        return ['activity' => $activity->activity, 'aboutUserId' => $activity->user_id];
    }

    /**
     * @return array<string, mixed>
     */
    private function budgetRefs(Activity $activity, ActivityExpense $line): array
    {
        return ['expense' => $line->expense, 'amount' => $line->amount, 'source' => $line->source] + $this->refs($activity);
    }
}
