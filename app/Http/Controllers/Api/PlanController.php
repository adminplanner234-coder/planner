<?php

namespace App\Http\Controllers\Api;

use App\Exceptions\TrackerException;
use App\Http\Controllers\Controller;
use App\Models\Allocation;
use App\Models\AuditLog;
use App\Models\Indicator;
use App\Models\Plan;
use App\Models\User;
use App\Models\UserNotification;
use App\Services\Tracker;
use App\Support\Format;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Plan years (admins only): create, publish, move to draft, delete.
 */
class PlanController extends Controller
{
    public function __construct(private Tracker $tracker) {}

    /**
     * GET /api/plans: one line per plan year, for the Plan years screen.
     */
    public function index(): JsonResponse
    {
        $plans = Plan::query()->orderBy('year')->get()->map(function (Plan $plan) {
            $indicators = $plan->indicators()->get();
            $reportable = $indicators->filter(fn (Indicator $ind) => ! $ind->computed);

            return [
                'year' => $plan->year,
                'status' => $plan->status,
                'createdAt' => Format::iso($plan->created_at),
                'indicators' => $indicators->count(),
                'targetsSet' => $reportable->filter(fn (Indicator $ind) => $ind->target !== null)->count(),
                'reportable' => $reportable->count(),
                // People, not accounts: someone with three assigned areas counts once.
                'staff' => User::query()
                    ->whereIn('id', Allocation::query()->select('user_id')->where('plan_year', $plan->year))
                    ->get(['id', 'email'])
                    ->unique(fn (User $user) => $user->personKey())
                    ->count(),
                'reports' => $plan->submissions()->where('status', '!=', 'draft')->count(),
            ];
        });

        return response()->json($plans);
    }

    /**
     * GET /api/plans/{year}: another year's data, used to work out baselines.
     */
    public function show(Request $request, int $year): JsonResponse
    {
        $plan = Plan::find($year) ?? throw new TrackerException('That plan year no longer exists.');

        return response()->json([
            'year' => $plan->year,
            'users' => $this->tracker->users($request->user()),
            'indicators' => $plan->indicators()->get()->map->toTracker(),
            'allocations' => $this->tracker->allocations($plan),
            'submissions' => $plan->submissions()->get()->map->toTracker(),
            'activities' => $plan->activities()->with('expenses')->get()->map->toTracker(),
        ]);
    }

    /**
     * POST /api/plans { year, fromYear, baselines, keepStaff }
     * Creates a draft plan. Indicators are copied from fromYear (or the plan starts empty);
     * baselines are that year's accomplishments; targets start empty for the admin to set.
     */
    public function store(Request $request): JsonResponse
    {
        $raw = $request->input('year');
        $year = filter_var($raw, FILTER_VALIDATE_INT);
        if ($year === false || $year < 2000 || $year > 2100) {
            throw new TrackerException('Enter a year between 2000 and 2100.');
        }
        if (Plan::find($year)) {
            throw new TrackerException("A {$year} plan already exists. Open it from the year menu.");
        }
        $fromYear = filter_var($request->input('fromYear'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 2000, 'max_range' => 2100]]) ?: null;
        $source = $fromYear ? Plan::find($fromYear) : null;
        $baselines = (array) $request->input('baselines', []);
        foreach ($baselines as $baseline) {
            if ($baseline !== null && ! $this->isNumber($baseline)) {
                throw new TrackerException('Use numbers only for the baselines.');
            }
        }

        $copied = DB::transaction(function () use ($year, $source, $baselines, $request) {
            Plan::create(['year' => $year, 'status' => 'draft', 'created_at' => $this->tracker->now()]);
            if (! $source) {
                return 0;
            }
            $indicators = $source->indicators()->get();
            foreach ($indicators as $ind) {
                Indicator::create([
                    'plan_year' => $year,
                    'id' => $ind->id,
                    'no' => $ind->no,
                    'category' => $ind->category,
                    'division' => $ind->division,
                    'name' => $ind->name,
                    'baseline' => array_key_exists($ind->id, $baselines) ? $baselines[$ind->id] : $ind->baseline,
                    'target' => null, // the admin sets new targets; linked targets fill in once their sources are set
                    'type' => $ind->type,
                    'parent_id' => $ind->parent_id,
                    'computed' => $ind->computed,
                    'target_from' => $ind->target_from,
                ]);
            }
            if ($request->boolean('keepStaff')) {
                foreach (Allocation::query()->where('plan_year', $source->year)->orderBy('seq')->get() as $allocation) {
                    Allocation::create(['plan_year' => $year, 'indicator_id' => $allocation->indicator_id, 'user_id' => $allocation->user_id, 'months' => array_fill(0, 12, 0)]);
                }
            }

            return $indicators->count();
        });

        $this->tracker->log('plan.created', ['planYear' => $year], $source ? "Copied {$copied} indicators from {$fromYear}" : 'Started empty', $year);

        return response()->json(['year' => $year]);
    }

    /**
     * PATCH /api/plans/{year} { status: 'published' | 'draft' }
     */
    public function update(Request $request, int $year): JsonResponse
    {
        $plan = Plan::find($year) ?? throw new TrackerException('That plan year no longer exists.');
        $status = $request->input('status') === 'published' ? 'published' : 'draft';
        $plan->update(['status' => $status]);
        $this->tracker->log($status === 'published' ? 'plan.published' : 'plan.unpublished', ['planYear' => $year], '', $year);

        return response()->json($status);
    }

    /**
     * DELETE /api/plans/{year} (drafts with no reports only)
     */
    public function destroy(int $year): JsonResponse
    {
        $plan = Plan::find($year) ?? throw new TrackerException('That plan year no longer exists.');
        if ($plan->status !== 'draft') {
            throw new TrackerException('Only draft plans can be deleted. Move it back to draft first.');
        }
        if ($plan->submissions()->exists()) {
            throw new TrackerException("This plan already has reports, so it can't be deleted.");
        }
        DB::transaction(function () use ($plan, $year) {
            $plan->delete(); // its indicators, targets and activities go with it
            AuditLog::query()->where('year', $year)->delete();
            UserNotification::query()->where('year', $year)->delete();
        });
        if ($this->tracker->year() === $year) {
            $this->tracker->useYear($this->tracker->defaultYear(request()->user()));
        }
        $this->tracker->log('plan.deleted', ['planYear' => $year]);

        return response()->json(null);
    }
}
