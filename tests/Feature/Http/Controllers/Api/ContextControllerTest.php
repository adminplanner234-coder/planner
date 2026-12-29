<?php

namespace Tests\Feature\Http\Controllers\Api;

use App\Models\Plan;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ContextControllerTest extends TestCase
{
    use RefreshDatabase;

    public function test_employee_does_not_get_usernames_or_emails_of_other_accounts(): void
    {
        Plan::factory()->create();
        $viewer = User::factory()->create(['id' => 'u1']);
        User::factory()->create(['id' => 'u2', 'name' => 'Ana Cruz', 'area' => 'NC Loon', 'division' => 'SDD', 'created_at' => now()->addMinute()]);

        $this->actingAs($viewer)->getJson(route('api.context'))
            ->assertOk()
            ->assertJsonPath('users.0.username', $viewer->username)
            ->assertJsonPath('users.1', ['id' => 'u2', 'name' => 'Ana Cruz', 'area' => 'NC Loon', 'division' => 'SDD', 'role' => 'employee', 'active' => true]);
    }

    public function test_admin_gets_the_username_and_email_of_every_account(): void
    {
        Plan::factory()->create();
        $employee = User::factory()->create(['id' => 'u1']);

        $this->actingAs(User::factory()->admin()->create(['id' => 'u2', 'created_at' => now()->addMinute()]))->getJson(route('api.context'))
            ->assertOk()
            ->assertJsonPath('users.0.username', $employee->username)
            ->assertJsonPath('users.0.email', $employee->email)
            ->assertJsonMissingPath('users.0.password');
    }

    public function test_context_uses_this_year_before_any_plan_exists(): void
    {
        config(['tracker.demo_today' => '2027-05-12']);

        $this->actingAs(User::factory()->admin()->create())->getJson(route('api.context'))
            ->assertOk()
            ->assertJsonPath('year', 2027)
            ->assertJsonPath('noPlan', true);
    }
}
