<?php

namespace App\Services;

use App\Exceptions\TrackerException;
use App\Models\Activity;
use App\Models\Allocation;
use App\Models\AuditLog;
use App\Models\Indicator;
use App\Models\Plan;
use App\Models\Submission;
use App\Models\User;
use App\Models\UserNotification;
use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Str;

/**
 * What every screen and API call shares: today's date, the plan year being
 * viewed, History entries, notifications and "everything a screen needs".
 * This replaces the helper functions inside the prototype's mock api.js.
 */
class Tracker
{
    /** The plan year last opened on this device, shown on the sign-in cover. */
    public const COVER_COOKIE = 'tracker_cover_year';

    /** Bumped on every change, so open pages know to refresh (see /api/revision). */
    public const REVISION_KEY = 'tracker.revision';

    /* ---------------- Dates ---------------- */

    public function timezone(): string
    {
        return (string) config('tracker.timezone', 'Asia/Manila');
    }

    /**
     * Today in the office's time zone. While a demo date is set, it pretends today is that date (at 9 AM).
     */
    public function today(): CarbonImmutable
    {
        $demo = config('tracker.demo_today');

        return $demo
            ? CarbonImmutable::parse($demo.' 09:00:00', $this->timezone())
            : CarbonImmutable::now($this->timezone());
    }

    /**
     * The time saved on records (UTC). With a demo date, it's the demo date with the real time of day.
     */
    public function now(): CarbonImmutable
    {
        $real = CarbonImmutable::now($this->timezone());
        $demo = config('tracker.demo_today');
        if (! $demo) {
            return $real->utc();
        }

        return CarbonImmutable::parse($demo, $this->timezone())
            ->setTime($real->hour, $real->minute, $real->second)
            ->utc();
    }

    public function thisYear(): int
    {
        return $this->today()->year;
    }

    /**
     * Whether a plan year is over and its December reports were due already. Until then, staff can still
     * send the year's reports, even though the next year has started.
     */
    public function reportingEnded(int $year): bool
    {
        $lastDay = CarbonImmutable::create($year + 1, 1, (int) config('tracker.report_due_day'), 23, 59, 0, $this->timezone());

        return $this->today()->greaterThan($lastDay);
    }

    /**
     * A new short id like "s1lq3k9x2ab", the same style the prototype used.
     */
    public function newId(string $prefix): string
    {
        return $prefix.base_convert((string) (int) floor(microtime(true) * 1000), 10, 36).Str::lower(Str::random(4));
    }

    /**
     * The largest proof file that can be uploaded, in megabytes: the tracker's own limit, or the server's
     * (upload_max_filesize and post_max_size in php.ini) when that is smaller.
     */
    public function maxFileMb(): int
    {
        return (int) max(1, min((int) config('tracker.max_file_mb'), floor(UploadedFile::getMaxFilesize() / 1048576)));
    }

    /* ---------------- Plan years ---------------- */

    /**
     * Admins see every plan year; employees only published ones.
     *
     * @return array<int, int>
     */
    public function visibleYears(?User $user): array
    {
        return Plan::query()
            ->when(! $user?->isAdmin(), fn ($query) => $query->where('status', 'published'))
            ->orderBy('year')
            ->pluck('year')
            ->map(fn ($year) => (int) $year)
            ->all();
    }

    /**
     * The years in the year menu: a few years back and ahead of today, plus every plan year.
     * status: 'published', 'draft' (admins only) or 'none' (no plan yet).
     *
     * @return array<int, array{year: int, status: string}>
     */
    public function yearList(?User $user): array
    {
        $now = $this->thisYear();
        $plans = Plan::query()->pluck('status', 'year');
        $planned = $plans->keys()->map(fn ($year) => (int) $year)->all();
        $low = min($now - 2, ...($planned ?: [$now]));
        $high = max($now + 3, ...($planned ?: [$now]));
        $list = [];
        for ($year = $high; $year >= $low; $year--) {
            $status = $plans[$year] ?? null;
            $visible = $status && ($user?->isAdmin() || $status === 'published');
            $list[] = ['year' => $year, 'status' => $visible ? $status : 'none'];
        }

        return $list;
    }

    /**
     * Default: this year's plan, else the latest one that has started, else the latest.
     */
    public function defaultYear(?User $user): ?int
    {
        $years = $this->visibleYears($user);
        $now = $this->thisYear();
        if (in_array($now, $years, true)) {
            return $now;
        }
        $started = array_values(array_filter($years, fn ($year) => $year <= $now));

        return $started ? end($started) : ($years ? end($years) : null);
    }

    /**
     * The plan year being viewed (kept in the session, picked in the top bar).
     */
    public function year(?User $user = null): ?int
    {
        $user ??= Auth::user();
        $year = session('tracker.year');
        if (! $year) {
            $year = $this->defaultYear($user);
            $this->useYear($year);
        }

        return $year ? (int) $year : null;
    }

