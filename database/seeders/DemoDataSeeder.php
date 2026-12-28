<?php

namespace Database\Seeders;

use App\Support\DemoData;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;

/**
 * Fills the database with the prototype's sample data: 13 demo accounts,
 * a 2027 plan in progress and a finished 2026 plan.
 *
 * Also used by the "Reset demo data" button, which keeps everyone's personal settings.
 */
class DemoDataSeeder extends Seeder
{
    /**
     * Tables cleared before seeding, children first.
     *
     * @var array<int, string>
     */
    public const TABLES = ['user_notifications', 'reminders', 'audit_logs', 'activity_expenses', 'activities', 'submissions', 'allocations', 'indicators', 'plans', 'proof_files', 'users'];

    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $prefs = Schema::hasTable('users') ? DB::table('users')->pluck('prefs', 'id')->all() : [];
        $data = (new DemoData(config('tracker.demo_today'), config('tracker.timezone')))->build();

        Schema::withoutForeignKeyConstraints(function () {
            foreach (self::TABLES as $table) {
                DB::table($table)->truncate();
            }
        });
        Storage::disk('local')->deleteDirectory('proofs');
        DB::table('sessions')->whereNotIn('user_id', array_column($data['users'], 'id'))->delete();

        $now = now();
        $password = Hash::make(config('tracker.demo_password'));
        DB::table('users')->insert(array_map(fn (array $user, int $i) => $user + [
            'password' => $password,
            'issued_password' => $user['role'] === 'admin' ? null : Crypt::encryptString(config('tracker.demo_password')),
            'prefs' => $prefs[$user['id']] ?? null, // personal settings survive a demo reset
            'email_verified_at' => $now,
            'created_at' => $now->copy()->addSeconds($i),
            'updated_at' => $now,
        ], $data['users'], array_keys($data['users'])));

        foreach ($data['plans'] as $plan) {
            $this->insertPlan($plan);
        }

        // History is shown newest first, and entries with the same time in the order they were
        // written, so they're stored oldest first.
        $this->insertChunks('audit_logs', array_map(fn (array $entry) => [
            'id' => $entry['id'],
            'at' => $this->time($entry['at']),
            'user_id' => $entry['userId'],
            'year' => $entry['year'],
            'action' => $entry['action'],
            'refs' => json_encode((object) $entry['refs']),
            'detail' => $entry['detail'],
        ], array_reverse($data['audit'])));

        $this->insertChunks('user_notifications', array_map(fn (array $note) => [
            'id' => $note['id'],
            'to_user_id' => $note['to'],
            'year' => $note['year'],
            'type' => $note['type'],
            'actor_id' => $note['actorId'],
            'submission_id' => $note['submissionId'],
            'indicator_id' => $note['indicatorId'],
            'month' => $note['month'],
            'comment' => $note['comment'] ?? null,
            'at' => $this->time($note['at']),
            'read' => $note['read'],
        ], $data['notifications']));
    }

    /**
     * @param  array<string, mixed>  $plan
     */
    private function insertPlan(array $plan): void
    {
        $year = $plan['year'];
        DB::table('plans')->insert(['year' => $year, 'status' => $plan['status'], 'created_at' => $this->time($plan['createdAt']), 'updated_at' => now()]);

        $this->insertChunks('indicators', array_map(fn (array $ind) => [
            'plan_year' => $year,
            'id' => $ind['id'],
            'no' => $ind['no'],
            'category' => $ind['category'],
            'division' => $ind['division'],
            'name' => $ind['name'],
            'baseline' => $ind['baseline'],
            'target' => $ind['target'],
            'type' => $ind['type'],
            'parent_id' => $ind['parentId'],
            'computed' => $ind['computed'] ? json_encode($ind['computed']) : null,
            'target_from' => ! empty($ind['targetFrom']) ? json_encode($ind['targetFrom']) : null,
        ], $plan['indicators']));

        $allocations = [];
        foreach ($plan['allocations'] as $indicatorId => $byUser) {
            foreach ($byUser as $userId => $months) {
                $allocations[] = ['plan_year' => $year, 'indicator_id' => $indicatorId, 'user_id' => $userId, 'months' => json_encode(array_values($months))];
            }
        }
        $this->insertChunks('allocations', $allocations);

        $this->insertChunks('submissions', array_map(fn (array $s) => [
            'id' => $s['id'],
            'plan_year' => $year,
            'user_id' => $s['userId'],
            'indicator_id' => $s['indicatorId'],
            'month' => $s['month'],
            'value' => $s['value'],
            'remarks' => $s['remarks'],
            'attachments' => json_encode($s['attachments']),
            'status' => $s['status'],
            'submitted_at' => $this->time($s['submittedAt']),
            'reviewed_at' => $this->time($s['reviewedAt']),
            'reviewer_id' => $s['reviewerId'],
            'comment' => $s['comment'],
        ], $plan['submissions']));

        $this->insertChunks('activities', array_map(fn (array $a) => [
            'id' => $a['id'],
            'plan_year' => $year,
            'user_id' => $a['userId'],
            'activity' => $a['activity'],
            'from_month' => $a['from'],
            'to_month' => $a['to'],
        ], $plan['activities']));

        $expenses = [];
        foreach ($plan['activities'] as $activity) {
            foreach ($activity['allocations'] as $line) {
                // Line ids start again at b1 in each activity, so the activity's id goes in front.
                $expenses[] = ['id' => $activity['id'].$line['id'], 'activity_id' => $activity['id']] + $line;
            }
        }
        $this->insertChunks('activity_expenses', $expenses);
    }

    /**
     * @param  array<int, array<string, mixed>>  $rows
     */
    private function insertChunks(string $table, array $rows): void
    {
        $now = now();
        foreach (array_chunk($rows, 500) as $chunk) {
            DB::table($table)->insert(array_map(fn (array $row) => $row + ['created_at' => $now, 'updated_at' => $now], $chunk));
        }
    }

    /**
     * An ISO time from the sample data ("2027-05-03T01:12:00.000Z") as a UTC database time.
     */
    private function time(?string $iso): ?string
    {
        return $iso ? gmdate('Y-m-d H:i:s', strtotime($iso)) : null;
    }
}
