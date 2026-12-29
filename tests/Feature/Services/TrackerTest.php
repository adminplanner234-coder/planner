<?php

namespace Tests\Feature\Services;

use App\Services\Tracker;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

class TrackerTest extends TestCase
{
    public function test_largest_file_is_the_limit_in_the_settings(): void
    {
        config(['tracker.max_file_mb' => 1]);

        $this->assertSame(1, app(Tracker::class)->maxFileMb());
    }

    public function test_largest_file_never_goes_over_what_php_accepts(): void
    {
        config(['tracker.max_file_mb' => PHP_INT_MAX]);

        $this->assertLessThanOrEqual(UploadedFile::getMaxFilesize(), app(Tracker::class)->maxFileMb() * 1048576);
    }
}
