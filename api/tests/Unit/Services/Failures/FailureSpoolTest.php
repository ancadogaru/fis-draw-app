<?php

namespace Tests\Unit\Services\Failures;

use App\Services\Failures\FailureSpool;
use PHPUnit\Framework\Attributes\CoversClass;
use Tests\TestCase;

#[CoversClass(FailureSpool::class)]
class FailureSpoolTest extends TestCase
{
    public function test_the_spool_is_a_json_lines_file_in_storage(): void
    {
        $this->assertSame(storage_path('spool/failures.jsonl'), FailureSpool::path());
    }
}
