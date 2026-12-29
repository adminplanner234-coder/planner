<?php

namespace App\Http\Controllers\Api;

use App\Exceptions\TrackerException;
use App\Http\Controllers\Controller;
use App\Models\Indicator;
use App\Models\ProofFile;
use App\Models\Submission;
use App\Services\Tracker;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Monthly reports: save drafts, submit, withdraw, approve, return and reopen.
 */
class SubmissionController extends Controller
{
    public function __construct(private Tracker $tracker) {}

    /**
     * POST /api/submissions/batch { entries: [{indicatorId, month, value, remarks, attachments}], submit }
     * Saves an employee's monthly entries as drafts, or submits them for approval. A draft can have only
     * remarks or proof so far (value: null). Once the year's December reports were due, only reports the
     * admin sent back can still be changed.
     */
    public function saveBatch(Request $request): JsonResponse
    {
        $user = $request->user();
        $plan = $this->tracker->needPlan();
        if ($plan->year > $this->tracker->thisYear()) {
            throw new TrackerException("The {$plan->year} plan hasn't started yet.");
        }
        $ended = $this->tracker->reportingEnded($plan->year);
        $submit = $request->boolean('submit');
        $entries = array_map(
            fn ($entry) => is_array($entry) ? ['indicatorId' => $this->text($entry['indicatorId'] ?? '')] + $entry : [],
            (array) $request->input('entries', []),
        );
        $types = Indicator::query()->where('plan_year', $plan->year)->pluck('type', 'id');

        foreach ($entries as $entry) {
            $type = $types[$entry['indicatorId'] ?? ''] ?? null;
            $month = $entry['month'] ?? null;
            $value = $entry['value'] ?? null;
            if (! $type || ! is_int($month) || $month < 0 || $month > 11) {
                throw new TrackerException('That indicator no longer exists.');
            }
            if ($value !== null && (! $this->isNumber($value) || $value < 0 || ($type === 'percent' && $value > 1))) {
                throw new TrackerException('Fix the highlighted numbers first. Use numbers only, and keep percentages at 100 or below.');
            }
            if ($submit && $value === null) {
                throw new TrackerException('Enter the number for each report before you submit it.');
            }
        }

        $changed = DB::transaction(function () use ($entries, $plan, $user, $submit, $ended) {
            $changed = 0;
            foreach ($entries as $entry) {
                $submission = Submission::query()->where('plan_year', $plan->year)->where('user_id', $user->id)
                    ->where('indicator_id', $entry['indicatorId'])->where('month', $entry['month'])->first();
                if ($submission && in_array($submission->status, ['approved', 'submitted'], true)) {
                    continue; // locked
                }
                if ($ended && ! $submission?->isForCorrection()) {
                    throw new TrackerException("The {$plan->year} plan has ended, so its reports can't be changed.");
                }
                $submission ??= new Submission([
                    'id' => $this->tracker->newId('s'),
                    'plan_year' => $plan->year,
                    'user_id' => $user->id,
                    'indicator_id' => $entry['indicatorId'],
                    'month' => $entry['month'],
                    'comment' => '',
                ]);
                $submission->fill([
                    'value' => $entry['value'] ?? null,
                    'remarks' => $this->text($entry['remarks'] ?? ''),
                    'attachments' => $this->attachments((array) ($entry['attachments'] ?? []), $user->id),
                    'status' => $submit ? 'submitted' : 'draft',
                    'submitted_at' => $submit ? $this->tracker->now() : $submission->submitted_at,
                ])->save();
                if ($submit) {
                    $this->tracker->notify($this->tracker->adminIds(), ['type' => 'submitted', 'submissionId' => $submission->id, 'indicatorId' => $submission->indicator_id, 'month' => $submission->month]);
                }
                $this->tracker->log($submit ? 'report.submitted' : 'report.draft', $this->tracker->reportRefs($submission) + ['files' => count($submission->attachments)]);
                $changed++;
            }

            return $changed;
        });

        return response()->json(['changed' => $changed]);
    }

