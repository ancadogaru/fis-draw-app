<?php

namespace Tests\Feature;

use App\Models\Draw;
use App\Models\DrawFailure;
use App\Services\Failures\FailureRecorder;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use RuntimeException;
use Tests\TestCase;

class FailureRecordingTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->fakeDrand();
        @unlink(FailureRecorder::spoolPath());
    }

    public function test_a_database_failure_before_commit_gives_503_a_failure_record_and_no_draw(): void
    {
        Sanctum::actingAs($this->official());
        Draw::creating(fn () => throw new QueryException('mysql', 'insert into draws', [], new RuntimeException('Lost connection to MySQL server')));

        $res = $this->postJson('/draws', ['athletes' => $this->athletes(5)])->assertStatus(503);

        $this->assertSame(0, Draw::count());
        $failure = DrawFailure::findOrFail($res->json('failure_id'));
        $this->assertSame('persist', $failure->stage);
        $this->assertStringContainsString('Lost connection', $failure->message);
    }

    public function test_drand_down_is_recorded_as_a_failure(): void
    {
        Sanctum::actingAs($this->official());
        $this->drandDown = true;
        $res = $this->postJson('/draws', ['athletes' => $this->athletes(5)])->assertStatus(503);
        $this->assertSame('randomness', DrawFailure::findOrFail($res->json('failure_id'))->stage);
    }

    public function test_when_the_database_is_down_the_failure_goes_to_the_spool_and_is_replayed_later(): void
    {
        $recorder = app(FailureRecorder::class);
        config(['database.connections.mysql.port' => 1]); // nothing listens there
        app('db')->purge('mysql');

        $id = $recorder->record('persist', new RuntimeException('database gone'), ['mode' => 'official']);

        $this->assertFileExists(FailureRecorder::spoolPath());
        $this->assertStringContainsString($id, file_get_contents(FailureRecorder::spoolPath()));

        config(['database.connections.mysql.port' => env('DB_PORT', 3306)]);
        app('db')->purge('mysql');
        $this->beginDatabaseTransaction();

        $this->artisan('failures:replay')->assertSuccessful();
        $this->assertTrue(DrawFailure::findOrFail($id)->replayed_from_spool);
        clearstatcache();
        $this->assertSame(0, filesize(FailureRecorder::spoolPath()));
    }
}
