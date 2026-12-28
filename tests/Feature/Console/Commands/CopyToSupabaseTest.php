<?php

namespace Tests\Feature\Console\Commands;

use App\Jobs\CopyToSupabase;
use App\Models\Activity;
use App\Models\ActivityExpense;
use App\Models\Submission;
use App\Models\User;
use App\Services\Tracker;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class CopyToSupabaseTest extends TestCase
{
    use RefreshDatabase;

    public function test_creates_the_tables_and_copies_every_row(): void
    {
        $this->useSecondDatabase();
        $report = Submission::factory()->create();
        $activity = Activity::factory()->create(['plan_year' => $report->plan_year]);
        $expense = ActivityExpense::factory()->create(['activity_id' => $activity->id]);

        $this->artisan('tracker:copy-to-supabase')
            ->expectsOutputToContain('Supabase now has the same data as the main database.')
            ->assertSuccessful();

        foreach (['users', 'plans', 'indicators', 'submissions', 'activities', 'activity_expenses'] as $table) {
            $this->assertEquals(DB::table($table)->get(), DB::connection('supabase')->table($table)->get(), $table);
        }
        $this->assertDatabaseHas('submissions', ['id' => $report->id], 'supabase');
        $this->assertDatabaseHas('activity_expenses', ['id' => $expense->id], 'supabase');
    }

    public function test_later_changes_and_deletions_reach_the_copy(): void
    {
        $this->useSecondDatabase();
        $user = User::factory()->create(['name' => 'Lea Ramos', 'username' => 'lea.ramos']);
        $activity = Activity::factory()->create();
        $this->artisan('tracker:copy-to-supabase')->assertSuccessful();
        $activity->delete();
        $user->update(['username' => 'lea.reyes']);
        User::factory()->create(['id' => 'u99', 'username' => 'lea.ramos']); // takes over a username the copy still has

        $this->artisan('tracker:copy-to-supabase')->assertSuccessful();

        $this->assertDatabaseMissing('activities', ['id' => $activity->id], 'supabase');
        $this->assertDatabaseHas('users', ['id' => $user->id, 'username' => 'lea.reyes'], 'supabase');
        $this->assertDatabaseHas('users', ['id' => 'u99', 'username' => 'lea.ramos'], 'supabase');
    }

    public function test_an_empty_main_database_does_not_empty_the_copy(): void
    {
        $this->useSecondDatabase();
        $user = User::factory()->create();
        $this->artisan('tracker:copy-to-supabase')->assertSuccessful();
        DB::table('users')->delete();

        $this->artisan('tracker:copy-to-supabase')
            ->expectsOutputToContain('the copy on Supabase was left as it is')
            ->assertFailed();

        $this->assertDatabaseHas('users', ['id' => $user->id], 'supabase');
    }

    public function test_does_not_overwrite_supabase_once_the_online_tracker_uses_it(): void
    {
        $this->useSecondDatabase();
        $user = User::factory()->create(['name' => 'Lea Ramos']);
        $this->artisan('tracker:copy-to-supabase')->assertSuccessful();
        $supabase = DB::connection('supabase');
        $supabase->table('sessions')->insert(['id' => 'online', 'payload' => '', 'last_activity' => now()->timestamp]);
        $supabase->table('users')->update(['name' => 'Lea Reyes']);

        $this->artisan('tracker:copy-to-supabase')
            ->expectsOutputToContain('Copying would erase their changes')
            ->assertFailed();

        $this->assertDatabaseHas('users', ['id' => $user->id, 'name' => 'Lea Reyes'], 'supabase');
    }

    public function test_says_what_is_missing_when_supabase_is_not_set_up(): void
    {
        $this->artisan('tracker:copy-to-supabase')
            ->expectsOutputToContain('Fill in the SUPABASE_DB_ settings')
            ->assertFailed();
    }

    public function test_a_change_made_while_copying_is_copied_too(): void
    {
        $this->useSecondDatabase();
        User::factory()->create(['id' => 'u1']);
        $tracker = $this->app->make(Tracker::class);
        $changed = false;
        DB::connection('supabase')->beforeExecuting(function (string $query) use ($tracker, &$changed) {
            if (! $changed && str_starts_with($query, 'insert into "users"')) {
                $changed = true;
                User::factory()->create(['id' => 'u2']);
                $tracker->bumpRevision();
            }
        });

        $this->app->call([new CopyToSupabase, 'handle']);

        $this->assertDatabaseHas('users', ['id' => 'u2'], 'supabase');
    }

    /**
     * A second database in memory stands in for Supabase.
     */
    private function useSecondDatabase(): void
    {
        config(['database.connections.supabase' => ['host' => 'memory'] + config('database.connections.sqlite')]);
    }
}
