<?php

namespace Tests\Unit\Services\Failures;

use App\Domain\Draw\DrawMode;
use App\Domain\Draw\FailureStage;
use App\Models\DrawFailure;
use App\Services\Failures\FailureRecorder;
use App\Services\Failures\FailureSpool;
use App\Services\Failures\SpoolingFailureRecorder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\CoversClass;
use RuntimeException;
use Tests\TestCase;

#[CoversClass(SpoolingFailureRecorder::class)]
class SpoolingFailureRecorderTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        @unlink(FailureSpool::path());
        parent::tearDown();
    }

    public function test_is_the_bound_failure_recorder(): void
    {
        $this->assertInstanceOf(SpoolingFailureRecorder::class, app(FailureRecorder::class));
    }

    public function test_records_a_failure_row_with_its_context(): void
    {
        $id = app(FailureRecorder::class)->record(FailureStage::Randomness, new RuntimeException('beacon down'), ['mode' => DrawMode::Official, 'payload_hash' => 'abc']);

        $row = DrawFailure::findOrFail($id);
        $this->assertSame(FailureStage::Randomness, $row->stage);
        $this->assertSame(DrawMode::Official, $row->mode);
        $this->assertSame(RuntimeException::class, $row->error_class);
        $this->assertSame('beacon down', $row->message);
        $this->assertSame('abc', $row->payload_hash);
    }

    public function test_replaying_an_empty_or_missing_spool_does_nothing(): void
    {
        @unlink(FailureSpool::path());
        $this->assertSame(0, app(FailureRecorder::class)->replaySpool());
    }

    public function test_when_the_database_is_down_the_failure_goes_to_the_spool_and_is_replayed_later(): void
    {
        $recorder = app(FailureRecorder::class);
        $port = config('database.connections.mysql.port');
        config(['database.connections.mysql.port' => 1]); // nothing listens there
        app('db')->purge('mysql');

        $id = $recorder->record(FailureStage::Persist, new RuntimeException('database gone'), ['mode' => DrawMode::Official]);

        $this->assertFileExists(FailureSpool::path());
        $this->assertStringContainsString($id, file_get_contents(FailureSpool::path()));

        config(['database.connections.mysql.port' => $port]);
        app('db')->purge('mysql');
        $this->beginDatabaseTransaction();

        $this->artisan('failures:replay')->assertSuccessful();
        $this->assertTrue(DrawFailure::findOrFail($id)->replayed_from_spool);
        clearstatcache();
        $this->assertSame(0, filesize(FailureSpool::path()));
    }
}
