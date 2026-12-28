<?php

namespace Tests\Feature\Http\Middleware;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class EnsureAccountIsActiveTest extends TestCase
{
    use RefreshDatabase;

    public function test_turned_off_account_opening_a_page_is_signed_out(): void
    {
        $this->actingAs(User::factory()->inactive()->create())
            ->get(route('my-targets'))
            ->assertRedirect(route('login'))
            ->assertSessionHasErrors(['username' => 'This account is turned off. Ask your admin to turn it back on.']);

        $this->assertGuest();
    }

    public function test_turned_off_account_calling_the_api_gets_401(): void
    {
        $this->actingAs(User::factory()->inactive()->create())
            ->getJson(route('api.context'))
            ->assertUnauthorized()
            ->assertJsonPath('message', 'This account is turned off. Ask your admin to turn it back on.');
    }
}
