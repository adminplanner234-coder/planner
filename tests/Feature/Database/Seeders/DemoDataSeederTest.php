<?php

namespace Tests\Feature\Database\Seeders;

use App\Models\Activity;
use App\Models\ActivityExpense;
use App\Models\Plan;
use App\Models\Submission;
use App\Models\User;
use Database\Seeders\DemoDataSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class DemoDataSeederTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local'); // the seeder deletes the uploaded proof files
        config(['tracker.demo_today' => '2027-05-12']);
    }

    public function test_seeds_the_same_sample_data_as_the_prototype(): void
    {
        $this->seed(DemoDataSeeder::class);

        $this->assertSame([2026 => 'published', 2027 => 'published'], Plan::query()->orderBy('year')->pluck('status', 'year')->all());
        $this->assertSame(13, User::query()->count());
        $this->assertSame(61, Plan::query()->find(2027)->indicators()->count());
        $this->assertSame(413, Submission::query()->where('plan_year', 2027)->count());
        $this->assertSame(1284, Submission::query()->where('plan_year', 2026)->count());
        $this->assertSame(7, Activity::query()->where('plan_year', 2027)->count());
        $this->assertSame(254000.0, (float) ActivityExpense::query()->sum('amount'));
        $this->assertDatabaseCount('audit_logs', 3371);
        $this->assertDatabaseCount('user_notifications', 127);
    }

    public function test_demo_accounts_sign_in_with_the_demo_password(): void
    {
        $this->seed(DemoDataSeeder::class);

        $this->post(route('login.attempt'), ['username' => 'rosariolim', 'password' => 'demo1234'])
            ->assertRedirect(route('dashboard'));
        $this->assertSame('demo1234', User::query()->where('username', 'mariasantosncTubigon')->sole()->issuedPassword());
        $this->assertNull(User::query()->where('username', 'rosariolim')->sole()->issued_password);
    }
}
