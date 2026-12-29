<?php

namespace Tests\Feature\Http\Controllers\Api;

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
}
