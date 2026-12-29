<?php

namespace App\Http\Controllers\Api;

use App\Exceptions\TrackerException;
use App\Http\Controllers\Controller;
use App\Models\Activity;
use App\Models\Allocation;
use App\Models\ProofFile;
use App\Models\Submission;
use App\Models\User;
use App\Services\Tracker;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * The Archive on the Users screen (admins only). An archived account is one that's turned off: it can't
 * sign in, but its reports and targets stay in the plans. From there it's restored, or deleted for good.
 */
class AccountArchiveController extends Controller
{
    public function __construct(private Tracker $tracker) {}

    /**
     * POST /api/people/{id}/archive
     */
    public function store(Request $request, string $id): JsonResponse
    {
        $account = $this->find($id);
        if ($account->is($request->user())) {
            throw new TrackerException("You can't archive your own account.");
        }

        return $this->turn($account, false);
    }

    /**
     * POST /api/people/{id}/restore: signs in again with the same username and password.
     */
    public function restore(string $id): JsonResponse
    {
        return $this->turn($this->find($id), true);
    }

    /**
     * GET /api/people/{id}/records: what would be deleted with this account, in every plan year.
     */
    public function show(string $id): JsonResponse
    {
        return response()->json($this->records($this->find($id)));
    }

    /**
     * DELETE /api/people/{id}: an archived account and everything that belongs to it, including its proof files.
     */
    public function destroy(string $id): JsonResponse
    {
        $paths = DB::transaction(function () use ($id) {
            $account = $this->find($id, lock: true);
            if ($account->active) {
                throw new TrackerException('Move this account to the Archive before deleting it.');
            }
            $records = $this->records($account);
            $files = ProofFile::query()->where('user_id', $account->id);
            $paths = $files->pluck('path');

            $files->delete();
            Activity::query()->where('user_id', $account->id)->delete(); // its budget goes with it
            $account->delete(); // its reports, targets and notifications go with it
            $this->tracker->log('user.deleted', ['aboutUserId' => $account->id, 'aboutName' => $account->accountLabel()], $this->summary($records));

            return $paths;
        });
        $this->deleteFiles($paths);

        return response()->json(null);
    }

    private function find(string $id, bool $lock = false): User
    {
        return User::query()->when($lock, fn ($query) => $query->lockForUpdate())->find($id)
            ?? throw new TrackerException('That account no longer exists.');
    }

    private function turn(User $account, bool $active): JsonResponse
    {
        if ($account->active !== $active) {
            $account->update(['active' => $active]);
            $this->tracker->log($active ? 'user.restored' : 'user.archived', ['aboutUserId' => $account->id, 'aboutName' => $account->name]);
        }

        return response()->json($account->toTracker());
    }

    /**
     * @return array{reports: int, approved: int, files: int, indicators: int, activities: int, years: array<int, int>}
     */
    private function records(User $account): array
    {
        $reports = Submission::query()->where('user_id', $account->id)->get(['plan_year', 'status']);
        $targets = Allocation::query()->where('user_id', $account->id)->get(['plan_year', 'indicator_id']);
        $activities = Activity::query()->where('user_id', $account->id)->get(['plan_year']);

        return [
            'reports' => $reports->count(),
            'approved' => $reports->where('status', 'approved')->count(),
            'files' => ProofFile::query()->where('user_id', $account->id)->count(),
            'indicators' => $targets->unique('indicator_id')->count(),
            'activities' => $activities->count(),
            'years' => collect([$reports, $targets, $activities])->flatMap(fn (Collection $rows) => $rows->pluck('plan_year'))
                ->map(fn ($year) => (int) $year)->unique()->sort()->values()->all(),
        ];
    }

    /**
     * What was deleted, for History: "40 reports, 12 proof files, targets on 14 indicators".
     *
     * @param  array{reports: int, files: int, indicators: int, activities: int}  $records
     */
    private function summary(array $records): string
    {
        return collect(['reports' => 'report', 'files' => 'proof file', 'indicators' => 'indicator', 'activities' => 'activity'])
            ->filter(fn (string $word, string $key) => $records[$key] > 0)
            ->map(fn (string $word, string $key) => ($key === 'indicators' ? 'targets on ' : '').$records[$key].' '.Str::plural($word, $records[$key]))
            ->implode(', ');
    }

    /**
     * The account is gone by now, so a file that couldn't be deleted is only noted in the log.
     *
     * @param  Collection<int, string>  $paths
     */
    private function deleteFiles(Collection $paths): void
    {
        $disk = config('tracker.proof_disk');
        if ($paths->isNotEmpty() && ! Storage::disk($disk)->delete($paths->all())) {
            report(new RuntimeException("Some proof files of a deleted account are still on the \"{$disk}\" disk: ".$paths->implode(', ')));
        }
    }
}