    public function useYear(?int $year): void
    {
        session(['tracker.year' => $year]);
        if ($year) {
            // Remembered on this device too, so the sign-in cover shows the last year used.
            Cookie::queue(self::COVER_COOKIE, (string) $year, 60 * 24 * 365);
        }
    }

    /**
     * The plan of the year being viewed, or null when that year has no plan (or only a draft, for employees).
     */
    public function plan(?User $user = null): ?Plan
    {
        $user ??= Auth::user();
        $plan = Plan::find($this->year($user));
        if (! $plan || (! $user?->isAdmin() && ! $plan->isPublished())) {
            return null;
        }

        return $plan;
    }

    /**
     * The plan a change is saved to. The year is shared by every tab, so a page still showing the year
     * from before another tab switched it is refused: its changes would go to the wrong plan.
     */
    public function needPlan(): Plan
    {
        $year = $this->year() ?? $this->thisYear();
        $shown = (int) request()->header('X-Plan-Year');
        if ($shown && $shown !== $year) {
            throw new TrackerException("Nothing was saved: this page shows the {$shown} plan, but another tab switched to {$year}. Pick {$shown} again in that tab, then try again here.", 409);
        }

        return $this->plan() ?? throw new TrackerException("There's no {$year} plan yet.");
    }

    /**
     * The year on the sign-in cover: the plan year last opened on this device if it's published, else this year.
     */
    public function coverYear(?string $remembered): int
    {
        $years = array_reverse($this->visibleYears(null));
        $last = (int) $remembered;
        $now = $this->thisYear();
        if (in_array($last, $years, true)) {
            return $last;
        }
        if (in_array($now, $years, true)) {
            return $now;
        }

        return $years[0] ?? $now;
    }

    /* ---------------- People ---------------- */

    /**
     * @return array<int, string>
     */
    public function adminIds(): array
    {
        return User::query()->where('role', 'admin')->where('active', true)->pluck('id')->all();
    }

    /**
     * An account's name with its assigned area, as in "Maria Santos - NC Tubigon".
     */
    public function accountName(?string $id): string
    {
        return $id ? (string) User::query()->find($id)?->accountLabel() : '';
    }

    /**
     * The page that opens after sign-in: the person's choice in Settings > Display, or the first menu item.
     */
    public function startRoute(User $user): string
    {
        $allowed = array_keys(config('tracker.nav.'.$user->role, []));
        $start = $user->prefs['startPage'] ?? null;

        return $start && $start !== 'settings' && in_array($start, $allowed, true) ? $start : $allowed[0];
    }

    /* ---------------- History and notifications ---------------- */

    /**
     * One History entry per action. refs hold what it was about, so History can filter and link.
     *
     * @param  array<string, mixed>  $refs
     */
    public function log(string $action, array $refs = [], string $detail = '', ?int $year = null): void
    {
        AuditLog::create([
            'id' => $this->newId('l'),
            'at' => $this->now(),
            'user_id' => Auth::id(),
            'year' => $year ?? $this->year() ?? $this->thisYear(),
            'action' => $action,
            'refs' => $refs,
            'detail' => $detail,
        ]);
    }

    /**
     * One notification per person per event, e.g. "Juan Dela Cruz submitted a report".
     *
     * @param  string|array<int, string>  $to
     * @param  array{type: string, submissionId?: string, indicatorId?: string, month?: int, comment?: string}  $data
     */
    public function notify(string|array $to, array $data): void
    {
        foreach ((array) $to as $userId) {
            if (! $userId || $userId === Auth::id()) {
                continue;
            }
            UserNotification::create([
                'id' => $this->newId('n'),
                'to_user_id' => $userId,
                'year' => $this->year() ?? $this->thisYear(),
                'type' => $data['type'],
                'actor_id' => Auth::id(),
                'submission_id' => $data['submissionId'] ?? null,
                'indicator_id' => $data['indicatorId'] ?? null,
                'month' => $data['month'] ?? null,
                'comment' => $data['comment'] ?? null,
                'at' => $this->now(),
                'read' => false,
            ]);
        }
    }

    /**
     * What a History entry about a report refers to.
     *
     * @return array<string, mixed>
     */
    public function reportRefs(Submission $submission): array
    {
        return [
            'submissionId' => $submission->id,
            'indicatorId' => $submission->indicator_id,
            'indicatorName' => $this->indicatorName($submission->plan_year, $submission->indicator_id),
            'month' => $submission->month,
            'value' => $submission->value,
            'aboutUserId' => $submission->user_id,
        ];
    }

    public function indicatorName(int $year, ?string $indicatorId): string
    {
        return (string) Indicator::query()->where('plan_year', $year)->where('id', $indicatorId)->value('name');
    }

