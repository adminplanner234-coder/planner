<?php

namespace App\Http\Controllers\Api;

use App\Exceptions\TrackerException;
use App\Http\Controllers\Controller;
use App\Mail\SignInDetails;
use App\Models\User;
use App\Services\Tracker;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Validator;
use Symfony\Component\Mailer\Exception\InvalidArgumentException;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;
use Symfony\Component\Mime\Exception\RfcComplianceException;

/**
 * People and their accounts (admins only). Only admins create accounts and set passwords.
 *
 * One account = one assigned area, with its own username and password. The name, email, division and
 * role are the person's, and accounts with the same email belong to the same person.
 */
class PersonController extends Controller
{
    public function __construct(private Tracker $tracker) {}

    /**
     * PUT /api/people { name, email, division, role, accounts: [{ id?, username, area, password?, active }] }
     *
     * Saves a person and all of their accounts together: everything is checked first, so either all of
     * it is saved or none of it is. Leave a password empty to keep the current one; an empty division
     * keeps each account's own. An error about one account also says which one (row) and which box to
     * fix (field: user, area or pass).
     */
    public function update(Request $request): JsonResponse
    {
        $saved = DB::transaction(function () use ($request) {
            $person = $this->person($request);
            $rows = $this->rows($request, $person['role'] === 'admin');
            $family = $this->check($request, $person, $rows);

            $accounts = $rows->map(fn (array $row) => $this->save($person, $row, $request->input('division')));
            $family->each(fn (User $account) => $account->update(['name' => $person['name'], 'email' => $person['email']]));

            return $accounts;
        });

        return response()->json($saved->values());
    }

    /**
     * GET /api/people/passwords?ids[]=u1&ids[]=u2
     *
     * The current passwords of these employee accounts, for the edit form: { userId: password }. It's '' for
     * one that isn't known, and for an admin's. They're never part of the data the pages load (/api/context).
     */
    public function passwords(Request $request): JsonResponse
    {
        $ids = array_filter((array) $request->query('ids', []), 'is_string');
        $passwords = User::query()->whereKey($ids)->get()->mapWithKeys(fn (User $account) => [$account->id => $account->issuedPassword()]);

        return response()->json((object) $passwords->all())->header('Cache-Control', 'no-store, private');
    }

    /**
     * POST /api/people/send-credentials { userIds, passwords: { userId: password } }
     *
     * One email to the owner of these accounts, with the details of each. The page passes along the
     * passwords it shows; an account without one reads "Not changed".
     * The email goes out straight away with the mail settings in .env, so the admin knows if it wasn't sent.
     * MAIL_MAILER=log would only write the passwords to a log file, so that counts as not set up.
     */
    public function sendCredentials(Request $request): JsonResponse
    {
        $ids = array_values(array_unique(array_filter((array) $request->input('userIds', []), 'is_string')));
        $found = User::query()->whereKey($ids)->get()->keyBy('id');
        if (! $ids || $found->count() !== count($ids)) {
            throw new TrackerException('One of these accounts no longer exists.');
        }
        $accounts = collect($ids)->map(fn (string $id) => $found[$id]);
        if ($accounts->unique(fn (User $account) => $account->personKey())->count() > 1) {
            throw new TrackerException('These accounts belong to different people. Send their details separately.');
        }

        if (config('mail.default') === 'log') {
            throw new TrackerException("Email isn't set up on this system yet. Fill in the MAIL_ settings in the .env file first.", 503);
        }

        $passwords = array_filter((array) $request->input('passwords', []), 'is_string');
        try {
            Mail::to($accounts->first()->email)->send(new SignInDetails($accounts, $passwords));
        } catch (TransportExceptionInterface $e) {
            report($e);

            throw new TrackerException("The mail server couldn't be reached or didn't accept the email. Check the internet connection and the MAIL_ settings in the .env file.", 502);
        } catch (InvalidArgumentException|RfcComplianceException $e) {
            report($e);

            throw new TrackerException("An email can't be sent to {$accounts->first()->email}. Check the address for typing mistakes.");
        }
        foreach ($accounts as $account) {
            $this->tracker->log('user.credentials', ['aboutUserId' => $account->id, 'aboutName' => $account->name], $account->email);
        }

        return response()->json(null);
    }

    /**
     * @return array{name: string, email: string, role: string}
     */
    private function person(Request $request): array
    {
        $person = [
            'name' => $this->text($request->input('name')),
            'email' => $this->text($request->input('email')),
            'role' => $request->input('role') === 'admin' ? 'admin' : 'employee',
        ];
        if ($person['name'] === '') {
            throw new TrackerException('Enter the full name.');
        }
        if (mb_strlen($person['name']) > 255) {
            throw new TrackerException('Use a shorter name.');
        }
        if (! preg_match('/^[^\s@]+@[^\s@]+\.[^\s@]+$/', $person['email'])
            || Validator::make($person, ['email' => ['email', 'max:255']])->fails()) {
            throw new TrackerException('Enter a valid email address.');
        }

        return $person;
    }

