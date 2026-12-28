<?php

namespace Tests\Feature\Console\Commands;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class CreateAdminAccountTest extends TestCase
{
    use RefreshDatabase;

    public function test_creates_an_active_admin_that_can_sign_in(): void
    {
        $this->artisan('tracker:create-admin', ['--email' => 'admin@dti-bohol.local', '--name' => 'Office Admin', '--password' => 'strong-pass-1'])
            ->expectsOutputToContain('Created the admin account admin@dti-bohol.local.')
            ->assertSuccessful();

        $admin = User::query()->where('email', 'admin@dti-bohol.local')->sole();
        $this->assertTrue($admin->isAdmin());
        $this->assertTrue($admin->active);
        $this->assertSame('PMSU', $admin->division);
        $this->assertSame('officeadmin', $admin->username);
        $this->assertSame('', $admin->area);

        $this->post(route('login.attempt'), ['username' => 'officeadmin', 'password' => 'strong-pass-1'])
            ->assertRedirect(route('dashboard'));
    }

    public function test_generates_a_password_when_none_is_given(): void
    {
        $this->artisan('tracker:create-admin', ['--email' => 'admin@dti-bohol.local', '--name' => 'Office Admin'])
            ->expectsOutputToContain("It isn't shown again.")
            ->assertSuccessful();

        $this->assertDatabaseHas('users', ['email' => 'admin@dti-bohol.local', 'role' => 'admin']);
    }

    public function test_existing_account_becomes_an_active_admin_with_the_new_password(): void
    {
        $user = User::factory()->inactive()->create(['email' => 'lea.ramos@demo.local', 'name' => 'Lea Ramos', 'issued_password' => 'old-pass-123']);

        $this->artisan('tracker:create-admin', ['--email' => 'LEA.RAMOS@demo.local', '--password' => 'new-pass-123'])
            ->assertSuccessful();

        $user->refresh();
        $this->assertSame('Lea Ramos', $user->name);
        $this->assertTrue($user->isAdmin());
        $this->assertTrue($user->active);
        $this->assertTrue(Hash::check('new-pass-123', $user->password));
        $this->assertNull($user->issued_password);
        $this->assertDatabaseCount('users', 1);
    }

    public function test_username_option_is_used_to_sign_in(): void
    {
        $this->artisan('tracker:create-admin', ['--email' => 'admin@dti-bohol.local', '--name' => 'Office Admin', '--username' => 'dti.admin', '--password' => 'strong-pass-1'])
            ->assertSuccessful();

        $this->assertDatabaseHas('users', ['username' => 'dti.admin', 'email' => 'admin@dti-bohol.local', 'role' => 'admin']);
    }

    public function test_username_of_another_person_is_refused(): void
    {
        $other = User::factory()->create(['username' => 'dti.admin', 'role' => 'employee']);

        $this->artisan('tracker:create-admin', ['--email' => 'admin@dti-bohol.local', '--name' => 'Office Admin', '--username' => 'DTI.admin', '--password' => 'strong-pass-1'])
            ->expectsOutput('Another person already uses the username DTI.admin.')
            ->assertFailed();

        $this->assertFalse($other->refresh()->isAdmin());
        $this->assertDatabaseCount('users', 1);
    }

    public function test_email_with_several_accounts_asks_which_one(): void
    {
        User::factory()->create(['email' => 'maria.santos@demo.local', 'username' => 'maria.tubigon']);
        User::factory()->create(['email' => 'maria.santos@demo.local', 'username' => 'maria.ubay']);

        $this->artisan('tracker:create-admin', ['--email' => 'maria.santos@demo.local', '--password' => 'strong-pass-1'])
            ->expectsOutputToContain('Several accounts use that email.')
            ->assertFailed();

        $this->assertDatabaseMissing('users', ['role' => 'admin']);
    }

    public function test_password_shorter_than_8_characters_is_refused(): void
    {
        $this->artisan('tracker:create-admin', ['--email' => 'admin@dti-bohol.local', '--name' => 'Office Admin', '--password' => 'short'])
            ->expectsOutput('Use at least 8 characters for the password.')
            ->assertFailed();

        $this->assertDatabaseCount('users', 0);
    }

    public function test_invalid_email_is_refused(): void
    {
        $this->artisan('tracker:create-admin', ['--email' => 'not-an-email', '--name' => 'Office Admin'])
            ->expectsOutput('Enter a valid email address.')
            ->assertFailed();

        $this->assertDatabaseCount('users', 0);
    }
}
