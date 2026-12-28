<?php

namespace Tests\Feature\Http\Controllers\Api;

use App\Models\Activity;
use App\Models\ActivityExpense;
use App\Models\Plan;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class ActivityControllerTest extends TestCase
{
    use RefreshDatabase;

    public function test_employee_adds_an_activity_with_a_budget_from_two_fund_sources(): void
    {
        Plan::factory()->create();
        $user = User::factory()->create();

        $this->actingAs($user)->postJson(route('api.activities.store'), [
            'activity' => 'Trade fair', 'from' => 6, 'to' => 7,
            'allocations' => [
                ['id' => '', 'uacs' => '5020101000', 'amount' => 30000, 'source' => 'LGU'],
                ['id' => '', 'uacs' => '5029903000', 'amount' => 1250.5, 'source' => 'Barangay fund'],
            ],
        ])
            ->assertOk()
            ->assertJsonPath('userId', $user->id)
            ->assertJsonPath('allocations.0.expense', 'Traveling Expenses - Local')
            ->assertJsonPath('allocations.1.amount', 1250.5)
            ->assertJsonPath('allocations.1.source', 'Barangay fund');

        $this->assertDatabaseHas('activities', ['activity' => 'Trade fair', 'user_id' => $user->id, 'from_month' => 6, 'to_month' => 7]);
        $this->assertDatabaseCount('activity_expenses', 2);
        $this->assertSame(['activity.added', 'budget.added', 'budget.added'], $this->actions());
    }

    /**
     * @return array<string, array{array<string, mixed>, string}>
     */
    public static function expensesWithAMistake(): array
    {
        return [
            'no type' => [['uacs' => '', 'amount' => 5000, 'source' => 'LGU'], 'Choose the type of expense.'],
            'type not on the list' => [['uacs' => '9999999999', 'amount' => 5000, 'source' => 'LGU'], 'Choose the type of expense.'],
            'no amount' => [['uacs' => '5020101000', 'amount' => 0, 'source' => 'LGU'], 'Enter the amount as a number above 0, like 5000.'],
            'amount too large' => [['uacs' => '5020101000', 'amount' => 99999999999999, 'source' => 'LGU'], 'That amount is too large. Check it for extra digits.'],
            'no fund source' => [['uacs' => '5020101000', 'amount' => 5000, 'source' => ' '], 'Choose the fund source of each expense.'],
        ];
    }

    /**
     * @param  array<string, mixed>  $expense
     */
    #[DataProvider('expensesWithAMistake')]
    public function test_mistake_in_an_expense_returns_422_and_saves_nothing(array $expense, string $message): void
    {
        Plan::factory()->create();

        $this->actingAs(User::factory()->create())->postJson(route('api.activities.store'), [
            'activity' => 'Trade fair', 'from' => 0, 'to' => 0, 'allocations' => [$expense],
        ])
            ->assertUnprocessable()
            ->assertJsonPath('message', $message);

        $this->assertDatabaseEmpty('activities');
        $this->assertDatabaseEmpty('audit_logs');
    }

    public function test_saving_the_budget_adds_edits_and_removes_only_the_expenses_that_changed(): void
    {
        $user = User::factory()->create();
        $activity = Activity::factory()->create(['user_id' => $user->id, 'activity' => 'Trade fair']);
        $same = ActivityExpense::factory()->create(['activity_id' => $activity->id]);
        $changed = ActivityExpense::factory()->create(['activity_id' => $activity->id]);
        $removed = ActivityExpense::factory()->create(['activity_id' => $activity->id]);

        $this->actingAs($user)->putJson(route('api.activities.update', $activity->id), [
            'activity' => 'Trade fair', 'from' => 0, 'to' => 11,
            'allocations' => [
                ['id' => $same->id, 'uacs' => $same->uacs, 'amount' => 5000, 'source' => 'DTI-NC'],
                ['id' => $changed->id, 'uacs' => $changed->uacs, 'amount' => 7000, 'source' => 'DTI-NC'],
                ['id' => '', 'uacs' => '5029903000', 'amount' => 100, 'source' => 'LGU'],
            ],
        ])
            ->assertOk()
            ->assertJsonCount(3, 'allocations')
            ->assertJsonPath('allocations.1.amount', 7000);

        $this->assertModelMissing($removed);
        $this->assertSame(['budget.edited', 'budget.added', 'budget.deleted'], $this->actions());
    }

    public function test_expense_saved_without_a_type_can_stay_as_it_is(): void
    {
        $user = User::factory()->create();
        $activity = Activity::factory()->create(['user_id' => $user->id]);
        $old = ActivityExpense::factory()->create(['activity_id' => $activity->id, 'uacs' => '', 'expense' => '', 'source' => '']);

        $this->actingAs($user)->putJson(route('api.activities.update', $activity->id), [
            'activity' => 'New wording', 'from' => 0, 'to' => 11,
            'allocations' => [['id' => $old->id, 'uacs' => '', 'amount' => 5000, 'source' => '']],
        ])->assertOk()->assertJsonPath('activity', 'New wording');

        $this->assertModelExists($old);
        $this->assertSame(['activity.edited'], $this->actions());
    }

    public function test_deleting_an_activity_deletes_its_budget(): void
    {
        $user = User::factory()->create();
        $activity = Activity::factory()->create(['user_id' => $user->id]);
        ActivityExpense::factory()->create(['activity_id' => $activity->id]);

        $this->actingAs($user)->deleteJson(route('api.activities.destroy', $activity->id))->assertOk();

        $this->assertModelMissing($activity);
        $this->assertDatabaseEmpty('activity_expenses');
    }

    public function test_changing_an_activity_of_another_account_returns_422(): void
    {
        $activity = Activity::factory()->create(['activity' => 'Trade fair']);

        $this->actingAs(User::factory()->create())->putJson(route('api.activities.update', $activity->id), ['activity' => 'Changed', 'from' => 0, 'to' => 11])
            ->assertUnprocessable()
            ->assertJsonPath('message', 'That activity no longer exists.');

        $this->assertSame('Trade fair', $activity->refresh()->activity);
    }

    /**
     * What was noted in History, in order.
     *
     * @return array<int, string>
     */
    private function actions(): array
    {
        return DB::table('audit_logs')->orderBy('seq')->pluck('action')->all();
    }
}
