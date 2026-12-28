<?php

namespace Tests\Feature\Http\Middleware;

use App\Jobs\CopyToSupabase;
use App\Models\Plan;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class BumpRevisionTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_saved_change_gives_open_pages_a_new_revision(): void
    {
        Plan::factory()->create();
        $user = User::factory()->create();
        $before = $this->actingAs($user)->getJson(route('api.revision'))->json('rev');

        $this->actingAs($user)->patchJson(route('api.preferences.update'), ['theme' => 'dark'])->assertOk();

        $this->assertNotSame($before, $this->actingAs($user)->getJson(route('api.revision'))->json('rev'));
    }

    public function test_a_refused_change_keeps_the_revision(): void
    {
        Plan::factory()->create();
        $user = User::factory()->create();
        $before = $this->actingAs($user)->getJson(route('api.revision'))->json('rev');

        $this->actingAs($user)->postJson(route('api.submissions.withdraw', 'missing'))->assertUnprocessable();

        $this->assertSame($before, $this->actingAs($user)->getJson(route('api.revision'))->json('rev'));
    }

    public function test_a_saved_change_updates_the_copy_on_supabase_in_the_background(): void
    {
        Queue::fake([CopyToSupabase::class]);
        config(['database.connections.supabase.host' => 'db.example.test']);
        Plan::factory()->create();

        $this->actingAs(User::factory()->create())->patchJson(route('api.preferences.update'), ['theme' => 'dark'])->assertOk();

        Queue::connection('background')->assertPushed(CopyToSupabase::class, 1);
    }

    public function test_nothing_is_copied_while_supabase_is_not_set_up(): void
    {
        Queue::fake([CopyToSupabase::class]);
        Plan::factory()->create();

        $this->actingAs(User::factory()->create())->patchJson(route('api.preferences.update'), ['theme' => 'dark'])->assertOk();

        Queue::assertNotPushed(CopyToSupabase::class);
    }
}
