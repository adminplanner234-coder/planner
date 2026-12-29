<?php

namespace Tests\Feature\Http\Controllers\Api;

use App\Models\Indicator;
use App\Models\Plan;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class IndicatorControllerTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['tracker.demo_today' => '2027-05-12']);
    }

    public function test_history_shows_a_linked_target_in_its_own_unit_after_its_percentage_changes(): void
    {
        $households = Indicator::factory()->create(['target' => 9000]);
        $rate = Indicator::factory()->percent()->create(['name' => 'Percent of households assisted']);
        $assisted = Indicator::factory()->create([
            'name' => 'No. of households assisted',
            'target' => 8100,
            'target_from' => ['of' => $households->id, 'factorOf' => $rate->id],
        ]);

        $this->actingAs(User::factory()->admin()->create())->putJson(route('api.indicators.update', $rate->id), [
            'name' => 'Percent of households assisted', 'category' => 'PGS', 'division' => 'SDD', 'type' => 'percent', 'target' => 0.8,
        ])->assertOk();

        $this->assertSame(7200.0, $assisted->fresh()->target);
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'indicator.edited',
            'detail' => 'target 90% → 80%; also updated No. of households assisted 8,100 → 7,200',
        ]);
    }

    #[DataProvider('newIndicatorsWithACircularTarget')]
    public function test_target_that_would_depend_on_itself_returns_422_and_is_not_saved(array $indicator): void
    {
        Indicator::factory()->create(['id' => 'itotal', 'computed' => ['kind' => 'sum']]);
        Indicator::factory()->create(['id' => 'ihalf', 'target_from' => ['of' => 'itotal', 'factor' => 0.5]]);

        $this->actingAs(User::factory()->admin()->create())->postJson(route('api.indicators.store'), [
            'name' => 'No. of new members', 'category' => 'PGS', 'division' => 'SDD', 'type' => 'count', 'parentId' => 'itotal', ...$indicator,
        ])->assertUnprocessable()
            ->assertJsonPath('message', 'That would make this target depend on itself. Pick another indicator.');

        $this->assertDatabaseCount('indicators', 2);
    }

    /**
     * @return array<string, array{array<string, mixed>}>
     */
    public static function newIndicatorsWithACircularTarget(): array
    {
        return [
            'linked to the total it is part of' => [['targetFrom' => ['of' => 'itotal', 'factor' => 0.5]]],
            'linked to a target that comes from that total' => [['targetFrom' => ['of' => 'ihalf', 'factor' => 0.5]]],
            'divides that total' => [['computed' => ['kind' => 'ratio', 'num' => 'itotal', 'den' => 'ihalf']]],
        ];
    }

    public function test_moving_an_indicator_under_its_own_sub_indicator_returns_422(): void
    {
        $group = Indicator::factory()->create();
        $part = Indicator::factory()->create(['plan_year' => $group->plan_year, 'parent_id' => $group->id]);

        $this->actingAs(User::factory()->admin()->create())->putJson(route('api.indicators.update', $group->id), [
            'name' => $group->name, 'category' => 'PGS', 'division' => 'SDD', 'type' => 'count', 'target' => 120, 'parentId' => $part->id,
        ])->assertUnprocessable()
            ->assertJsonPath('message', "An indicator can't be part of itself or of its own sub-indicators. Pick another one.");

        $this->assertNull($group->fresh()->parent_id);
    }

    public function test_indicator_part_of_one_that_no_longer_exists_returns_422(): void
    {
        $indicator = Indicator::factory()->create();

        $this->actingAs(User::factory()->admin()->create())->putJson(route('api.indicators.update', $indicator->id), [
            'name' => $indicator->name, 'category' => 'PGS', 'division' => 'SDD', 'type' => 'count', 'target' => 120, 'parentId' => 'igone',
        ])->assertUnprocessable()
            ->assertJsonPath('message', 'The indicator this one is part of no longer exists. Pick another one.');
    }

    public function test_new_sub_indicator_with_a_linked_target_updates_the_total_it_is_part_of(): void
    {
        $total = Indicator::factory()->create(['target' => null, 'computed' => ['kind' => 'sum']]);
        $households = Indicator::factory()->create(['target' => 200]);

        $this->actingAs(User::factory()->admin()->create())->postJson(route('api.indicators.store'), [
            'name' => 'No. of new members', 'category' => 'PGS', 'division' => 'SDD', 'type' => 'count',
            'parentId' => $total->id, 'targetFrom' => ['of' => $households->id, 'factor' => 0.25],
        ])->assertOk()->assertJsonPath('target', 50);

        $this->assertSame(50.0, $total->fresh()->target);
    }

    public function test_name_sent_as_a_list_returns_422_and_is_not_saved(): void
    {
        Plan::factory()->create();

        $this->actingAs(User::factory()->admin()->create())->postJson(route('api.indicators.store'), [
            'name' => ['No. of trainings'], 'category' => 'PGS', 'division' => 'SDD', 'type' => 'count',
        ])->assertUnprocessable();

        $this->assertDatabaseEmpty('indicators');
    }
}
