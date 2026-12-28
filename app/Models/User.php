<?php

namespace App\Models;

use Database\Factories\UserFactory;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;

/**
 * An account: one person in one assigned area. Admins manage plans, targets and accounts; employees report.
 * Someone who handles several areas has one account for each, so the data stays separate; accounts with
 * the same email belong to the same person.
 * Ids are short text ids like "u1", the same as in the prototype.
 */
#[Table(keyType: 'string', incrementing: false)]
#[Fillable(['id', 'name', 'username', 'area', 'email', 'password', 'issued_password', 'division', 'role', 'active', 'prefs'])]
#[Hidden(['password', 'issued_password', 'remember_token'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory;

    /** What a username may look like. People sign in with it, so it has no spaces. */
    public const USERNAME_PATTERN = '/^[A-Za-z0-9._-]{4,60}$/';

    /**
     * Mirrors the column's default, so a new account always has an area to show.
     *
     * @var array<string, mixed>
     */
    protected $attributes = ['area' => ''];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'issued_password' => 'encrypted',
            'active' => 'boolean',
            'prefs' => 'array',
        ];
    }

    public function isAdmin(): bool
    {
        return $this->role === 'admin';
    }

    /**
     * The account with this username, however it's capitalised.
     *
     * @param  array<int, string>  $except  ids to leave out
     */
    public static function findByUsername(string $username, array $except = []): ?self
    {
        return self::query()->whereRaw('LOWER(username) = ?', [mb_strtolower($username)])->whereKeyNot($except)->first();
    }

    /**
     * How an account reads wherever staff are listed: "Maria Santos - NC Tubigon".
     */
    public function accountLabel(): string
    {
        return $this->area ? "{$this->name} - {$this->area}" : $this->name;
    }

    /**
     * The area and division under a name: "NC Tubigon, SDD".
     */
    public function areaAndDivision(): string
    {
        return implode(', ', array_filter([$this->area, $this->division]));
    }

    /**
     * The same for every account of one person, so people can be counted once.
     */
    public function personKey(): string
    {
        return mb_strtolower(trim($this->email));
    }

    /**
     * The password an admin gave this employee, for the Users screen. It's empty for admins, who choose their
     * own, and when it isn't known: it was set before it was kept, or encrypted with another APP_KEY.
     */
    public function issuedPassword(): string
    {
        if ($this->isAdmin()) {
            return '';
        }

        try {
            return (string) $this->issued_password;
        } catch (DecryptException) {
            return '';
        }
    }

    /**
     * The account as the screens see it (never the password).
     *
     * @return array{id: string, name: string, username: string, area: string, email: string, division: string, role: string, active: bool}
     */
    public function toTracker(): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'username' => $this->username,
            'area' => (string) $this->area,
            'email' => $this->email,
            'division' => $this->division,
            'role' => $this->role,
            'active' => (bool) $this->active,
        ];
    }
}
