<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Jobs\CopyToSupabase;
use App\Models\User;
use App\Services\SupabaseCopy;
use App\Services\Tracker;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\View\View;

/**
 * Sign in and sign out. Accounts are created by the admin on the Users screen.
 * The username picks the assigned area too: each area someone handles is its own account.
 */
class LoginController extends Controller
{
    /** The sample accounts offered on the sign-in page in demo mode. */
    private const DEMO_ACCOUNTS = ['u0', 'u1', 'u2', 'u12', 'u5'];

    public function __construct(private Tracker $tracker, private SupabaseCopy $supabase) {}

    /**
     * The sign-in page. The cover shows the plan year last opened on this device.
     */
    public function show(Request $request): View|RedirectResponse
    {
        if ($request->user()) {
            return redirect()->route($this->tracker->startRoute($request->user()));
        }

        return view('auth.login.index', [
            'coverYear' => $this->tracker->coverYear($request->cookie(Tracker::COVER_COOKIE)),
            'office' => config('tracker.office'),
            'demoMode' => config('tracker.demo_mode'),
            'demoPassword' => config('tracker.demo_password'),
            'demoAccounts' => config('tracker.demo_mode') ? $this->demoAccounts() : [],
        ]);
    }

    /**
     * Signs in. The year on the sign-in cover opens, if this person can see it.
     * "Sign in as" (admin or employee) must match the account's role. It's checked only
     * after the password, so the message never tells a stranger what kind of account a username has.
     * Passwords are saved without the spaces around them, so those are ignored here too.
     */
    public function login(Request $request): RedirectResponse
    {
        $username = $this->text($request->input('username'));
        $password = $this->text($request->input('password'));
        $signInAs = in_array($request->input('role'), ['admin', 'employee'], true) ? $request->input('role') : null;
        $fail = fn (string $message) => back()->withInput(['username' => $username, 'role' => $signInAs])->withErrors(['username' => $message]);

        if ($username === '' || $password === '') {
            return $fail('Enter your username and password.');
        }
        if (str_contains($username, '@')) {
            return $fail("Sign in with your username, not your email. It's in the sign-in details your admin sent you.");
        }
        $user = User::findByUsername($username);
        if (! $user || ! Hash::check($password, $user->password)) {
            return $fail('The username or password is incorrect. Ask your admin if you forgot them.');
        }
        if (! $user->active) {
            return $fail('This account is turned off. Ask your admin to turn it back on.');
        }
        if ($signInAs !== null && $user->role !== $signInAs) {
            return $fail($user->isAdmin()
                ? 'This is an admin account. Choose "Admin" above, then sign in.'
                : 'This is an employee account. Choose "Employee" above, then sign in.');
        }

        Auth::login($user);
        $request->session()->regenerate();
        $picked = (int) $request->input('year');
        $this->tracker->useYear(in_array($picked, $this->tracker->visibleYears($user), true) ? $picked : $this->tracker->defaultYear($user));
        $this->tracker->log('session.signin', ['aboutUserId' => $user->id]);
        CopyToSupabase::dispatchIf($this->supabase->isSetUp());

        return redirect()->route($this->tracker->startRoute($user));
    }

    public function logout(Request $request): RedirectResponse
    {
        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login');
    }

    /**
     * @return array<int, array{name: string, username: string, about: string, signInAs: string}>
     */
    private function demoAccounts(): array
    {
        $users = User::query()->whereKey(self::DEMO_ACCOUNTS)->where('active', true)->get()->keyBy('id');

        return collect(self::DEMO_ACCOUNTS)
            ->map(fn (string $id) => $users->get($id))
            ->filter()
            ->map(fn (User $user) => [
                'name' => $user->name,
                'username' => $user->username,
                'about' => $user->isAdmin() ? 'Admin' : $user->areaAndDivision(),
                'signInAs' => $user->role,
            ])
            ->values()
            ->all();
    }
}
