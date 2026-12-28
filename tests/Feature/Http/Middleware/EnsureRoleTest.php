<?php

namespace Tests\Feature\Http\Middleware;

use App\Models\Plan;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class EnsureRoleTest extends TestCase
{
    use RefreshDatabase;

    public function test_employee_opening_an_admin_page_is_sent_to_their_start_page(): void
    {
        $this->actingAs(User::factory()->create())
            ->get(route('dashboard'))
            ->assertRedirect(route('my-targets'));
    }

    public function test_admin_opening_an_employee_page_is_sent_to_the_dashboard(): void
    {
        $this->actingAs(User::factory()->admin()->create())
            ->get(route('report'))
            ->assertRedirect(route('dashboard'));
    }

    public function test_employee_calling_an_admin_api_gets_403_with_a_message(): void
    {
        Plan::factory()->create();

        $this->actingAs(User::factory()->create())
            ->putJson(route('api.people.update'), ['name' => 'New Person'])
            ->assertForbidden()
            ->assertExactJson(['message' => 'Only admins can do this.']);

        $this->assertDatabaseMissing('users', ['name' => 'New Person']);
    }

    public function test_each_role_opens_the_pages_in_its_own_menu(): void
    {
        Plan::factory()->create();

        $this->actingAs(User::factory()->admin()->create())->get(route('dashboard'))
            ->assertOk()
            ->assertViewIs('pages.admin.dashboard.index')
            ->assertSee('data-route="review"', false)
            ->assertDontSee('data-route="my-targets"', false);

        $this->actingAs(User::factory()->create())->get(route('my-targets'))
            ->assertOk()
            ->assertViewIs('pages.employee.my-targets.index')
            ->assertSee('data-route="report"', false)
            ->assertDontSee('data-route="review"', false);
    }
}
