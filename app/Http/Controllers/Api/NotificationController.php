<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\UserNotification;
use App\Services\Tracker;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class NotificationController extends Controller
{
    public function __construct(private Tracker $tracker) {}

    /**
     * POST /api/notifications/read { ids }  (no ids = mark all as read)
     */
    public function markRead(Request $request): JsonResponse
    {
        UserNotification::query()
            ->where('to_user_id', $request->user()->id)
            ->where('year', $this->tracker->year())
            ->when($request->filled('ids'), fn ($query) => $query->whereIn('id', array_filter((array) $request->input('ids'), 'is_string')))
            ->update(['read' => true]);

        return response()->json(null);
    }
}
