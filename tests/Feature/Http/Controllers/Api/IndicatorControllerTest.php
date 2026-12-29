<?php

namespace Tests\Feature\Http\Controllers\Api;

use App\Models\Indicator;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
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
}
