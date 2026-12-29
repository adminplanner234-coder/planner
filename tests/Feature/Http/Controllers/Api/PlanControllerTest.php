<?php

namespace Tests\Feature\Http\Controllers\Api;

use App\Models\Activity;
use App\Models\Allocation;
use App\Models\Indicator;
use App\Models\Plan;
use App\Models\User;
use App\Models\UserNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PlanControllerTest extends TestCase
{
    use RefreshDatabase;

    public function test_plan_summary_counts_a_person_with_two_assigned_areas_once(): void
    {
        $indicator = Indicator::factory()->create();
        $tubigon = User::factory()->create(['email' => 'maria.santos@demo.local', 'area' => 'NC Tubigon']);
        $ubay = User::factory()->create(['email' => 'maria.santos@demo.local', 'area' => 'NC Ubay']);
        $ana = User::factory()->create();
        foreach ([$tubigon, $ubay, $ana] as $user) {
            Allocation::factory()->forIndicator($indicator)->create(['user_id' => $user->id]);
        }

        $this->actingAs(User::factory()->admin()->create())->getJson(route('api.plans.index'))
            ->assertOk()
            ->assertJsonPath('0.staff', 2);
    }

    public function test_deleting_a_draft_plan_deletes_its_activities(): void
    {
        $plan = Plan::factory()->draft()->create();
        $activity = Activity::factory()->create(['plan_year' => $plan->year]);

        $this->actingAs(User::factory()->admin()->create())->deleteJson(route('api.plans.destroy', $plan->year))->assertOk();

        $this->assertModelMissing($plan);
        $this->assertModelMissing($activity);
    }

    public function test_deleting_a_draft_plan_deletes_only_the_notifications_of_its_year(): void
    {
        $plan = Plan::factory()->draft()->create(['year' => 2028]);
        $employee = User::factory()->create();
        foreach ([2027, 2028] as $year) {
            UserNotification::query()->create(['id' => "n{$year}", 'to_user_id' => $employee->id, 'year' => $year, 'type' => 'reminder', 'month' => 0, 'at' => now()]);
        }

        $this->actingAs(User::factory()->admin()->create())->deleteJson(route('api.plans.destroy', $plan->year))->assertOk();

        $this->assertSame(['n2027'], UserNotification::query()->pluck('id')->all());
    }

    public function test_year_with_too_many_digits_is_not_found(): void
    {
        $this->actingAs(User::factory()->admin()->create())->getJson('/api/plans/99999999999999999999')->assertNotFound();
    }

    public function test_baseline_that_is_not_a_number_returns_422_and_creates_no_plan(): void
    {
        $indicator = Indicator::factory()->create();

        $this->actingAs(User::factory()->admin()->create())->postJson(route('api.plans.store'), [
            'year' => 2030, 'fromYear' => $indicator->plan_year, 'baselines' => [$indicator->id => 'many'],
        ])->assertUnprocessable()
            ->assertJsonPath('message', 'Use numbers only for the baselines.');

        $this->assertDatabaseMissing('plans', ['year' => 2030]);
    }
}
