<?php

namespace Tests\Feature\Http\Controllers\Api;

use App\Models\Plan;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ReminderControllerTest extends TestCase
{
    use RefreshDatabase;

    public function test_reminder_notifies_the_picked_staff_and_skips_accounts_that_do_not_exist(): void
    {
        Plan::factory()->create();
        $employee = User::factory()->create();

        $this->actingAs(User::factory()->admin()->create())
            ->postJson(route('api.reminders.store'), ['userIds' => [$employee->id, 'ugone'], 'month' => 3])
            ->assertOk()
            ->assertExactJson(['sent' => 1]);

        $this->assertDatabaseCount('user_notifications', 1);
        $this->assertDatabaseHas('user_notifications', ['to_user_id' => $employee->id, 'type' => 'reminder', 'month' => 3]);
    }

    public function test_reminder_without_a_plan_returns_422(): void
    {
        config(['tracker.demo_today' => '2027-05-12']);

        $this->actingAs(User::factory()->admin()->create())
            ->postJson(route('api.reminders.store'), ['userIds' => [User::factory()->create()->id], 'month' => 3])
            ->assertUnprocessable()
            ->assertJsonPath('message', "There's no 2027 plan yet.");

        $this->assertDatabaseCount('reminders', 0);
    }
}
