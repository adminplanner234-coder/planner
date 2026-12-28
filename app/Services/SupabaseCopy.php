<?php

namespace App\Services;

use Illuminate\Database\ConnectionInterface;
use Illuminate\Database\QueryException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;

/**
 * The second database: a copy of the main one (MySQL) on Supabase, which is PostgreSQL. It has the same
 * tables, made by the same migrations, and the same rows.
 *
 * The copy only goes one way. Every run replaces what's on Supabase with what's in the main database, in
 * one transaction, so Supabase shows either the old copy or the whole new one.
 *
 * Once the online tracker runs on Supabase, that one has the real data, and copying is refused.
 */
class SupabaseCopy
{
    public const CONNECTION = 'supabase';

    /**
     * The tables whose rows are copied, each after the ones it refers to. The others (sessions, cache,
     * jobs) only matter to the computer the tracker runs on, so they stay empty on Supabase.
     */
    public const TABLES = [
        'users', 'plans', 'indicators', 'allocations', 'submissions', 'proof_files',
        'activities', 'activity_expenses', 'audit_logs', 'user_notifications', 'reminders',
    ];

    /**
     * Whether the SUPABASE_DB_ settings in .env are filled in, and Supabase isn't the main database itself.
     */
    public function isSetUp(): bool
    {
        return filled(config('database.connections.'.self::CONNECTION.'.host')) && DB::getDefaultConnection() !== self::CONNECTION;
    }

    /**
     * Makes Supabase the same as the main database. Only one copy runs at a time.
     *
     * @return array<string, int> how many rows each table has on Supabase now
     */
    public function run(): array
    {
        if (! $this->isSetUp()) {
            throw new RuntimeException('Supabase isn\'t set up. Fill in the SUPABASE_DB_ settings in the .env file first.');
        }

        return Cache::lock('supabase-copy', 600)->block(120, function () {
            $rows = $this->read();
            if ($rows['users']->isEmpty()) {
                throw new RuntimeException('The main database has no accounts, so the copy on Supabase was left as it is.');
            }

            Artisan::call('migrate', ['--database' => self::CONNECTION, '--force' => true]);
            $supabase = DB::connection(self::CONNECTION);
            if ($supabase->table('sessions')->exists()) {
                throw new RuntimeException('People are using the online tracker, which saves on Supabase. Copying would erase their changes, so nothing was copied.');
            }
            $this->closePublicAccess($supabase);
            try {
                return $supabase->transaction(fn () => $this->replace($supabase, $rows));
            } catch (QueryException $e) {
                // Its own message lists every value of the rows; the cause says enough.
                throw new RuntimeException('Supabase refused the copy: '.$e->getPrevious()?->getMessage());
            }
        });
    }

    /**
     * Every row to copy, all read at the same moment.
     *
     * @return Collection<string, Collection<int, object>>
     */
    private function read(): Collection
    {
        return DB::transaction(fn () => collect(self::TABLES)->mapWithKeys(fn (string $table) => [$table => DB::table($table)->get()]));
    }

    /**
     * @param  Collection<string, Collection<int, object>>  $rows
     * @return array<string, int>
     */
    private function replace(ConnectionInterface $supabase, Collection $rows): array
    {
        $supabase->unprepared(collect(self::TABLES)->reverse()->map(fn (string $table) => "delete from {$table}")->implode('; '));
        foreach ($rows as $table => $all) {
            foreach ($all->chunk(1000) as $chunk) {
                $supabase->table($table)->insert($chunk->map(fn (object $row) => (array) $row)->values()->all());
            }
        }
        $this->continueNumbering($supabase, $rows->filter(fn (Collection $all) => isset($all->first()->seq))->keys());

        $counts = $supabase->query();
        foreach (self::TABLES as $table) {
            $counts->selectSub($supabase->table($table)->selectRaw('count(*)'), $table);
        }

        return array_map(intval(...), (array) $counts->first());
    }

    /**
     * Supabase offers tables in the public schema on the internet through its Data API. Row level security
     * without any policy turns that off, while the tracker's own connection still sees everything.
     */
    private function closePublicAccess(ConnectionInterface $supabase): void
    {
        if ($supabase->getDriverName() !== 'pgsql') {
            return;
        }
        $ours = Schema::getTableListing(Schema::getCurrentSchemaListing(), schemaQualified: false);
        $open = $supabase->table('pg_class')
            ->whereRaw('relnamespace = current_schema()::regnamespace')
            ->where('relkind', 'r')
            ->where('relrowsecurity', false)
            ->whereIn('relname', $ours)
            ->pluck('relname');
        foreach ($open as $table) {
            $supabase->statement('alter table '.$supabase->getQueryGrammar()->wrapTable($table).' enable row level security');
        }
    }

    /**
     * New rows get the next number after the copied ones, in case Supabase ever becomes the main database.
     *
     * @param  Collection<int, string>  $tables
     */
    private function continueNumbering(ConnectionInterface $supabase, Collection $tables): void
    {
        if ($supabase->getDriverName() === 'pgsql') {
            $supabase->unprepared($tables->map(fn (string $table) => "select setval(pg_get_serial_sequence('{$table}', 'seq'), max(seq)) from {$table}")->implode('; '));
        }
    }
}
