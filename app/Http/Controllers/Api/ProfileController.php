<?php

namespace App\Http\Controllers\Api;

use App\Exceptions\TrackerException;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\Tracker;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;

/**
 * The signed-in admin's own profile and password. Employees' accounts are managed by the admin.
 */
class ProfileController extends Controller
{
    public function __construct(private Tracker $tracker) {}

    /**
     * PATCH /api/me { name }
     */
    public function update(Request $request): JsonResponse
    {
        $name = $this->text($request->input('name'));
        if ($name === '') {
            throw new TrackerException('Enter your full name.');
        }
        if (mb_strlen($name) > 255) {
            throw new TrackerException('Use a shorter name.');
        }
        $user = $request->user();
        // Every account of the same person gets the new name.
        User::query()->whereRaw('LOWER(email) = ?', [$user->personKey()])->update(['name' => $name]);
        $user->refresh();
        $this->tracker->log('self.profile', ['aboutUserId' => $user->id, 'aboutName' => $user->name]);

        return response()->json($user->toTracker());
    }

    /**
     * POST /api/me/password { current, next }
     */
    public function password(Request $request): JsonResponse
    {
        $user = $request->user();
        $current = $this->text($request->input('current'));
        $next = $this->text($request->input('next'));
        if ($current === '') {
            throw new TrackerException('Enter your current password.');
        }
        if (! Hash::check($current, $user->password)) {
            throw new TrackerException('Your current password is incorrect.');
        }
        if (mb_strlen($next) < 8) {
            throw new TrackerException('Use at least 8 characters for the password.');
        }
        if ($current === $next) {
            throw new TrackerException('The new password must be different from the current one.');
        }
        $user->update(['password' => $next]);
        $this->tracker->log('self.password', ['aboutUserId' => $user->id]);

        return response()->json(null);
    }
}