    /**
     * The accounts in the form, each with the saved account it changes (or null for a new one).
     *
     * @return Collection<int, array{account: ?User, username: string, area: string, password: string, active: bool}>
     */
    private function rows(Request $request, bool $admin): Collection
    {
        $input = collect((array) $request->input('accounts', []))->filter(fn ($row) => is_array($row))->values();
        $saved = User::query()->whereKey($input->pluck('id')->filter()->all())->lockForUpdate()->get()->keyBy('id');

        return $input->map(function (array $row) use ($saved, $admin) {
            $id = $this->text($row['id'] ?? '');
            if ($id !== '' && ! $saved->has($id)) {
                throw new TrackerException('One of these accounts no longer exists.');
            }

            return [
                'account' => $id !== '' ? $saved[$id] : null,
                'username' => $this->text($row['username'] ?? ''),
                'area' => $admin ? '' : $this->text($row['area'] ?? ''), // admins see every area
                'password' => is_string($row['password'] ?? null) ? $row['password'] : '',
                'active' => filter_var($row['active'] ?? true, FILTER_VALIDATE_BOOLEAN),
            ];
        });
    }

    /**
     * Checks everything before anything is saved.
     *
     * @param  array{name: string, email: string, role: string}  $person
     * @param  Collection<int, array{account: ?User, username: string, area: string, password: string, active: bool}>  $rows
     * @return Collection<int, User> the person's accounts that aren't in the form; a new name or email applies to them too
     */
    private function check(Request $request, array $person, Collection $rows): Collection
    {
        $admin = $person['role'] === 'admin';
        $accounts = $rows->pluck('account')->filter();
        if ($rows->isEmpty()) {
            throw new TrackerException('Add at least one account.');
        }
        if ($accounts->unique('id')->count() !== $accounts->count()) {
            throw new TrackerException('An account is listed twice.');
        }
        if ($admin && $rows->count() > 1) {
            throw new TrackerException('An admin needs only one account.');
        }
        $own = $rows->first(fn (array $row) => $row['account']?->is($request->user()));
        if ($own && (! $admin || ! $own['active'])) {
            throw new TrackerException("You can't turn off your own account or change its role.");
        }

        $elsewhere = fn (string $email) => User::query()
            ->whereRaw('LOWER(email) = ?', [mb_strtolower($email)])
            ->whereKeyNot($accounts->pluck('id')->all())
            ->get();
        $family = $accounts->isNotEmpty() ? $elsewhere($accounts->first()->email) : new Collection;
        $others = $family->concat($elsewhere($person['email']))->unique('id')->values();
        $stranger = $others->first(fn (User $other) => ! $family->contains('id', $other->id) && ! $this->same($other->name, $person['name']));
        if ($stranger) {
            throw new TrackerException("That email belongs to {$stranger->name}. Use the same name to add areas for them, or a different email.");
        }

        foreach ($rows as $i => $row) {
            $this->checkArea($person, $rows, $others, $i, $row['area']);
            $this->checkUsername($rows, $accounts, $i, $row);
            $this->checkPassword($person, $rows, $others, $i, $row);
        }

        return $family;
    }

    /**
     * @param  array{name: string, email: string, role: string}  $person
     * @param  Collection<int, array<string, mixed>>  $rows
     * @param  Collection<int, User>  $others
     */
    private function checkArea(array $person, Collection $rows, Collection $others, int $i, string $area): void
    {
        $admin = $person['role'] === 'admin';
        if (! $admin && $area === '') {
            throw $this->at($i, 'area', 'Choose the assigned area.');
        }
        if (mb_strlen($area) > 100) {
            throw $this->at($i, 'area', 'Use a shorter name for the assigned area.');
        }
        if ($rows->take($i)->contains(fn (array $row) => $this->same($row['area'], $area))) {
            throw $this->at($i, 'area', "{$area} is listed twice. Each area needs only one account.");
        }
        $twin = $others->first(fn (User $other) => $other->isAdmin() === $admin && $this->same($other->area, $area));
        if ($twin) {
            throw $this->at($i, 'area', ($area !== '' ? "{$person['name']} already has an account for {$area}." : "{$person['name']} already has an admin account.").$this->inArchive($twin));
        }
    }

    /**
     * @param  Collection<int, array<string, mixed>>  $rows
     * @param  Collection<int, User>  $accounts
     * @param  array<string, mixed>  $row
     */
    private function checkUsername(Collection $rows, Collection $accounts, int $i, array $row): void
    {
        $username = $row['username'];
        $forArea = $this->forArea($row['area']);
        if ($username === '') {
            throw $this->at($i, 'user', "Enter a username{$forArea}.");
        }
        if (! preg_match(User::USERNAME_PATTERN, $username)) {
            throw $this->at($i, 'user', "Use 4 or more letters, numbers, dots or dashes for the username{$forArea}, with no spaces.");
        }
        $holder = User::findByUsername($username, $accounts->pluck('id')->all());
        if ($holder) {
            throw $this->at($i, 'user', "{$holder->accountLabel()} already uses the username {$username}. Each account needs its own.".$this->inArchive($holder));
        }
        if ($rows->take($i)->contains(fn (array $earlier) => $this->same($earlier['username'], $username))) {
            throw $this->at($i, 'user', "The username {$username} is used twice here. Each area needs its own.");
        }
    }

