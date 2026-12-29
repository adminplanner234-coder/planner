<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Personal settings (Settings > Appearance, Display, Notifications). Each person keeps their own.
 */
class PreferenceController extends Controller
{
    /** The settings a person can change. */
    public const KEYS = ['theme', 'accent', 'ownAccent', 'font', 'textSize', 'density', 'sidebar', 'motion', 'dateFormat', 'timeFormat', 'startPage', 'notify'];

    /**
     * PATCH /api/me/preferences { ...changed settings }
     */
    public function update(Request $request): JsonResponse
    {
        $user = $request->user();
        $current = $user->prefs ?? [];
        $patch = $request->only(self::KEYS);
        $next = array_merge($current, $patch);
        if (isset($patch['notify']) && is_array($patch['notify'])) {
            $next['notify'] = array_merge($current['notify'] ?? [], array_map(fn ($on) => (bool) $on, $patch['notify']));
        }
        $user->update(['prefs' => $next]);

        return response()->json((object) $next);
    }

    /**
     * POST /api/me/preferences/reset { keys }: back to the defaults.
     */
    public function reset(Request $request): JsonResponse
    {
        $user = $request->user();
        $current = $user->prefs ?? [];
        foreach (array_filter((array) $request->input('keys', []), 'is_string') as $key) {
            unset($current[$key]);
        }
        $user->update(['prefs' => $current]);

        return response()->json((object) $current);
    }
}
