<?php

namespace Tests\Unit\Services;

use App\Domain\Access\Role;
use App\Domain\Draw\AcknowledgedVia;
use App\Domain\Draw\DrawStatus;
use App\Models\AuditEvent;
use App\Models\Draw;
use App\Models\User;
use App\Services\DrawAcknowledger;
use App\Services\DrawConflict;
use App\Services\DrawService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\CoversClass;
use Tests\TestCase;

#[CoversClass(DrawAcknowledger::class)]
class DrawAcknowledgerTest extends TestCase
{
    use RefreshDatabase;

    private User $delegate;

    protected function setUp(): void
    {
        parent::setUp();
        $this->fakeDrand();
        $this->delegate = $this->official();
    }

    private function draw(): Draw
    {
        $input = ['athletes' => $this->athletes(5)];

        return app(DrawService::class)->create($input, $input, $this->delegate);
    }

    public function test_a_new_online_draw_is_not_acknowledged(): void
    {
        $draw = $this->draw();
        $this->assertFalse($draw->acknowledged);
        $this->assertFalse($draw->isPublic());
    }

    public function test_acknowledging_sets_the_flag_and_audits_who_and_when(): void
    {
        $draw = app(DrawAcknowledger::class)->acknowledge($this->draw(), $this->delegate);

        $this->assertTrue($draw->acknowledged);
        $this->assertTrue($draw->fresh()->acknowledged);
        $event = AuditEvent::where('action', 'draw.acknowledged')->firstOrFail();
        $this->assertSame($this->delegate->id, $event->actor_id);
        $this->assertSame($draw->id, $event->subject_id);
        $this->assertNotSame('', $event->occurred_at);
    }

    public function test_acknowledging_twice_writes_one_audit_event(): void
    {
        $draw = $this->draw();
        app(DrawAcknowledger::class)->acknowledge($draw, $this->delegate);
        app(DrawAcknowledger::class)->acknowledge($draw, $this->delegate);
        $this->assertSame(1, AuditEvent::where('action', 'draw.acknowledged')->count());
    }

    public function test_another_official_cannot_acknowledge_but_an_admin_can(): void
    {
        $draw = $this->draw();
        try {
            app(DrawAcknowledger::class)->acknowledge($draw, $this->official());
            $this->fail('expected AuthorizationException');
        } catch (AuthorizationException) {
            $this->assertFalse($draw->fresh()->acknowledged);
        }
        $this->assertTrue(app(DrawAcknowledger::class)->acknowledge($draw, User::factory()->create(['role' => Role::Admin]))->acknowledged);
    }

    public function test_a_superseded_draw_cannot_be_acknowledged(): void
    {
        $draw = $this->draw();
        $draw->status = DrawStatus::Superseded;
        $draw->save();
        $this->expectException(DrawConflict::class);
        app(DrawAcknowledger::class)->acknowledge($draw, $this->delegate);
    }

    public function test_the_database_refuses_to_take_an_acknowledgement_back(): void
    {
        $draw = app(DrawAcknowledger::class)->acknowledge($this->draw(), $this->delegate);
        $this->expectExceptionMessage('draws are immutable');
        DB::table('draws')->where('id', $draw->id)->update(['acknowledged' => false]);
    }

    public function test_record_at_creation_writes_the_audit_event(): void
    {
        $draw = $this->draw();
        app(DrawAcknowledger::class)->recordAtCreation($draw, $this->delegate, AcknowledgedVia::OfflineImport);
        $this->assertSame(['how' => 'offline_import'], AuditEvent::where('action', 'draw.acknowledged')->firstOrFail()->details);
    }
}
