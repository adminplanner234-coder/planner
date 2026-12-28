<?php

namespace App\Http\Controllers\Api;

use App\Exceptions\TrackerException;
use App\Http\Controllers\Controller;
use App\Services\Tracker;
use Database\Seeders\DemoDataSeeder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class DemoController extends Controller
{
    public function __construct(private Tracker $tracker) {}

    /**
     * POST /api/demo/reset: puts the sample data back the way it started.
     * Personal settings are kept. Only available while TRACKER_DEMO_MODE=true.
     */
    public function reset(Request $request): JsonResponse
    {
        if (! config('tracker.demo_mode')) {
            throw new TrackerException('Resetting the demo data is turned off.', 403);
        }
        (new DemoDataSeeder)->run();
        $this->tracker->useYear($this->tracker->defaultYear($request->user()?->fresh()));

        return response()->json(null);
    }
}
