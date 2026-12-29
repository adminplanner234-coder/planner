<?php

namespace Tests\Feature\Http\Controllers\Api;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PreferenceControllerTest extends TestCase
{
    use RefreshDatabase;

    public function test_soft_pink_keeps_the_accent_the_person_picked_before(): void
    {
        $user = User::factory()->create(['prefs' => ['theme' => 'light', 'accent' => 'teal']]);

        $this->actingAs($user)
            ->patchJson(route('api.preferences.update'), ['theme' => 'pink', 'accent' => 'rose', 'ownAccent' => 'teal'])
            ->assertOk()
            ->assertExactJson(['theme' => 'pink', 'accent' => 'rose', 'ownAccent' => 'teal']);

        $this->assertSame('teal', $user->fresh()->prefs['ownAccent']);
    }
}
