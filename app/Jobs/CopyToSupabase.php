<?php

namespace App\Jobs;

use App\Services\SupabaseCopy;
use App\Services\Tracker;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * Brings the copy on Supabase up to date after a change. It runs in a separate process once the page has
 * its answer, so saving stays fast and still works while Supabase or the internet is down; the next
 * change then brings everything over.
 */
class CopyToSupabase implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    /** Seconds until another copy may start, if this one was cut off (the computer was turned off, for example). */
    public int $uniqueFor = 600;

    public function __construct()
    {
        $this->onConnection('background');
    }

    /**
     * Changes made while it's copying don't start another copy, so it goes again until there are none left.
     */
    public function handle(SupabaseCopy $supabase, Tracker $tracker): void
    {
        do {
            $revision = $tracker->revision();
            $supabase->run();
        } while ($tracker->revision() !== $revision);
    }
}
