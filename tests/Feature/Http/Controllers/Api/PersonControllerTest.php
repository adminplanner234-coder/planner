<?php

namespace Tests\Feature\Http\Controllers\Api;

use App\Mail\SignInDetails;
use App\Models\User;
use Illuminate\Encryption\Encrypter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\Mailer\Exception\TransportException;
use Symfony\Component\Mailer\SentMessage;
use Symfony\Component\Mailer\Transport\AbstractTransport;
use Symfony\Component\Mime\Exception\RfcComplianceException;
use Tests\TestCase;

class PersonControllerTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_creates_a_person_with_an_account_for_each_assigned_area(): void
    {
        $response = $this->actingAs(User::factory()->admin()->create())->putJson(route('api.people.update'), $this->person([
            $this->account('learamosncTubigon', 'NC Tubigon', 'tubigon-pass'),
            $this->account('learamosncUbay', 'NC Ubay', 'ubay-pass-1'),
        ]));

        $response->assertOk()
            ->assertJsonCount(2)
            ->assertJsonPath('0.area', 'NC Tubigon')
            ->assertJsonPath('0.isNew', true)
            ->assertJsonPath('0.signInChanged', true)
            ->assertJsonPath('1.username', 'learamosncUbay')
            ->assertJsonMissingPath('0.password');

        $ubay = User::query()->where('username', 'learamosncUbay')->sole();
        $this->assertSame('Lea Ramos', $ubay->name);
        $this->assertSame('CPD', $ubay->division);
        $this->assertTrue(Hash::check('ubay-pass-1', $ubay->password));
        $this->assertSame(2, User::query()->where('email', 'lea.ramos@demo.local')->count());
        $this->assertDatabaseHas('audit_logs', ['action' => 'user.added', 'detail' => 'Employee, NC Ubay, CPD. Username learamosncUbay']);
    }

    /**
     * @return array<string, array{array<int, array<string, mixed>>, int, string, string}>
     */
    public static function accountsWithAMistake(): array
    {
        $account = fn (string $username, string $area, string $password) => ['username' => $username, 'area' => $area, 'password' => $password];

        return [
            'no area' => [[$account('lea.ramos', '', 'tubigon-pass')], 0, 'area', 'Choose the assigned area.'],
            'same area twice' => [[$account('lea.one', 'NC Ubay', 'tubigon-pass'), $account('lea.two', 'nc ubay', 'ubay-pass-1')], 1, 'area', 'nc ubay is listed twice. Each area needs only one account.'],
            'no username' => [[$account('', 'NC Ubay', 'tubigon-pass')], 0, 'user', 'Enter a username for NC Ubay.'],
            'username with a space' => [[$account('lea ramos', 'NC Ubay', 'tubigon-pass')], 0, 'user', 'Use 4 or more letters, numbers, dots or dashes for the username for NC Ubay, with no spaces.'],
            'username of someone else' => [[$account('TAKEN.name', 'NC Ubay', 'tubigon-pass')], 0, 'user', 'Ana Cruz - NC Loon already uses the username TAKEN.name. Each account needs its own.'],
            'same username twice' => [[$account('lea.ramos', 'NC Ubay', 'tubigon-pass'), $account('Lea.Ramos', 'NC Loon', 'ubay-pass-1')], 1, 'user', 'The username Lea.Ramos is used twice here. Each area needs its own.'],
            'no password on a new account' => [[$account('lea.ramos', 'NC Ubay', '')], 0, 'pass', 'Set a password for NC Ubay.'],
            'short password' => [[$account('lea.ramos', 'NC Ubay', 'short')], 0, 'pass', 'Use at least 8 characters for the password.'],
            'same password twice' => [[$account('lea.one', 'NC Ubay', 'tubigon-pass'), $account('lea.two', 'NC Loon', 'tubigon-pass')], 1, 'pass', 'Lea Ramos already uses that password for another area. Use a different one for NC Loon.'],
        ];
    }

    /**
     * @param  array<int, array<string, mixed>>  $accounts
     */
    #[DataProvider('accountsWithAMistake')]
    public function test_mistake_in_one_account_returns_422_with_the_box_to_fix_and_saves_nothing(array $accounts, int $row, string $field, string $message): void
    {
        $admin = User::factory()->admin()->create();
        User::factory()->create(['name' => 'Ana Cruz', 'username' => 'taken.name', 'area' => 'NC Loon']);

        $this->actingAs($admin)->putJson(route('api.people.update'), $this->person($accounts))
            ->assertUnprocessable()
            ->assertExactJson(['message' => $message, 'row' => $row, 'field' => $field]);

        $this->assertDatabaseMissing('users', ['name' => 'Lea Ramos']);
        $this->assertDatabaseEmpty('audit_logs');
    }

    /**
     * @return array<string, array{array<string, string>, string}>
     */
    public static function peopleWithAMistake(): array
    {
        return [
            'no name' => [['name' => ' '], 'Enter the full name.'],
            'name too long to save' => [['name' => str_repeat('a', 256)], 'Use a shorter name.'],
            'email without a domain' => [['email' => 'lea.ramos'], 'Enter a valid email address.'],
            'email with two dots in a row' => [['email' => 'lea.ramos@demo..local'], 'Enter a valid email address.'],
            'email with a dot before the @' => [['email' => 'lea.ramos.@demo.local'], 'Enter a valid email address.'],
            'email too long to save' => [['email' => 'lea@'.str_repeat('demo.', 51).'local'], 'Enter a valid email address.'],
        ];
    }

    /**
     * @param  array<string, string>  $mistake
     */
    #[DataProvider('peopleWithAMistake')]
    public function test_mistake_in_the_name_or_email_returns_422_and_saves_nothing(array $mistake, string $message): void
    {
        $this->actingAs(User::factory()->admin()->create())->putJson(route('api.people.update'), $this->person([
            $this->account('learamosncUbay', 'NC Ubay', 'ubay-pass-1'),
        ], $mistake))
            ->assertUnprocessable()
            ->assertExactJson(['message' => $message]);

        $this->assertDatabaseMissing('users', ['username' => 'learamosncUbay']);
    }

    public function test_area_can_be_added_to_someone_who_already_has_an_account(): void
    {
        $tubigon = User::factory()->create(['name' => 'Lea Ramos', 'email' => 'lea.ramos@demo.local', 'area' => 'NC Tubigon', 'division' => 'SDD']);

        $this->actingAs(User::factory()->admin()->create())->putJson(route('api.people.update'), $this->person([
            $this->account('learamosncUbay', 'NC Ubay', 'ubay-pass-1'),
        ], ['email' => 'LEA.RAMOS@demo.local']))->assertOk();

        $this->assertDatabaseHas('users', ['username' => 'learamosncUbay', 'area' => 'NC Ubay']);
        $this->assertSame('NC Tubigon', $tubigon->refresh()->area);
    }

    public function test_email_of_another_person_returns_422(): void
    {
        User::factory()->create(['name' => 'Ana Cruz', 'email' => 'ana.cruz@demo.local']);

        $this->actingAs(User::factory()->admin()->create())->putJson(route('api.people.update'), $this->person([
            $this->account('learamosncUbay', 'NC Ubay', 'ubay-pass-1'),
        ], ['email' => 'ana.cruz@demo.local']))
            ->assertUnprocessable()
            ->assertJsonPath('message', 'That email belongs to Ana Cruz. Use the same name to add areas for them, or a different email.');

        $this->assertDatabaseMissing('users', ['username' => 'learamosncUbay']);
    }

    public function test_editing_keeps_an_empty_password_and_renames_the_persons_other_accounts(): void
    {
        $tubigon = User::factory()->create(['name' => 'Lea Ramos', 'email' => 'lea.ramos@demo.local', 'username' => 'lea.tubigon', 'area' => 'NC Tubigon', 'division' => 'CPD', 'password' => 'tubigon-pass']);
        $ubay = User::factory()->create(['name' => 'Lea Ramos', 'email' => 'lea.ramos@demo.local', 'area' => 'NC Ubay']);

        $this->actingAs(User::factory()->admin()->create())->putJson(route('api.people.update'), $this->person([
            ['id' => $tubigon->id] + $this->account('lea.tubigon', 'NC Loon', ''),
        ], ['name' => 'Lea Reyes']))
            ->assertOk()
            ->assertJsonPath('0.isNew', false)
            ->assertJsonPath('0.signInChanged', true);

        $tubigon->refresh();
        $this->assertSame('NC Loon', $tubigon->area);
        $this->assertTrue(Hash::check('tubigon-pass', $tubigon->password));
        $this->assertSame('Lea Reyes', $ubay->refresh()->name);
        $this->assertSame('NC Ubay', $ubay->area);
        $this->assertDatabaseHas('audit_logs', ['action' => 'user.edited', 'detail' => 'name Lea Ramos → Lea Reyes; assigned area NC Tubigon → NC Loon']);
        $this->assertDatabaseMissing('audit_logs', ['action' => 'user.password']);
    }

    public function test_password_the_person_already_uses_for_another_area_returns_422(): void
    {
        User::factory()->create(['name' => 'Lea Ramos', 'email' => 'lea.ramos@demo.local', 'area' => 'NC Tubigon', 'password' => 'tubigon-pass']);

        $this->actingAs(User::factory()->admin()->create())->putJson(route('api.people.update'), $this->person([
            $this->account('learamosncUbay', 'NC Ubay', 'tubigon-pass'),
        ]))
            ->assertUnprocessable()
            ->assertJsonPath('field', 'pass');

        $this->assertDatabaseMissing('users', ['username' => 'learamosncUbay']);
    }

    public function test_area_of_an_archived_account_says_that_it_is_in_the_archive(): void
    {
        User::factory()->inactive()->create(['name' => 'Lea Ramos', 'email' => 'lea.ramos@demo.local', 'area' => 'NC Ubay']);

        $this->actingAs(User::factory()->admin()->create())->putJson(route('api.people.update'), $this->person([
            $this->account('learamosncUbay', 'NC Ubay', 'ubay-pass-1'),
        ]))
            ->assertUnprocessable()
            ->assertJsonPath('message', "Lea Ramos already has an account for NC Ubay. It's in the Archive, where you can restore or delete it.");
    }

    public function test_admin_cannot_turn_off_their_own_account(): void
    {
        $admin = User::factory()->admin()->create(['username' => 'office.admin']);

        $this->actingAs($admin)->putJson(route('api.people.update'), [
            'name' => $admin->name, 'email' => $admin->email, 'division' => 'PMSU', 'role' => 'admin',
            'accounts' => [['id' => $admin->id, 'username' => 'office.admin', 'area' => '', 'password' => '', 'active' => false]],
        ])
            ->assertUnprocessable()
            ->assertJsonPath('message', "You can't turn off your own account or change its role.");

        $this->assertTrue($admin->refresh()->active);
    }

    public function test_admin_sees_the_passwords_given_to_employees_again(): void
    {
        $admin = User::factory()->admin()->create();
        $this->actingAs($admin)->putJson(route('api.people.update'), $this->person([
            $this->account('learamosncTubigon', 'NC Tubigon', 'tubigon-pass'),
            $this->account('learamosncUbay', 'NC Ubay', 'ubay-pass-1'),
        ]))->assertOk()->assertJsonMissingPath('0.issued_password');
        $ids = User::query()->where('email', 'lea.ramos@demo.local')->orderBy('area')->pluck('id')->all();

        $response = $this->actingAs($admin)->getJson(route('api.people.passwords', ['ids' => $ids]));

        $response->assertOk()->assertExactJson([$ids[0] => 'tubigon-pass', $ids[1] => 'ubay-pass-1']);
        $this->assertStringContainsString('no-store', $response->headers->get('Cache-Control'));
    }

    public function test_kept_password_is_encrypted_and_left_out_of_the_page_data(): void
    {
        $admin = User::factory()->admin()->create();
        $account = User::factory()->create(['issued_password' => 'ubay-pass-1']);

        $stored = DB::table('users')->where('id', $account->id)->value('issued_password');

        $this->assertStringNotContainsString('ubay-pass-1', $stored);
        $this->assertSame('ubay-pass-1', Crypt::decryptString($stored));
        $this->actingAs($admin)->getJson(route('api.context'))
            ->assertOk()
            ->assertDontSee('ubay-pass-1')
            ->assertDontSee('issued_password');
    }

    public function test_saving_without_a_new_password_keeps_the_one_that_can_be_shown(): void
    {
        $account = User::factory()->create(['name' => 'Lea Ramos', 'email' => 'lea.ramos@demo.local', 'issued_password' => 'ubay-pass-1']);

        $this->actingAs(User::factory()->admin()->create())->putJson(route('api.people.update'), $this->person([
            ['id' => $account->id] + $this->account('learamosncUbay', 'NC Ubay', ''),
        ]))->assertOk();

        $this->assertSame('ubay-pass-1', $account->refresh()->issuedPassword());
    }

    public function test_password_of_an_admin_is_never_kept_or_shown(): void
    {
        $admin = User::factory()->admin()->create();
        $account = User::factory()->create(['name' => 'Lea Ramos', 'email' => 'lea.ramos@demo.local', 'issued_password' => 'ubay-pass-1']);

        $this->actingAs($admin)->putJson(route('api.people.update'), $this->person([
            ['id' => $account->id] + $this->account('learamos', '', 'admin-pass-1'),
        ], ['role' => 'admin']))->assertOk();

        $this->assertNull(DB::table('users')->where('id', $account->id)->value('issued_password'));
        $this->getJson(route('api.people.passwords', ['ids' => [$account->id]]))->assertExactJson([$account->id => '']);
    }

    public function test_password_encrypted_with_another_app_key_shows_as_not_known(): void
    {
        $account = User::factory()->create();
        $encrypter = new Encrypter(Encrypter::generateKey('AES-256-CBC'), 'AES-256-CBC');
        DB::table('users')->where('id', $account->id)->update(['issued_password' => $encrypter->encryptString('ubay-pass-1')]);

        $this->actingAs(User::factory()->admin()->create())
            ->getJson(route('api.people.passwords', ['ids' => [$account->id]]))
            ->assertOk()
            ->assertExactJson([$account->id => '']);
    }

    public function test_employee_asking_for_passwords_gets_403(): void
    {
        $account = User::factory()->create(['issued_password' => 'ubay-pass-1']);

        $this->actingAs($account)
            ->getJson(route('api.people.passwords', ['ids' => [$account->id]]))
            ->assertForbidden()
            ->assertDontSee('ubay-pass-1');
    }

    public function test_sending_sign_in_details_emails_all_accounts_to_their_owner_once(): void
    {
        Mail::fake();
        $tubigon = User::factory()->create(['email' => 'lea.ramos@demo.local', 'area' => 'NC Tubigon']);
        $ubay = User::factory()->create(['email' => 'lea.ramos@demo.local', 'area' => 'NC Ubay']);

        $this->actingAs(User::factory()->admin()->create())
            ->postJson(route('api.people.credentials'), ['userIds' => [$tubigon->id, $ubay->id], 'passwords' => [$ubay->id => 'ubay-pass-1']])
            ->assertOk();

        Mail::assertSent(SignInDetails::class, 1);
        Mail::assertSent(SignInDetails::class, fn (SignInDetails $mail) => $mail->hasTo('lea.ramos@demo.local') && $mail->accounts->count() === 2);
        $this->assertDatabaseCount('audit_logs', 2);
        $this->assertDatabaseHas('audit_logs', ['action' => 'user.credentials', 'detail' => 'lea.ramos@demo.local']);
    }

    public function test_sending_sign_in_details_of_two_people_together_returns_422(): void
    {
        Mail::fake();
        $accounts = User::factory()->count(2)->create();

        $this->actingAs(User::factory()->admin()->create())
            ->postJson(route('api.people.credentials'), ['userIds' => $accounts->pluck('id')->all()])
            ->assertUnprocessable();

        Mail::assertNothingSent();
    }

    public function test_sending_sign_in_details_before_email_is_set_up_says_so_and_sends_nothing(): void
    {
        config(['mail.default' => 'log']);
        Mail::fake();
        $user = User::factory()->create();

        $this->actingAs(User::factory()->admin()->create())
            ->postJson(route('api.people.credentials'), ['userIds' => [$user->id], 'passwords' => [$user->id => 'ubay-pass-1']])
            ->assertServiceUnavailable()
            ->assertJsonPath('message', "Email isn't set up on this system yet. Fill in the MAIL_ settings in the .env file first.");

        Mail::assertNothingSent();
        $this->assertDatabaseEmpty('audit_logs');
    }

    public function test_sign_in_details_the_mail_server_refuses_are_not_recorded_as_emailed(): void
    {
        Exceptions::fake();
        config(['mail.default' => 'refusing', 'mail.mailers.refusing' => ['transport' => 'refusing']]);
        Mail::extend('refusing', fn () => new class extends AbstractTransport
        {
            protected function doSend(SentMessage $message): void
            {
                throw new TransportException('Failed to authenticate on SMTP server.');
            }

            public function __toString(): string
            {
                return 'refusing';
            }
        });
        $user = User::factory()->create();

        $this->actingAs(User::factory()->admin()->create())
            ->postJson(route('api.people.credentials'), ['userIds' => [$user->id]])
            ->assertStatus(502)
            ->assertJsonPath('message', "The mail server couldn't be reached or didn't accept the email. Check the internet connection and the MAIL_ settings in the .env file.");

        Exceptions::assertReported(TransportException::class);
        $this->assertDatabaseEmpty('audit_logs');
    }

    public function test_sending_sign_in_details_to_an_address_that_cannot_get_email_returns_422(): void
    {
        Exceptions::fake();
        $user = User::factory()->create(['email' => 'lea.ramos@demo..local']); // saved before addresses were checked this closely

        $this->actingAs(User::factory()->admin()->create())
            ->postJson(route('api.people.credentials'), ['userIds' => [$user->id]])
            ->assertUnprocessable()
            ->assertJsonPath('message', "An email can't be sent to lea.ramos@demo..local. Check the address for typing mistakes.");

        Exceptions::assertReported(RfcComplianceException::class);
        $this->assertDatabaseEmpty('audit_logs');
    }

    public function test_employee_sending_sign_in_details_gets_403(): void
    {
        Mail::fake();
        $user = User::factory()->create();

        $this->actingAs($user)->postJson(route('api.people.credentials'), ['userIds' => [$user->id]])->assertForbidden();

        Mail::assertNothingSent();
    }

    /**
     * @param  array<int, array<string, mixed>>  $accounts
     * @param  array<string, mixed>  $changes
     * @return array<string, mixed>
     */
    private function person(array $accounts, array $changes = []): array
    {
        return $changes + ['name' => 'Lea Ramos', 'email' => 'lea.ramos@demo.local', 'division' => 'CPD', 'role' => 'employee', 'accounts' => $accounts];
    }

    /**
     * @return array<string, mixed>
     */
    private function account(string $username, string $area, string $password): array
    {
        return ['username' => $username, 'area' => $area, 'password' => $password, 'active' => true];
    }
}