    /**
     * POST /api/submissions/{id}/withdraw
     */
    public function withdraw(Request $request, string $id): JsonResponse
    {
        $plan = $this->tracker->needPlan();
        $submission = Submission::query()->where('plan_year', $plan->year)->where('id', $id)->where('user_id', $request->user()->id)->first();
        if (! $submission || $submission->status !== 'submitted') {
            throw new TrackerException('Only reports that are waiting for approval can be withdrawn.');
        }
        if ($submission->reviewed_at === null && $this->tracker->reportingEnded($plan->year)) {
            throw new TrackerException("The {$plan->year} plan has ended, so this report can't be withdrawn. It couldn't be submitted again.");
        }
        $submission->update(['status' => 'draft']);
        $this->tracker->notify($this->tracker->adminIds(), ['type' => 'withdrew', 'submissionId' => $submission->id, 'indicatorId' => $submission->indicator_id, 'month' => $submission->month]);
        $this->tracker->log('report.withdrew', $this->tracker->reportRefs($submission));

        return response()->json($submission->toTracker());
    }

    /**
     * POST /api/submissions/review { ids, decision: 'approved' | 'returned', comment }
     */
    public function review(Request $request): JsonResponse
    {
        $decision = $request->input('decision') === 'returned' ? 'returned' : 'approved';
        $comment = $this->text($request->input('comment'));
        if ($decision === 'returned' && $comment === '') {
            throw new TrackerException('Add a comment so the employee knows what to fix.');
        }
        $plan = $this->tracker->needPlan();
        $changed = DB::transaction(function () use ($request, $plan, $decision, $comment) {
            $changed = 0;
            foreach ((array) $request->input('ids', []) as $id) {
                $submission = Submission::query()->where('plan_year', $plan->year)->where('id', $id)->first();
                if (! $submission || $submission->status !== 'submitted') {
                    continue;
                }
                $submission->update([
                    'status' => $decision,
                    'comment' => $comment,
                    'reviewed_at' => $this->tracker->now(),
                    'reviewer_id' => $request->user()->id,
                ]);
                $this->tracker->notify($submission->user_id, ['type' => $decision, 'submissionId' => $submission->id, 'indicatorId' => $submission->indicator_id, 'month' => $submission->month, 'comment' => $comment]);
                $this->tracker->log('review.'.$decision, $this->tracker->reportRefs($submission) + ['comment' => $comment]);
                $changed++;
            }

            return $changed;
        });

        return response()->json(['changed' => $changed]);
    }

    /**
     * POST /api/submissions/{id}/reopen (unlock an approved month)
     */
    public function reopen(string $id): JsonResponse
    {
        $plan = $this->tracker->needPlan();
        $submission = Submission::query()->where('plan_year', $plan->year)->where('id', $id)->first();
        if (! $submission || $submission->status !== 'approved') {
            throw new TrackerException('Only approved reports can be reopened.');
        }
        $submission->update(['status' => 'returned', 'comment' => 'Reopened by admin for correction.']);
        $this->tracker->notify($submission->user_id, ['type' => 'reopened', 'submissionId' => $submission->id, 'indicatorId' => $submission->indicator_id, 'month' => $submission->month]);
        $this->tracker->log('review.reopened', $this->tracker->reportRefs($submission));

        return response()->json($submission->toTracker());
    }

    /**
     * Keeps only proof files this person uploaded (and the sample files of the demo data).
     *
     * @param  array<int, mixed>  $attachments
     * @return array<int, array<string, mixed>>
     */
    private function attachments(array $attachments, string $userId): array
    {
        $ids = array_filter(array_map(fn ($file) => is_array($file) ? $this->text($file['id'] ?? '') : '', $attachments));
        $owned = ProofFile::query()->whereIn('id', $ids)->where('user_id', $userId)->get()->keyBy('id');
        $maxDescription = (int) config('tracker.max_file_description');
        $out = [];
        foreach ($attachments as $file) {
            if (! is_array($file)) {
                continue;
            }
            $id = $this->text($file['id'] ?? '');
            if ($id !== '') {
                $stored = $owned[$id] ?? null;
                if (! $stored) {
                    continue;
                }
                $out[] = [
                    'id' => $stored->id,
                    'name' => $stored->name,
                    'size' => $stored->size,
                    'type' => (string) $stored->mime,
                    'description' => mb_substr($this->text($file['description'] ?? ''), 0, $maxDescription),
                ];
            } elseif (! empty($file['sample'])) {
                $out[] = [
                    'name' => $this->text($file['name'] ?? ''),
                    'size' => (int) ($file['size'] ?? 0),
                    'type' => $this->text($file['type'] ?? ''),
                    'sample' => true,
                ] + (isset($file['description']) ? ['description' => mb_substr($this->text($file['description']), 0, $maxDescription)] : []);
            }
        }

        return $out;
    }
}
