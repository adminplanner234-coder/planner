<?php

namespace Tests\Feature\Database\Migrations;

use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Upgrading a database that already has accounts, activities and history.
 * It changes tables, so it can't run inside the transaction RefreshDatabase uses.
 */
class UpgradeToAssignedAreasTest extends TestCase
{
    use DatabaseMigrations;

    public function test_existing_accounts_get_a_username_and_the_sample_ones_their_area(): void
    {
        $this->artisan('migrate:rollback', ['--step' => 3])->assertSuccessful();
        $this->insertUser('u2', 'Maria Santos', 'maria.santos@demo.local');
        $this->insertUser('ux1', 'José Peña', 'jose.pena@office.local');
        $this->insertUser('ux2', 'Jose Pena', 'other.jose@office.local');

        $this->artisan('migrate')->assertSuccessful();

        $this->assertDatabaseHas('users', ['id' => 'u2', 'username' => 'mariasantosncTubigon', 'area' => 'NC Tubigon']);
        $this->assertDatabaseHas('users', ['id' => 'ux1', 'username' => 'josepena', 'area' => '']);
        $this->assertDatabaseHas('users', ['id' => 'ux2', 'username' => 'josepena2', 'area' => '']);
    }

    public function test_budgets_become_expenses_and_activities_let_go_of_their_indicator(): void
    {
        $this->artisan('migrate:rollback', ['--step' => 3])->assertSuccessful();
        $this->insertUser('u1', 'Juan Dela Cruz', 'juan@office.local');
        DB::table('plans')->insert(['year' => 2027, 'status' => 'published']);
        DB::table('indicators')->insert(['plan_year' => 2027, 'id' => 'i5', 'no' => 1, 'category' => 'PGS', 'division' => 'SDD', 'name' => 'MSMEs assisted', 'type' => 'count']);
        $activity = ['plan_year' => 2027, 'user_id' => 'u1', 'indicator_id' => 'i5', 'from_month' => 0, 'to_month' => 11];
        DB::table('activities')->insert(['id' => 'a1', 'activity' => 'Trade fair', 'budget' => 150000.5, 'source' => 'LGU'] + $activity);
        DB::table('activities')->insert(['id' => 'a2', 'activity' => 'Mentoring', 'budget' => null, 'source' => 'DTI-NC'] + $activity);
        DB::table('audit_logs')->insert(['id' => 'l1', 'at' => '2027-01-08 02:15:00', 'user_id' => 'u1', 'year' => 2027, 'action' => 'activity.added', 'refs' => json_encode(['indicatorId' => 'i5', 'indicatorName' => 'MSMEs assisted', 'activity' => 'Trade fair', 'aboutUserId' => 'u1'])]);

        $this->artisan('migrate')->assertSuccessful();

        $this->assertDatabaseCount('activity_expenses', 1);
        $this->assertDatabaseHas('activity_expenses', ['activity_id' => 'a1', 'uacs' => '', 'expense' => '', 'amount' => 150000.5, 'source' => 'LGU']);
        $this->assertDatabaseHas('activities', ['id' => 'a1', 'source' => null]);
        $this->assertDatabaseHas('activities', ['id' => 'a2', 'source' => 'DTI-NC']);
        $this->assertSame(['activity' => 'Trade fair', 'aboutUserId' => 'u1'], json_decode(DB::table('audit_logs')->value('refs'), true));

        DB::table('indicators')->delete();
        $this->assertDatabaseCount('activities', 2);
        DB::table('plans')->delete();
        $this->assertDatabaseEmpty('activities');
    }

    private function insertUser(string $id, string $name, string $email): void
    {
        DB::table('users')->insert(['id' => $id, 'name' => $name, 'email' => $email, 'password' => 'x', 'division' => 'SDD', 'role' => 'employee', 'created_at' => now()]);
    }
}
