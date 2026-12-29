<?php

namespace Tests\Feature\Http\Controllers\Api;

use App\Models\Activity;
use App\Models\ActivityExpense;
use App\Models\Allocation;
use App\Models\Indicator;
use App\Models\ProofFile;
use App\Models\Submission;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\TestWith;
use RuntimeException;
use Tests\TestCase;

class AccountArchiveControllerTest extends TestCase
{
    use RefreshDatabase;

    public function test_archived_account_keeps_its_reports(): void
    {
        $employee = User::factory()->create();
        $report = Submission::factory()->approved()->create(['user_id' => $employee->id]);

        $this->actingAs(User::factory()->admin()->create())->postJson(route('api.people.archive', $employee->id))
            ->assertOk()
            ->assertJsonPath('active', false);

        $this->assertFalse($employee->fresh()->active);
        $this->assertModelExists($report);
        $this->assertDatabaseHas('audit_logs', ['action' => 'user.archived']);
    }

    public function test_admin_cannot_archive_their_own_account(): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)->postJson(route('api.people.archive', $admin->id))
            ->assertUnprocessable()
            ->assertJsonPath('message', "You can't archive your own account.");

        $this->assertTrue($admin->fresh()->active);
    }

    public function test_restored_account_signs_in_with_the_same_password(): void
    {
        $employee = User::factory()->inactive()->create(['username' => 'lea.ramos']);

        $this->actingAs(User::factory()->admin()->create())->postJson(route('api.people.restore', $employee->id))
            ->assertOk()
            ->assertJsonPath('active', true);
        $this->post(route('logout'));

        $this->post(route('login.attempt'), ['username' => 'lea.ramos', 'password' => 'password']);
        $this->assertAuthenticatedAs($employee);
        $this->assertDatabaseHas('audit_logs', ['action' => 'user.restored']);
    }

    public function test_records_count_everything_that_belongs_to_the_account(): void
    {
        $employee = User::factory()->inactive()->create();
        $indicator = Indicator::factory()->create();
        Allocation::factory()->forIndicator($indicator)->create(['user_id' => $employee->id]);
        Submission::factory()->forIndicator($indicator)->approved()->create(['user_id' => $employee->id, 'month' => 0]);
        Submission::factory()->forIndicator($indicator)->create(['user_id' => $employee->id, 'month' => 1]);
        Submission::factory()->forIndicator($indicator)->approved()->create(['month' => 0]);

        $this->actingAs(User::factory()->admin()->create())->getJson(route('api.people.records', $employee->id))
            ->assertOk()
            ->assertExactJson(['reports' => 2, 'approved' => 1, 'files' => 0, 'indicators' => 1, 'activities' => 0, 'years' => [$indicator->plan_year]]);
    }

    public function test_deleting_an_archived_account_deletes_everything_in_it_and_nothing_of_others(): void
    {
        Storage::fake('local');
        Storage::put('proofs/fown.pdf', 'own');
        Storage::put('proofs/fother.pdf', 'other');
        $employee = User::factory()->inactive()->create(['name' => 'Lea Ramos', 'area' => 'NC Loon']);
        $other = User::factory()->create();
        $indicator = Indicator::factory()->create();
        $own = [];
        $others = [];
        foreach ([[$employee, &$own, 'fown'], [$other, &$others, 'fother']] as [$user, &$records, $file]) {
            $activity = Activity::factory()->create(['user_id' => $user->id, 'plan_year' => $indicator->plan_year]);
            $records = [
                Submission::factory()->forIndicator($indicator)->approved()->create(['user_id' => $user->id]),
                Allocation::factory()->forIndicator($indicator)->create(['user_id' => $user->id]),
                ProofFile::query()->create(['id' => $file, 'user_id' => $user->id, 'path' => "proofs/{$file}.pdf", 'name' => 'proof.pdf', 'size' => 3, 'mime' => 'application/pdf']),
                $activity,
                ActivityExpense::factory()->create(['activity_id' => $activity->id]),
            ];
        }
        unset($records);

        $this->actingAs(User::factory()->admin()->create())->deleteJson(route('api.people.destroy', $employee->id))->assertOk();

        $this->assertModelMissing($employee);
        array_map($this->assertModelMissing(...), $own);
        array_map($this->assertModelExists(...), [$other, ...$others]);
        Storage::disk('local')->assertMissing('proofs/fown.pdf');
        Storage::disk('local')->assertExists('proofs/fother.pdf');
        $this->assertDatabaseHas('audit_logs', ['action' => 'user.deleted', 'detail' => '1 report, 1 proof file, targets on 1 indicator, 1 activity']);
        $this->getJson(route('api.context'))->assertJsonPath("deletedUsers.{$employee->id}", 'Lea Ramos - NC Loon');
    }

    public function test_account_that_is_not_archived_cannot_be_deleted(): void
    {
        $report = Submission::factory()->create();

        $this->actingAs(User::factory()->admin()->create())->deleteJson(route('api.people.destroy', $report->user_id))
            ->assertUnprocessable()
            ->assertJsonPath('message', 'Move this account to the Archive before deleting it.');

        $this->assertModelExists($report);
    }

    public function test_account_is_still_deleted_when_the_storage_fails(): void
    {
        Exceptions::fake();
        Storage::shouldReceive('disk->delete')->andReturnFalse();
        $employee = User::factory()->inactive()->create();
        ProofFile::query()->create(['id' => 'f1', 'user_id' => $employee->id, 'path' => 'proofs/f1.pdf', 'name' => 'proof.pdf', 'size' => 3, 'mime' => 'application/pdf']);

        $this->actingAs(User::factory()->admin()->create())->deleteJson(route('api.people.destroy', $employee->id))->assertOk();

        $this->assertModelMissing($employee);
        Exceptions::assertReported(RuntimeException::class);
    }

    #[TestWith(['postJson', 'api.people.archive'])]
    #[TestWith(['postJson', 'api.people.restore'])]
    #[TestWith(['getJson', 'api.people.records'])]
    #[TestWith(['deleteJson', 'api.people.destroy'])]
    public function test_only_admins_use_the_archive(string $method, string $route): void
    {
        $account = User::factory()->inactive()->create();

        $this->actingAs(User::factory()->create())->{$method}(route($route, $account->id))->assertForbidden();

        $this->assertFalse($account->fresh()->active);
    }

    public function test_account_that_was_already_deleted_returns_422(): void
    {
        $this->actingAs(User::factory()->admin()->create())->deleteJson(route('api.people.destroy', 'ugone'))
            ->assertUnprocessable()
            ->assertJsonPath('message', 'That account no longer exists.');
    }
}
