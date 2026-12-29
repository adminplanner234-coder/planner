<?php

namespace Tests\Feature\Http\Controllers\Api;

use App\Models\Plan;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ProfileControllerTest extends TestCase
{
    use RefreshDatabase;

    public function test_new_name_applies_to_every_account_of_the_same_person(): void
    {
        $admin = User::factory()->admin()->create(['name' => 'Rosa Lim', 'email' => 'rosa.lim@demo.local']);
        $sameOwner = User::factory()->create(['name' => 'Rosa Lim', 'email' => 'Rosa.Lim@demo.local']);
        $other = User::factory()->create(['name' => 'Ana Cruz']);

        $this->actingAs($admin)->patchJson(route('api.profile.update'), ['name' => 'Rosario Lim'])
            ->assertOk()
            ->assertJsonPath('name', 'Rosario Lim');

        $this->assertSame('Rosario Lim', $sameOwner->refresh()->name);
        $this->assertSame('Ana Cruz', $other->refresh()->name);
    }

    public function test_name_that_is_too_long_returns_422_and_is_not_saved(): void
    {
        $admin = User::factory()->admin()->create(['name' => 'Rosa Lim']);

        $this->actingAs($admin)->patchJson(route('api.profile.update'), ['name' => str_repeat('a', 256)])
            ->assertUnprocessable()
            ->assertJsonPath('message', 'Use a shorter name.');

        $this->assertSame('Rosa Lim', $admin->refresh()->name);
    }

    public function test_new_password_typed_with_a_space_at_the_end_signs_in_the_same_way(): void
    {
        Plan::factory()->create();
        $admin = User::factory()->admin()->create(['password' => 'old-password']);

        $this->actingAs($admin)->postJson(route('api.profile.password'), ['current' => 'old-password', 'next' => 'new-password '])->assertOk();
        $this->post(route('logout'));
        $this->post(route('login.attempt'), ['username' => $admin->username, 'password' => 'new-password '])->assertSessionHasNoErrors();

        $this->assertAuthenticatedAs($admin);
    }
}
