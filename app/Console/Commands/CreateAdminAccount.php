<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Services\Tracker;
use App\Support\Usernames;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Str;

/**
 * Makes the first admin account (or gets back into one): php artisan tracker:create-admin
 */
#[Signature('tracker:create-admin
    {--email= : Email of the person}
    {--username= : Used to sign in. Leave it out to make one from the name}
    {--name= : Full name (new accounts default to "Administrator")}
    {--division=PMSU : Division code}
    {--password= : At least 8 characters. Leave it out to get a generated password}')]
#[Description('Create an admin account, or set a new password for an existing account and make it an active admin')]
class CreateAdminAccount extends Command
{
    public function handle(Tracker $tracker): int
    {
        $email = trim((string) ($this->option('email') ?? $this->ask('Email')));
        if (! preg_match('/^[^\s@]+@[^\s@]+\.[^\s@]+$/', $email)) {
            $this->error('Enter a valid email address.');

            return self::FAILURE;
        }

        $division = strtoupper(trim((string) $this->option('division')));
        if (! in_array($division, config('tracker.divisions'), true)) {
            $this->error('Pick one of these divisions: '.implode(', ', config('tracker.divisions')).'.');

            return self::FAILURE;
        }

        $generated = $this->option('password') === null;
        $password = $generated ? Str::password(12, symbols: false) : Str::trim((string) $this->option('password')); // signing in ignores spaces around it
        if (mb_strlen($password) < 8) {
            $this->error('Use at least 8 characters for the password.');

            return self::FAILURE;
        }

        $username = trim((string) $this->option('username'));
        if ($username !== '' && ! preg_match(User::USERNAME_PATTERN, $username)) {
            $this->error('Use 4 or more letters, numbers, dots or dashes for the username, with no spaces.');

            return self::FAILURE;
        }

        // Someone with several assigned areas has an account for each, all with the same email.
        $accounts = User::query()->whereRaw('LOWER(email) = ?', [mb_strtolower($email)])->get();
        $holder = $username !== '' ? User::findByUsername($username) : null;
        if ($holder && ! $accounts->contains('id', $holder->id)) {
            $this->error("Another person already uses the username {$username}.");

            return self::FAILURE;
        }
        $existing = $holder ?? $accounts->firstWhere('role', 'admin') ?? ($accounts->count() === 1 ? $accounts->first() : null);
        if (! $existing && $accounts->isNotEmpty() && $username === '') {
            $this->error("Several accounts use that email. Add --username= with one of these, or with a new one: {$accounts->pluck('username')->implode(', ')}.");

            return self::FAILURE;
        }
        $name = trim((string) ($this->option('name') ?? $existing?->name ?? $this->ask('Full name', 'Administrator')));
        if ($name === '') {
            $this->error('Enter the full name.');

            return self::FAILURE;
        }

        $username = $username ?: $existing?->username ?: Usernames::suggest($name, '', User::query()->pluck('username')->all());
        $attributes = ['name' => $name, 'username' => $username, 'area' => '', 'division' => $division, 'role' => 'admin', 'active' => true, 'password' => $password, 'issued_password' => null];
        if ($existing) {
            $existing->update($attributes);
            $this->info("Updated {$existing->email}: it's now an active admin with a new password.");
        } else {
            User::create($attributes + ['id' => $tracker->newId('u'), 'email' => $email]);
            $this->info("Created the admin account {$email}.");
        }

        $this->table(['Sign in with', ''], [
            ['Username', $username],
            ['Password', $generated ? $password : '(the password you gave)'],
        ]);
        if ($generated) {
            $this->warn("Keep this password somewhere safe. It isn't shown again.");
        }

        return self::SUCCESS;
    }
}
