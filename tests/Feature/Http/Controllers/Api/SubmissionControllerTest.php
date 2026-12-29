<?php

namespace Tests\Feature\Http\Controllers\Api;

use App\Models\Indicator;
use App\Models\Plan;
use App\Models\ProofFile;
use App\Models\Submission;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class SubmissionControllerTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['tracker.demo_today' => '2027-05-12']);
    }

    public function test_employee_submits_a_report_and_the_admins_are_notified(): void
    {
        $admin = User::factory()->admin()->create();
        $employee = User::factory()->create();
        $indicator = Indicator::factory()->create();

        $this->actingAs($employee)->postJson(route('api.submissions.batch'), [
            'entries' => [['indicatorId' => $indicator->id, 'month' => 3, 'value' => 9, 'remarks' => 'Two seminars', 'attachments' => []]],
            'submit' => true,
        ])->assertOk()->assertExactJson(['changed' => 1]);

        $this->assertDatabaseHas('submissions', ['user_id' => $employee->id, 'indicator_id' => $indicator->id, 'month' => 3, 'value' => 9, 'remarks' => 'Two seminars', 'status' => 'submitted']);
        $this->assertDatabaseHas('user_notifications', ['to_user_id' => $admin->id, 'type' => 'submitted', 'actor_id' => $employee->id, 'month' => 3]);
        $this->assertDatabaseHas('audit_logs', ['action' => 'report.submitted', 'user_id' => $employee->id]);
    }

    public function test_report_waiting_for_approval_is_not_changed_by_another_save(): void
    {
        $employee = User::factory()->create();
        $indicator = Indicator::factory()->create();
        $submission = Submission::factory()->forIndicator($indicator)->submitted()->create(['user_id' => $employee->id, 'month' => 3, 'value' => 5]);

        $this->actingAs($employee)->postJson(route('api.submissions.batch'), [
            'entries' => [['indicatorId' => $indicator->id, 'month' => 3, 'value' => 50, 'attachments' => []]],
            'submit' => false,
        ])->assertOk()->assertExactJson(['changed' => 0]);

        $this->assertSame(5.0, $submission->fresh()->value);
        $this->assertSame('submitted', $submission->fresh()->status);
    }

    public function test_percentage_above_100_returns_422_with_a_message(): void
    {
        $indicator = Indicator::factory()->percent()->create();

        $this->actingAs(User::factory()->create())->postJson(route('api.submissions.batch'), [
            'entries' => [['indicatorId' => $indicator->id, 'month' => 3, 'value' => 1.2, 'attachments' => []]],
            'submit' => false,
        ])->assertUnprocessable()
            ->assertJsonPath('message', 'Fix the highlighted numbers first. Use numbers only, and keep percentages at 100 or below.');

        $this->assertDatabaseCount('submissions', 0);
    }

    public function test_draft_with_only_remarks_is_saved_without_a_number(): void
    {
        $employee = User::factory()->create();
        $indicator = Indicator::factory()->create();

        $this->actingAs($employee)->postJson(route('api.submissions.batch'), [
            'entries' => [['indicatorId' => $indicator->id, 'month' => 3, 'value' => null, 'remarks' => 'Waiting for the final count', 'attachments' => []]],
            'submit' => false,
        ])->assertOk()->assertExactJson(['changed' => 1]);

        $this->assertDatabaseHas('submissions', ['user_id' => $employee->id, 'indicator_id' => $indicator->id, 'month' => 3, 'value' => null, 'remarks' => 'Waiting for the final count', 'status' => 'draft']);
    }

    public function test_submitting_a_report_without_a_number_returns_422_and_saves_nothing(): void
    {
        $withNumber = Indicator::factory()->create();
        $withoutNumber = Indicator::factory()->create();

        $this->actingAs(User::factory()->create())->postJson(route('api.submissions.batch'), [
            'entries' => [
                ['indicatorId' => $withNumber->id, 'month' => 3, 'value' => 4, 'attachments' => []],
                ['indicatorId' => $withoutNumber->id, 'month' => 3, 'value' => null, 'remarks' => 'No count yet', 'attachments' => []],
            ],
            'submit' => true,
        ])->assertUnprocessable()
            ->assertJsonPath('message', 'Enter the number for each report before you submit it.');

        $this->assertDatabaseCount('submissions', 0);
    }

    public function test_ended_plan_returns_422_and_keeps_its_reports_unchanged(): void
    {
        Plan::factory()->create(['year' => 2026]);
        $indicator = Indicator::factory()->create(['plan_year' => 2026]);

        $this->actingAs(User::factory()->create())
            ->withSession(['tracker.year' => 2026])
            ->postJson(route('api.submissions.batch'), [
                'entries' => [['indicatorId' => $indicator->id, 'month' => 3, 'value' => 4, 'attachments' => []]],
                'submit' => true,
            ])->assertUnprocessable()
            ->assertJsonPath('message', "The 2026 plan has ended, so its reports can't be changed.");

        $this->assertDatabaseCount('submissions', 0);
    }

    public function test_proof_files_uploaded_by_someone_else_are_not_attached(): void
    {
        $employee = User::factory()->create();
        $indicator = Indicator::factory()->create();
        $own = ProofFile::query()->create(['id' => 'fown', 'user_id' => $employee->id, 'path' => 'proofs/fown.pdf', 'name' => 'mine.pdf', 'size' => 10, 'mime' => 'application/pdf']);
        $other = ProofFile::query()->create(['id' => 'fother', 'user_id' => User::factory()->create()->id, 'path' => 'proofs/fother.pdf', 'name' => 'theirs.pdf', 'size' => 10, 'mime' => 'application/pdf']);

        $this->actingAs($employee)->postJson(route('api.submissions.batch'), [
            'entries' => [['indicatorId' => $indicator->id, 'month' => 3, 'value' => 2, 'attachments' => [['id' => $own->id], ['id' => $other->id]]]],
            'submit' => false,
        ])->assertOk();

        $attachments = Submission::query()->sole()->attachments;
        $this->assertSame(['fown'], array_column($attachments, 'id'));
    }

    public function test_returning_a_report_without_a_comment_returns_422(): void
    {
        $submission = Submission::factory()->submitted()->create();

        $this->actingAs(User::factory()->admin()->create())
            ->postJson(route('api.submissions.review'), ['ids' => [$submission->id], 'decision' => 'returned', 'comment' => ' '])
            ->assertUnprocessable()
            ->assertJsonPath('message', 'Add a comment so the employee knows what to fix.');

        $this->assertSame('submitted', $submission->fresh()->status);
    }

    public function test_admin_approves_a_report_and_the_employee_is_notified(): void
    {
        $admin = User::factory()->admin()->create();
        $submission = Submission::factory()->submitted()->create();

        $this->actingAs($admin)
            ->postJson(route('api.submissions.review'), ['ids' => [$submission->id], 'decision' => 'approved'])
            ->assertOk()
            ->assertExactJson(['changed' => 1]);

        $submission->refresh();
        $this->assertSame('approved', $submission->status);
        $this->assertSame($admin->id, $submission->reviewer_id);
        $this->assertDatabaseHas('user_notifications', ['to_user_id' => $submission->user_id, 'type' => 'approved', 'actor_id' => $admin->id]);
    }

    public function test_employee_cannot_withdraw_someone_elses_report(): void
    {
        $submission = Submission::factory()->submitted()->create();

        $this->actingAs(User::factory()->create())
            ->postJson(route('api.submissions.withdraw', $submission->id))
            ->assertUnprocessable()
            ->assertJsonPath('message', 'Only reports that are waiting for approval can be withdrawn.');

        $this->assertSame('submitted', $submission->fresh()->status);
    }

    public function test_admin_reopens_an_approved_report_for_correction(): void
    {
        $submission = Submission::factory()->approved()->create();

        $this->actingAs(User::factory()->admin()->create())
            ->postJson(route('api.submissions.reopen', $submission->id))
            ->assertOk()
            ->assertJsonPath('status', 'returned');

        $this->assertDatabaseHas('user_notifications', ['to_user_id' => $submission->user_id, 'type' => 'reopened']);
    }

    public function test_december_report_can_be_submitted_until_its_due_date_in_january(): void
    {
        config(['tracker.demo_today' => '2027-01-05']);
        $indicator = $this->indicatorOfPlan(2026);

        $this->submitReport(User::factory()->create(), $indicator, 11)->assertOk()->assertExactJson(['changed' => 1]);

        $this->assertDatabaseHas('submissions', ['plan_year' => 2026, 'month' => 11, 'status' => 'submitted']);
    }

    public function test_december_report_is_refused_after_its_due_date_in_january(): void
    {
        config(['tracker.demo_today' => '2027-01-06']);
        $indicator = $this->indicatorOfPlan(2026);

        $this->submitReport(User::factory()->create(), $indicator, 11)
            ->assertUnprocessable()
            ->assertJsonPath('message', "The 2026 plan has ended, so its reports can't be changed.");

        $this->assertDatabaseCount('submissions', 0);
    }

    public function test_returned_report_can_be_corrected_after_the_plan_year_has_ended(): void
    {
        $employee = User::factory()->create();
        $indicator = $this->indicatorOfPlan(2026);
        $submission = Submission::factory()->forIndicator($indicator)->create(['user_id' => $employee->id, 'month' => 11, 'value' => 5, 'status' => 'returned', 'reviewed_at' => now()]);

        $this->submitReport($employee, $indicator, 11, submit: false)->assertOk();
        $this->submitReport($employee, $indicator, 11)->assertOk()->assertExactJson(['changed' => 1]);

        $this->assertSame('submitted', $submission->fresh()->status);
        $this->assertSame(4.0, $submission->fresh()->value);
    }

    public function test_report_cannot_be_withdrawn_after_the_plan_year_has_ended(): void
    {
        $employee = User::factory()->create();
        $submission = Submission::factory()->forIndicator($this->indicatorOfPlan(2026))->submitted()->create(['user_id' => $employee->id, 'month' => 11]);

        $this->actingAs($employee)
            ->withSession(['tracker.year' => 2026])
            ->postJson(route('api.submissions.withdraw', $submission->id))
            ->assertUnprocessable()
            ->assertJsonPath('message', "The 2026 plan has ended, so this report can't be withdrawn. It couldn't be submitted again.");

        $this->assertSame('submitted', $submission->fresh()->status);
    }

    public function test_page_showing_another_plan_year_returns_409_and_saves_nothing(): void
    {
        $indicator = Indicator::factory()->create();
        Plan::factory()->create(['year' => 2026]);

        $this->actingAs(User::factory()->create())
            ->withSession(['tracker.year' => 2027])
            ->withHeader('X-Plan-Year', '2026')
            ->postJson(route('api.submissions.batch'), [
                'entries' => [['indicatorId' => $indicator->id, 'month' => 3, 'value' => 4, 'attachments' => []]],
                'submit' => true,
            ])->assertConflict()
            ->assertJsonPath('message', 'Nothing was saved: this page shows the 2026 plan, but another tab switched to 2027. Pick 2026 again in that tab, then try again here.');

        $this->assertDatabaseCount('submissions', 0);
    }

    private function indicatorOfPlan(int $year): Indicator
    {
        return Indicator::factory()->create(['plan_year' => Plan::factory()->create(['year' => $year])->year]);
    }

    private function submitReport(User $employee, Indicator $indicator, int $month, bool $submit = true): TestResponse
    {
        return $this->actingAs($employee)
            ->withSession(['tracker.year' => $indicator->plan_year])
            ->postJson(route('api.submissions.batch'), [
                'entries' => [['indicatorId' => $indicator->id, 'month' => $month, 'value' => 4, 'attachments' => []]],
                'submit' => $submit,
            ]);
    }

    /**
     * @return array<string, array{array<string, mixed>, string}>
     */
    public static function brokenEntries(): array
    {
        return [
            'indicator is a list' => [['indicatorId' => ['i1']], 'That indicator no longer exists.'],
            'number is too large to store' => [['value' => '1e999'], 'Fix the highlighted numbers first. Use numbers only, and keep percentages at 100 or below.'],
        ];
    }

    /**
     * @param  array<string, mixed>  $entry
     */
    #[DataProvider('brokenEntries')]
    public function test_broken_entry_returns_422_and_saves_nothing(array $entry, string $message): void
    {
        $indicator = Indicator::factory()->create();

        $this->actingAs(User::factory()->create())->postJson(route('api.submissions.batch'), [
            'entries' => [[...['indicatorId' => $indicator->id, 'month' => 3, 'value' => 9, 'attachments' => []], ...$entry]],
            'submit' => false,
        ])->assertUnprocessable()->assertJsonPath('message', $message);

        $this->assertDatabaseEmpty('submissions');
    }

    public function test_broken_remarks_and_files_are_left_out_of_a_report(): void
    {
        $indicator = Indicator::factory()->create();

        $this->actingAs(User::factory()->create())->postJson(route('api.submissions.batch'), [
            'entries' => [['indicatorId' => $indicator->id, 'month' => 3, 'value' => 9, 'remarks' => ['x'], 'attachments' => [['id' => ['f1']], 'f2']]],
            'submit' => false,
        ])->assertOk();

        $submission = Submission::query()->sole();
        $this->assertSame('', $submission->remarks);
        $this->assertSame([], $submission->attachments);
    }
}
