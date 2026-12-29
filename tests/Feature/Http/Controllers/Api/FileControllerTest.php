<?php

namespace Tests\Feature\Http\Controllers\Api;

use App\Models\ProofFile;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Tests\TestCase;

class FileControllerTest extends TestCase
{
    use RefreshDatabase;

    public function test_upload_stores_the_file_and_returns_its_details(): void
    {
        Storage::fake('local');
        $employee = User::factory()->create();

        $response = $this->actingAs($employee)->post(route('api.files.store'), [
            'file' => UploadedFile::fake()->create('memo.pdf', 120, 'application/pdf'),
            'description' => '  Signed memo  ',
        ], ['Accept' => 'application/json'])->assertOk()
            ->assertJsonPath('name', 'memo.pdf')
            ->assertJsonPath('type', 'application/pdf')
            ->assertJsonPath('description', 'Signed memo');

        $proof = ProofFile::query()->findOrFail($response->json('id'));
        $this->assertSame($employee->id, $proof->user_id);
        Storage::disk('local')->assertExists($proof->path);
    }

    public function test_files_are_kept_on_the_disk_chosen_in_the_settings(): void
    {
        config(['tracker.proof_disk' => 'supabase']);
        Storage::fake('local');
        Storage::fake('supabase');
        $employee = User::factory()->create();

        $id = $this->actingAs($employee)->post(route('api.files.store'), [
            'file' => UploadedFile::fake()->createWithContent('notes.txt', 'Signed memo'),
        ], ['Accept' => 'application/json'])->assertOk()->json('id');

        $path = ProofFile::query()->findOrFail($id)->path;
        Storage::disk('supabase')->assertExists($path);
        Storage::disk('local')->assertMissing($path);
        $this->get(route('api.files.show', $id))->assertOk()->assertStreamedContent('Signed memo');
    }

    public function test_file_that_could_not_be_saved_returns_422_and_is_not_listed(): void
    {
        Exceptions::fake();
        Storage::shouldReceive('disk->putFileAs')->andReturnFalse();

        $this->actingAs(User::factory()->create())->post(route('api.files.store'), [
            'file' => UploadedFile::fake()->create('memo.pdf', 5, 'application/pdf'),
        ], ['Accept' => 'application/json'])->assertUnprocessable()
            ->assertJsonPath('message', 'memo.pdf could not be saved. Try again.');

        $this->assertDatabaseCount('proof_files', 0);
        Exceptions::assertReported(RuntimeException::class);
    }

    public function test_file_over_the_size_limit_returns_422_and_names_the_limit(): void
    {
        config(['tracker.max_file_mb' => 1]);
        Storage::fake('local');

        $this->actingAs(User::factory()->create())->post(route('api.files.store'), [
            'file' => UploadedFile::fake()->create('scan.pdf', 1025, 'application/pdf'),
        ], ['Accept' => 'application/json'])->assertUnprocessable()
            ->assertJsonPath('message', 'scan.pdf is larger than 1 MB. Attach a smaller file.');

        $this->assertDatabaseCount('proof_files', 0);
    }

    public function test_file_refused_by_php_for_its_size_returns_422_and_names_the_limit(): void
    {
        config(['tracker.max_file_mb' => 1]);
        Storage::fake('local');
        $refused = new UploadedFile(UploadedFile::fake()->create('scan.pdf')->getPathname(), 'scan.pdf', 'application/pdf', UPLOAD_ERR_INI_SIZE, true);

        $this->actingAs(User::factory()->create())->post(route('api.files.store'), ['file' => $refused], ['Accept' => 'application/json'])
            ->assertUnprocessable()
            ->assertJsonPath('message', 'scan.pdf is larger than 1 MB. Attach a smaller file.');

        $this->assertDatabaseCount('proof_files', 0);
    }

    public function test_upload_that_broke_off_returns_422_and_asks_to_try_again(): void
    {
        Storage::fake('local');
        $partial = new UploadedFile(UploadedFile::fake()->create('scan.pdf')->getPathname(), 'scan.pdf', 'application/pdf', UPLOAD_ERR_PARTIAL, true);

        $this->actingAs(User::factory()->create())->post(route('api.files.store'), ['file' => $partial], ['Accept' => 'application/json'])
            ->assertUnprocessable()
            ->assertJsonPath('message', 'The file could not be uploaded. Try again.');

        $this->assertDatabaseCount('proof_files', 0);
    }

    public function test_file_type_outside_the_list_returns_422(): void
    {
        Storage::fake('local');

        $this->actingAs(User::factory()->create())->post(route('api.files.store'), [
            'file' => UploadedFile::fake()->create('page.html', 1, 'text/html'),
        ], ['Accept' => 'application/json'])->assertUnprocessable()
            ->assertJsonPath('message', "page.html can't be attached. Use a PDF, image, Word, Excel, CSV or text file.");

        $this->assertDatabaseCount('proof_files', 0);
    }

    public function test_text_file_containing_html_is_served_as_plain_text_in_a_sandbox(): void
    {
        Storage::fake('local');
        $employee = User::factory()->create();
        $id = $this->actingAs($employee)->post(route('api.files.store'), [
            'file' => UploadedFile::fake()->createWithContent('notes.txt', '<html><script>alert(1)</script></html>'),
        ], ['Accept' => 'application/json'])->json('id');

        $this->actingAs(User::factory()->admin()->create())->get(route('api.files.show', $id))
            ->assertOk()
            ->assertHeader('Content-Type', 'text/plain; charset=utf-8')
            ->assertHeader('Content-Security-Policy', 'sandbox');
    }

    public function test_another_employee_gets_404_for_someone_elses_file(): void
    {
        Storage::fake('local');
        $owner = User::factory()->create();
        $id = $this->actingAs($owner)->post(route('api.files.store'), [
            'file' => UploadedFile::fake()->create('memo.pdf', 5, 'application/pdf'),
        ], ['Accept' => 'application/json'])->json('id');

        $this->actingAs(User::factory()->create())->getJson(route('api.files.show', $id))
            ->assertNotFound()
            ->assertJsonPath('message', 'That file no longer exists.');
        $this->actingAs($owner)->get(route('api.files.show', $id))->assertOk();
    }
}
