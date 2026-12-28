<?php

namespace App\Http\Middleware;

use App\Services\Tracker;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Lets only one role in: role:admin or role:employee.
 * A page for the other role sends the person to their own start page instead.
 */
class EnsureRole
{
    public function __construct(private Tracker $tracker) {}

    /**
     * Handle an incoming request.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next, string $role): Response
    {
        $user = $request->user();
        if ($user && $user->role !== $role) {
            return $request->expectsJson()
                ? response()->json(['message' => 'Only admins can do this.'], 403)
                : redirect()->route($this->tracker->startRoute($user));
        }

        return $next($request);
    }
}
