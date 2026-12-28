<?php

namespace App\Console\Commands;

use App\Services\SupabaseCopy;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Makes the Supabase database the same as the main one, right now: php artisan tracker:copy-to-supabase
 */
#[Signature('tracker:copy-to-supabase')]
#[Description('Create or update the tables on Supabase, then copy all the data of the main database there')]
class CopyToSupabase extends Command
{
    public function handle(SupabaseCopy $supabase): int
    {
        try {
            $copied = $supabase->run();
        } catch (Throwable $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        $this->table(
            ['Table', 'Main database', 'Supabase'],
            collect($copied)->map(fn (int $rows, string $table) => [$table, DB::table($table)->count(), $rows])->values()->all(),
        );
        $this->info('Supabase now has the same data as the main database.');

        return self::SUCCESS;
    }
}
