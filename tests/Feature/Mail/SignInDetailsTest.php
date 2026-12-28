<?php

namespace Tests\Feature\Mail;

use App\Mail\SignInDetails;
use App\Models\User;
use Tests\TestCase;

class SignInDetailsTest extends TestCase
{
    public function test_one_account_names_its_area_in_the_subject(): void
    {
        $user = User::factory()->make(['id' => 'u1', 'name' => "Maria D'Souza", 'username' => 'maria.tubigon', 'area' => 'NC Tubigon']);

        $mail = new SignInDetails(collect([$user]), ['u1' => 'pass<&>word']);

        $mail->assertHasSubject('Your Action Plan Tracker account for NC Tubigon');
        $mail->assertSeeInOrderInText(['Hi Maria, here are', 'Username: maria.tubigon', 'Assigned area: NC Tubigon', 'Password: pass<&>word', 'Use these only for NC Tubigon.', route('login')]);
    }

    public function test_several_accounts_are_listed_with_unchanged_passwords_marked(): void
    {
        $tubigon = User::factory()->make(['id' => 'u1', 'area' => 'NC Tubigon']);
        $ubay = User::factory()->make(['id' => 'u2', 'area' => 'NC Ubay']);

        $mail = new SignInDetails(collect([$tubigon, $ubay]), ['u2' => 'ubay-pass-1']);

        $mail->assertHasSubject('Your Action Plan Tracker accounts');
        $mail->assertSeeInOrderInText(['Assigned area: NC Tubigon', 'Password: Not changed', 'Assigned area: NC Ubay', 'Password: ubay-pass-1', 'Each assigned area has its own username and password.']);
    }
}