    /**
     * What a person may see in History: admins everything in the plan year; employees what they did,
     * and what was done to their reports, targets or account.
     *
     * @return Collection<int, AuditLog>
     */
    public function historyFor(User $user, int $year): Collection
    {
        $entries = AuditLog::query()->where('year', $year)->orderByDesc('at')->orderByDesc('seq')->get();
        if ($user->isAdmin()) {
            return $entries;
        }

        return $entries->filter(function (AuditLog $entry) use ($user) {
            $refs = $entry->refs ?? [];

            return $entry->user_id === $user->id
                || ($refs['aboutUserId'] ?? null) === $user->id
                || in_array($user->id, $refs['aboutUserIds'] ?? [], true);
        })->values();
    }

    /* ---------------- Everything a screen needs ---------------- */

    /**
     * Only what the signed-in person may see: employees get published years and their own history.
     *
     * @return array<string, mixed>
     */
    public function context(User $user): array
    {
        $year = $this->year($user);
        $plan = $this->plan($user);

        return [
            'year' => $year ?? $this->thisYear(), // before the first plan, the screens offer to create this year's
            'noPlan' => ! $plan,
            'years' => $this->yearList($user),
            'users' => $this->users($user),
            'deletedUsers' => $this->deletedUsers(),
            'indicators' => $plan ? $plan->indicators()->get()->map->toTracker()->all() : [],
            'allocations' => $plan ? $this->allocations($plan) : new \stdClass,
            'submissions' => $plan ? $plan->submissions()->get()->map->toTracker()->all() : [],
            'activities' => $plan ? $plan->activities()->with('expenses')->get()->map->toTracker()->all() : [],
            'history' => $year ? $this->historyFor($user, $year)->map->toTracker()->all() : [],
            'notifications' => UserNotification::query()
                ->where('to_user_id', $user->id)
                ->where('year', $year)
                ->orderByDesc('at')->orderBy('seq')
                ->get()->map->toTracker()->all(),
            'prefs' => $user->prefs ?: new \stdClass,
            'rev' => $this->revision(),
        ];
    }

    /**
     * Every account (never the passwords), in the order they were added.
     * Usernames and emails go only to admins and to the account they belong to.
     *
     * @return array<int, array<string, mixed>>
     */
    public function users(User $viewer): array
    {
        return User::query()->orderBy('created_at')->orderBy('id')->get()
            ->map(fn (User $user) => $viewer->isAdmin() || $user->is($viewer)
                ? $user->toTracker()
                : Arr::only($user->toTracker(), ['id', 'name', 'area', 'division', 'role', 'active']))
            ->all();
    }

    /**
     * The names of accounts that were deleted for good, as { userId: name }, for the History they left behind.
     */
    public function deletedUsers(): \stdClass
    {
        return (object) AuditLog::query()->where('action', 'user.deleted')->pluck('refs')
            ->mapWithKeys(fn (array $refs) => [$refs['aboutUserId'] => $refs['aboutName']])
            ->all();
    }

    /**
     * A plan's allocations as { indicatorId: { userId: [12 monthly targets] } }.
     */
    public function allocations(Plan $plan): \stdClass
    {
        $out = new \stdClass;
        foreach (Allocation::query()->where('plan_year', $plan->year)->orderBy('seq')->get() as $row) {
            $out->{$row->indicator_id} ??= new \stdClass;
            $out->{$row->indicator_id}->{$row->user_id} = array_values($row->months);
        }

        return $out;
    }

    /**
     * A plan's indicators as plain arrays, for the target rules.
     *
     * @return array<int, array<string, mixed>>
     */
    public function indicatorArrays(Plan $plan): array
    {
        return $plan->indicators()->get()->map->toTracker()->all();
    }

    /**
     * Saves targets that the target rules changed.
     *
     * @param  array<int, array{id: string, to: float|null}>  $changes
     */
    public function saveTargets(Plan $plan, array $changes): void
    {
        foreach ($changes as $change) {
            Indicator::query()->where('plan_year', $plan->year)->where('id', $change['id'])->update(['target' => $change['to']]);
        }
    }

    /**
     * Who is assigned to an indicator.
     *
     * @return array<int, string>
     */
    public function assignees(Plan $plan, string $indicatorId): array
    {
        return Allocation::query()->where('plan_year', $plan->year)->where('indicator_id', $indicatorId)->orderBy('seq')->pluck('user_id')->all();
    }

    public function activity(Plan $plan, string $id): ?Activity
    {
        return Activity::query()->where('plan_year', $plan->year)->where('id', $id)->first();
    }

    /* ---------------- Keeping open pages up to date ---------------- */

    public function revision(): string
    {
        return (string) Cache::get(self::REVISION_KEY, 'start');
    }

    public function bumpRevision(): void
    {
        Cache::forever(self::REVISION_KEY, Str::random(12));
    }
}
