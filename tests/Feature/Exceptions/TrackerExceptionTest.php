<?php

namespace Tests\Feature\Exceptions;

use App\Exceptions\TrackerException;
use App\Models\Plan;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Log;
use Tests\TestCase;

class TrackerExceptionTest extends TestCase
{
    use RefreshDatabase;

    public function test_message_about_a_form_returns_422_and_stays_out_of_the_log(): void
    {
        Plan::factory()->create();
        $admin = User::factory()->admin()->create();
        Log::spy();

        $this->actingAs($admin)->postJson(route('api.indicators.store'), ['name' => ' '])
            ->assertUnprocessable()
            ->assertJsonPath('message', 'Enter the indicator name.');

        Log::shouldNotHaveReceived('error');
    }

    public function test_problem_of_the_server_is_logged(): void
    {
        Log::spy();

        report(new TrackerException("The mail server couldn't be reached.", 502));

        Log::shouldHaveReceived('error')->once();
    }
}
