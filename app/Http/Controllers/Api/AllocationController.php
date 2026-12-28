<?php

namespace App\Http\Controllers\Api;

use App\Exceptions\TrackerException;
use App\Http\Controllers\Controller;
use App\Models\Allocation;
use App\Models\Indicator;
use App\Models\User;
use App\Services\Tracker;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class AllocationController extends Controller
{
    public function __construct(private Tracker $tracker) {}

    /**
     * PUT /api/allocations/{indicatorId} { allocation: { userId: [12 monthly targets] } }
     */
    public function update(Request $request, string $indicatorId): JsonResponse
    {
        $plan = $this->tracker->needPlan();
        if (! Indicator::query()->where('plan_year', $plan->year)->where('id', $indicatorId)->exists()) {
            throw new TrackerException('That indicator no longer exists.');
        }
        $allocation = [];
        $known = User::query()->pluck('id')->all();
        foreach ((array) $request->input('allocation', []) as $userId => $months) {
            if (! in_array($userId, $known, true) || ! is_array($months)) {
                throw new TrackerException('That account no longer exists.');
            }
            $months = array_values($months);
            $allocation[$userId] = array_map(fn ($i) => is_numeric($months[$i] ?? null) && $months[$i] >= 0 ? $months[$i] + 0 : 0, range(0, 11));
        }
        $before = $this->tracker->assignees($plan, $indicatorId);

        DB::transaction(function () use ($plan, $indicatorId, $allocation) {
            Allocation::query()->where('plan_year', $plan->year)->where('indicator_id', $indicatorId)->delete();
            foreach ($allocation as $userId => $months) {
                Allocation::create(['plan_year' => $plan->year, 'indicator_id' => $indicatorId, 'user_id' => $userId, 'months' => $months]);
            }
        });

        $staff = array_map('strval', array_keys($allocation));
        $this->tracker->log('allocation.saved', [
            'indicatorId' => $indicatorId,
            'indicatorName' => $this->tracker->indicatorName($plan->year, $indicatorId),
            'aboutUserIds' => array_values(array_unique([...$before, ...$staff])),
            'staffNames' => array_map(fn ($id) => $this->tracker->accountName($id), $staff),
        ]);

        return response()->json((object) $allocation);
    }
}
