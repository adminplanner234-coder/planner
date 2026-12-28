<?php

namespace App\Http\Middleware;

use App\Jobs\CopyToSupabase;
use App\Services\SupabaseCopy;
use App\Services\Tracker;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * After every successful change, marks the data as changed so other open pages
 * (another tab, or someone else's computer) refresh their bell, menu counts and page.
 * The copy on Supabase is brought up to date too, if it's set up.
 */
class BumpRevision
{
    public function __construct(private Tracker $tracker, private SupabaseCopy $supabase) {}

    /**
     * Handle an incoming request.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);
        if (! $request->isMethodSafe() && $response->isSuccessful()) {
            $this->tracker->bumpRevision();
            CopyToSupabase::dispatchIf($this->supabase->isSetUp());
        }

        return $response;
    }
}
