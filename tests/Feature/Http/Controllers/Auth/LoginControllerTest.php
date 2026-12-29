<?php

namespace Tests\Feature\Http\Controllers\Auth;

use App\Models\Plan;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class LoginControllerTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['tracker.demo_today' => '2027-05-12', 'tracker.demo_mode' => true]);
    }

    public function test_guest_opening_a_page_is_redirected_to_sign_in(): void
    {
        $this->get('/dashboard')->assertRedirect(route('login'));
    }

    public function test_sign_in_page_renders_the_cover_year_and_demo_accounts(): void
    {
        User::factory()->create(['id' => 'u2', 'name' => 'Maria Santos', 'username' => 'mariasantosncTubigon', 'area' => 'NC Tubigon', 'division' => 'SDD']);

        $this->get(route('login'))
            ->assertOk()
            ->assertViewIs('auth.login.index')
            ->assertSeeText('2027')
            ->assertSee('data-username="mariasantosncTubigon" data-role="employee"', false)
            ->assertSeeText('NC Tubigon, SDD')
            ->assertSeeText('demo1234');
    }

    public function test_sign_in_page_offers_signing_in_as_employee_or_admin(): void
    {
        $this->get(route('login'))
            ->assertOk()
            ->assertSeeText('Sign in as')
            ->assertSee('name="role" value="employee"', false)
            ->assertSee('name="role" value="admin"', false);
    }

    public function test_sign_in_page_hides_the_demo_accounts_outside_demo_mode(): void
    {
        config(['tracker.demo_mode' => false]);
        User::factory()->create(['id' => 'u2', 'username' => 'mariasantosncTubigon']);

        $this->get(route('login'))->assertOk()->assertDontSee('mariasantosncTubigon');
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function startPages(): array
    {
        return [
            'admin opens the dashboard' => ['admin', 'dashboard'],
            'employee opens my targets' => ['employee', 'my-targets'],
        ];
    }

    #[DataProvider('startPages')]
    public function test_valid_credentials_sign_in_and_open_the_start_page(string $role, string $startRoute): void
    {
        Plan::factory()->create();
        $user = User::factory()->create(['role' => $role, 'password' => 'demo1234']);

        $this->post(route('login.attempt'), ['username' => strtoupper($user->username), 'password' => 'demo1234'])
            ->assertRedirect(route($startRoute));

        $this->assertAuthenticatedAs($user);
        $this->assertDatabaseHas('audit_logs', ['action' => 'session.signin', 'user_id' => $user->id]);
    }

    #[DataProvider('startPages')]
    public function test_signing_in_as_the_account_role_opens_the_start_page(string $role, string $startRoute): void
    {
        Plan::factory()->create();
        $user = User::factory()->create(['role' => $role, 'password' => 'demo1234']);

        $this->post(route('login.attempt'), ['username' => $user->username, 'password' => 'demo1234', 'role' => $role])
            ->assertRedirect(route($startRoute));

        $this->assertAuthenticatedAs($user);
    }

    /**
     * @return array<string, array{string, string, string}>
     */
    public static function wrongSignInAs(): array
    {
        return [
            'admin account signing in as employee' => ['admin', 'employee', 'This is an admin account. Choose "Admin" above, then sign in.'],
            'employee account signing in as admin' => ['employee', 'admin', 'This is an employee account. Choose "Employee" above, then sign in.'],
        ];
    }

    #[DataProvider('wrongSignInAs')]
    public function test_signing_in_as_the_other_role_is_refused_with_a_message(string $accountRole, string $signInAs, string $message): void
    {
        $user = User::factory()->create(['role' => $accountRole, 'password' => 'demo1234']);

        $this->from(route('login'))
            ->post(route('login.attempt'), ['username' => $user->username, 'password' => 'demo1234', 'role' => $signInAs])
            ->assertRedirect(route('login'))
            ->assertSessionHasErrors(['username' => $message])
            ->assertSessionHasInput('role', $signInAs);

        $this->assertGuest();
        $this->assertDatabaseMissing('audit_logs', ['action' => 'session.signin', 'user_id' => $user->id]);
    }

    public function test_wrong_password_with_the_other_role_does_not_reveal_the_account_role(): void
    {
        $admin = User::factory()->admin()->create(['password' => 'demo1234']);

        $this->post(route('login.attempt'), ['username' => $admin->username, 'password' => 'wrong-password', 'role' => 'employee'])
            ->assertSessionHasErrors(['username' => 'The username or password is incorrect. Ask your admin if you forgot them.']);

        $this->assertGuest();
    }

    public function test_unknown_sign_in_as_value_is_ignored(): void
    {
        Plan::factory()->create();
        $user = User::factory()->create(['role' => 'employee', 'password' => 'demo1234']);

        $this->post(route('login.attempt'), ['username' => $user->username, 'password' => 'demo1234', 'role' => 'superuser'])
            ->assertRedirect(route('my-targets'));

        $this->assertAuthenticatedAs($user);
    }

    public function test_wrong_password_is_refused_with_a_message(): void
    {
        $user = User::factory()->create(['password' => 'demo1234']);

        $this->from(route('login'))
            ->post(route('login.attempt'), ['username' => $user->username, 'password' => 'wrong-password'])
            ->assertRedirect(route('login'))
            ->assertSessionHasErrors(['username' => 'The username or password is incorrect. Ask your admin if you forgot them.']);

        $this->assertGuest();
    }

    public function test_password_with_a_space_around_it_signs_in(): void
    {
        Plan::factory()->create();
        $user = User::factory()->create(['password' => 'demo1234']);

        $this->post(route('login.attempt'), ['username' => $user->username, 'password' => ' demo1234 '])
            ->assertRedirect(route('my-targets'));

        $this->assertAuthenticatedAs($user);
    }

    public function test_username_sent_as_a_list_is_refused_with_a_message(): void
    {
        $this->post(route('login.attempt'), ['username' => ['maria'], 'password' => 'demo1234'])
            ->assertSessionHasErrors(['username' => 'Enter your username and password.']);

        $this->assertGuest();
    }

    public function test_email_instead_of_a_username_is_refused_with_a_hint(): void
    {
        $user = User::factory()->create(['password' => 'demo1234']);

        $this->post(route('login.attempt'), ['username' => $user->email, 'password' => 'demo1234'])
            ->assertSessionHasErrors(['username' => "Sign in with your username, not your email. It's in the sign-in details your admin sent you."]);

        $this->assertGuest();
    }

    public function test_each_assigned_area_of_one_person_signs_in_to_its_own_account(): void
    {
        Plan::factory()->create();
        User::factory()->create(['email' => 'maria.santos@demo.local', 'area' => 'NC Tubigon', 'password' => 'tubigon-pass']);
        $ubay = User::factory()->create(['email' => 'maria.santos@demo.local', 'area' => 'NC Ubay', 'password' => 'ubay-pass-1']);

        $this->post(route('login.attempt'), ['username' => $ubay->username, 'password' => 'ubay-pass-1'])
            ->assertRedirect(route('my-targets'));

        $this->assertAuthenticatedAs($ubay);
    }

    public function test_turned_off_account_is_refused_with_a_message(): void
    {
        $user = User::factory()->inactive()->create(['password' => 'demo1234']);

        $this->post(route('login.attempt'), ['username' => $user->username, 'password' => 'demo1234'])
            ->assertSessionHasErrors(['username' => 'This account is turned off. Ask your admin to turn it back on.']);

        $this->assertGuest();
    }

    public function test_sign_out_returns_to_the_sign_in_page(): void
    {
        $this->actingAs(User::factory()->create())
            ->post(route('logout'))
            ->assertRedirect(route('login'));

        $this->assertGuest();
    }
}
