<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Reminder;
use App\Services\Tracker;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ReminderController extends Controller
{
    public function __construct(private Tracker $tracker) {}

    /**
     * POST /api/reminders { userIds, month }: reminds staff to submit a month's reports.
     */
    public function store(Request $request): JsonResponse
    {
        $userIds = array_values(array_filter((array) $request->input('userIds', []), 'is_string'));
        $month = max(0, min(11, $request->integer('month')));
        Reminder::create(['id' => $this->tracker->newId('r'), 'at' => $this->tracker->now(), 'year' => $this->tracker->year(), 'user_ids' => $userIds, 'month' => $month]);
        $this->tracker->notify($userIds, ['type' => 'reminder', 'month' => $month]);
        foreach ($userIds as $userId) {
            $this->tracker->log('reminder.sent', ['aboutUserId' => $userId, 'aboutName' => $this->tracker->accountName($userId), 'month' => $month]);
        }

        return response()->json(['sent' => count($userIds)]);
    }
}