    /**
     * Each of a person's accounts needs its own password, so signing in with one never opens another by mistake.
     *
     * @param  array{name: string, email: string, role: string}  $person
     * @param  Collection<int, array<string, mixed>>  $rows
     * @param  Collection<int, User>  $others
     * @param  array<string, mixed>  $row
     */
    private function checkPassword(array $person, Collection $rows, Collection $others, int $i, array $row): void
    {
        $password = $row['password'];
        $forArea = $this->forArea($row['area']);
        if ($password === '') {
            if (! $row['account']) {
                throw $this->at($i, 'pass', "Set a password{$forArea}.");
            }

            return;
        }
        if (mb_strlen($password) < 8) {
            throw $this->at($i, 'pass', 'Use at least 8 characters for the password.');
        }
        $keeping = $rows
            ->filter(fn (array $other, int $n) => $n !== $i && $other['account'] && $other['password'] === '')
            ->pluck('account')
            ->concat($others);
        if ($rows->take($i)->contains(fn (array $earlier) => $earlier['password'] === $password)
            || $keeping->contains(fn (User $account) => Hash::check($password, $account->password))) {
            throw $this->at($i, 'pass', "{$person['name']} already uses that password for another area. Use a different one{$forArea}.");
        }
    }

    /**
     * Creates or changes one account, and notes it in History.
     *
     * @param  array{name: string, email: string, role: string}  $person
     * @param  array{account: ?User, username: string, area: string, password: string, active: bool}  $row
     * @return array<string, mixed> the account, plus isNew, and signInChanged when the person needs to be told about it
     */
    private function save(array $person, array $row, mixed $division): array
    {
        $account = $row['account'] ?? new User(['id' => $this->tracker->newId('u')]);
        $isNew = ! $account->exists;
        $account->fill($person + ['username' => $row['username'], 'area' => $row['area'], 'active' => $row['active']]);
        $account->division = in_array($division, config('tracker.divisions'), true) ? $division : ($account->division ?: 'SDD');
        $signInChanged = $isNew || $row['password'] !== '' || $account->isDirty(['username', 'area']);
        $changes = $isNew ? '' : $this->changes($account);
        if ($row['password'] !== '') {
            $account->password = $row['password'];
            $account->issued_password = $row['password'];
        }
        if ($account->isAdmin()) {
            $account->issued_password = null; // admins choose their own passwords, so nobody else sees those
        }
        $account->save();

        $about = ['aboutUserId' => $account->id, 'aboutName' => $account->name];
        if ($isNew) {
            $this->tracker->log('user.added', $about, ($account->isAdmin() ? 'Admin' : 'Employee').", {$account->areaAndDivision()}. Username {$account->username}");
        }
        if ($changes !== '') {
            $this->tracker->log('user.edited', $about, $changes);
        }
        if (! $isNew && $row['password'] !== '') {
            $this->tracker->log('user.password', $about);
        }

        return $account->toTracker() + ['isNew' => $isNew, 'signInChanged' => $signInChanged];
    }

    /**
     * What changed on an account that hasn't been saved yet, for History: "name Ana Cruz → Ana Reyes; moved to the Archive".
     */
    private function changes(User $account): string
    {
        $changes = [];
        foreach (['name' => 'name', 'email' => 'email', 'area' => 'assigned area', 'username' => 'username', 'division' => 'division', 'role' => 'role'] as $key => $label) {
            if ($account->isDirty($key)) {
                $changes[] = $label.' '.($account->getOriginal($key) ?: 'none').' → '.($account->{$key} ?: 'none');
            }
        }
        if ($account->isDirty('active')) {
            $changes[] = $account->active ? 'restored from the Archive' : 'moved to the Archive';
        }

        return implode('; ', $changes);
    }

    private function at(int $row, string $field, string $message): TrackerException
    {
        return new TrackerException($message, details: ['row' => $row, 'field' => $field]);
    }

    private function forArea(string $area): string
    {
        return $area !== '' ? " for {$area}" : '';
    }

    private function inArchive(User $account): string
    {
        return $account->active ? '' : " It's in the Archive, where you can restore or delete it.";
    }

    private function same(string $a, string $b): bool
    {
        return mb_strtolower($a) === mb_strtolower($b);
    }

    private function text(mixed $value): string
    {
        return is_scalar($value) ? trim((string) $value) : '';
    }
}
