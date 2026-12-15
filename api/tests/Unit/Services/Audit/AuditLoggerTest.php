<?php

namespace Tests\Unit\Services\Audit;

use App\Domain\Audit\AuditAction;
use App\Domain\Audit\AuditSubject;
use App\Services\Audit\AuditLogger;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\CoversClass;
use Tests\TestCase;

#[CoversClass(AuditLogger::class)]
class AuditLoggerTest extends TestCase
{
    use RefreshDatabase;

    public function test_each_event_chains_onto_the_previous_one(): void
    {
        $log = app(AuditLogger::class);
        $first = $log->record(AuditAction::RuleSetPublished, null, AuditSubject::RuleSet, '1', [], 'system');
        $second = $log->record(AuditAction::DrawCreated, $this->official(), AuditSubject::Draw, '2', ['x' => 1.5]);

        $this->assertSame(AuditLogger::GENESIS, $first->prev_hash);
        $this->assertSame($first->row_hash, $second->prev_hash);
        $this->assertSame($second->row_hash, $log->head());
        $this->assertNull($log->verify());
    }

    public function test_actor_label_defaults_to_the_users_email(): void
    {
        $user = $this->official();
        $this->assertSame($user->email, app(AuditLogger::class)->record(AuditAction::AuthTokenCreated, $user)->actor_label);
    }

    public function test_hash_row_depends_on_the_previous_hash_and_every_field(): void
    {
        $row = [
            'occurred_at' => '2026-12-12 10:00:00.000000',
            'actor_id' => null,
            'actor_label' => 'a',
            'action' => 'x',
            'subject_type' => null,
            'subject_id' => null,
            'details' => ['p' => 1.5],
            'request_id' => null,
        ];
        $hash = AuditLogger::hashRow('0', $row);

        $this->assertNotSame($hash, AuditLogger::hashRow('1', $row));
        $this->assertNotSame($hash, AuditLogger::hashRow('0', ['action' => 'y'] + $row));
        $this->assertSame($hash, AuditLogger::hashRow('0', ['details' => ['p' => '1.5']] + $row)); // floats are hashed as strings
    }

    public function test_verify_on_an_empty_log_is_intact(): void
    {
        $this->assertNull(app(AuditLogger::class)->verify());
        $this->assertNull(app(AuditLogger::class)->head());
    }
}
