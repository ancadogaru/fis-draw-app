<?php

namespace Tests\Feature;

use App\Domain\Draw\FailureStage;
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
        $this->assertSame(FailureStage::Persist, $failure->stage);
        $this->assertStringContainsString('Lost connection', $failure->message);
    }

    public function test_drand_down_is_recorded_as_a_failure(): void
    {
        Sanctum::actingAs($this->official());
        $this->drandDown = true;
        $res = $this->postJson('/draws', ['athletes' => $this->athletes(5)])->assertStatus(503);
        $this->assertSame(FailureStage::Randomness, DrawFailure::findOrFail($res->json('failure_id'))->stage);
    }
}
