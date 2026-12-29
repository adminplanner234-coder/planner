<?php

namespace App\Http\Controllers\Api;

use App\Exceptions\TrackerException;
use App\Http\Controllers\Controller;
use App\Services\Tracker;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ContextController extends Controller
{
    public function __construct(private Tracker $tracker) {}

    /**
     * GET /api/context: everything a screen needs for the plan year being viewed.
     */
    public function show(Request $request): JsonResponse
    {
        return response()->json($this->tracker->context($request->user()));
    }

    /**
     * POST /api/year { year }: switch the year being viewed (any year in the year menu).
     */
    public function setYear(Request $request): JsonResponse
    {
        $year = (int) $request->input('year');
        $years = array_column($this->tracker->yearList($request->user()), 'year');
        if (! in_array($year, $years, true)) {
            throw new TrackerException("{$this->text($request->input('year'))} isn't in the year menu.");
        }
        $this->tracker->useYear($year);

        return response()->json(['year' => $year]);
    }

    /**
     * GET /api/revision: changes whenever anyone saves something, so open pages can catch up.
     */
    public function revision(): JsonResponse
    {
        return response()->json(['rev' => $this->tracker->revision()]);
    }
}
