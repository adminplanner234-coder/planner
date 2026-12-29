<?php

namespace App\Http\Controllers\Api;

use App\Exceptions\TrackerException;
use App\Http\Controllers\Controller;
use App\Models\ProofFile;
use App\Services\Tracker;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Proof files attached to reports. Files are kept in storage/app/private/proofs, or in Supabase Storage
 * when TRACKER_PROOF_DISK=supabase.
 */
class FileController extends Controller
{
    /**
     * File types the report form accepts, and the type each one is served as. The type comes
     * from the extension, never from the file's contents, so an upload can't pose as a web page.
     *
     * @var array<string, string>
     */
    public const TYPES = [
        'pdf' => 'application/pdf',
        'jpg' => 'image/jpeg',
        'jpeg' => 'image/jpeg',
        'png' => 'image/png',
        'gif' => 'image/gif',
        'webp' => 'image/webp',
        'doc' => 'application/msword',
        'docx' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
        'xls' => 'application/vnd.ms-excel',
        'xlsx' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        'csv' => 'text/csv',
        'txt' => 'text/plain',
    ];

    public function __construct(private Tracker $tracker) {}

    /**
     * POST /api/files (multipart upload: file + optional description) -> { id, name, size, type, description }
     */
    public function store(Request $request): JsonResponse
    {
        $file = $request->file('file');
        $maxMb = $this->tracker->maxFileMb();
        $name = $file?->getClientOriginalName();
        $tooLarge = in_array($file?->getError(), [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true); // refused by PHP itself
        if (! $file || (! $file->isValid() && ! $tooLarge)) {
            throw new TrackerException('The file could not be uploaded. Try again.');
        }
        if ($tooLarge || $file->getSize() > $maxMb * 1048576) {
            throw new TrackerException("{$name} is larger than {$maxMb} MB. Attach a smaller file.");
        }
        $extension = strtolower($file->getClientOriginalExtension());
        if (! isset(self::TYPES[$extension])) {
            throw new TrackerException("{$name} can't be attached. Use a PDF, image, Word, Excel, CSV or text file.");
        }
        $id = $this->tracker->newId('f');
        $path = $file->storeAs('proofs', $id.'.'.$extension, config('tracker.proof_disk'));
        if ($path === false) {
            report(new RuntimeException("Proof file {$id}.{$extension} could not be saved on the \"".config('tracker.proof_disk').'" disk.'));

            throw new TrackerException("{$name} could not be saved. Try again.");
        }
        $proof = ProofFile::create([
            'id' => $id,
            'user_id' => $request->user()->id,
            'path' => $path,
            'name' => $name,
            'size' => $file->getSize(),
            'mime' => self::TYPES[$extension],
            'description' => mb_substr(trim((string) $request->input('description', '')), 0, (int) config('tracker.max_file_description')),
        ]);

        return response()->json([
            'id' => $proof->id,
            'name' => $proof->name,
            'size' => $proof->size,
            'type' => (string) $proof->mime,
            'description' => (string) $proof->description,
        ]);
    }

    /**
     * GET /api/files/{id}: the file itself. Admins can open any proof; employees their own.
     */
    public function show(Request $request, string $id): StreamedResponse|JsonResponse
    {
        $proof = ProofFile::find($id);
        $user = $request->user();
        $allowed = $proof && ($user->isAdmin() || $proof->user_id === $user->id);
        $disk = Storage::disk(config('tracker.proof_disk'));
        if (! $allowed || ! $disk->exists($proof->path)) {
            return response()->json(['message' => 'That file no longer exists.'], 404);
        }

        return $disk->response($proof->path, $proof->name, [
            'Content-Type' => self::TYPES[strtolower(pathinfo($proof->path, PATHINFO_EXTENSION))] ?? 'application/octet-stream',
            'X-Content-Type-Options' => 'nosniff',
            'Content-Security-Policy' => 'sandbox',
        ], 'inline');
    }
}
