<?php

namespace Tests\Unit\Services;

use App\Models\AuditEvent;
use App\Repositories\AuditEventRepository;
use App\Services\AuditTrailService;
use Illuminate\Pagination\LengthAwarePaginator;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(AuditTrailService::class)]
class AuditTrailServiceTest extends TestCase
{
    public function test_lists_rows_for_one_actor_with_page_meta(): void
    {
        $event = (new AuditEvent)->forceFill([
            'id' => 7,
            'occurred_at' => '2026-12-01 10:00:00',
            'action' => 'draw.created',
            'actor_label' => 'official@example.test',
            'subject_type' => 'draw',
            'subject_id' => 'A',
        ]);
        $repository = $this->createMock(AuditEventRepository::class);
        $repository->expects($this->once())->method('paginate')->with('official@example.test', 25)
            ->willReturn(new LengthAwarePaginator([$event], 1, 25, 1));

        $page = (new AuditTrailService($repository))->list('official@example.test', 25);

        $this->assertSame(['page' => 1, 'last_page' => 1, 'per_page' => 25, 'total' => 1], $page['meta']);
        $this->assertSame(
            ['id', 'occurred_at', 'action', 'actor_label', 'subject_type', 'subject_id'],
            array_keys($page['data']->first()),
        );
        $this->assertSame('draw.created', $page['data']->first()['action']);
    }

    public function test_actors_come_straight_from_the_repository(): void
    {
        $repository = $this->createMock(AuditEventRepository::class);
        $repository->method('actors')->willReturn(['system', 'admin@example.test']);

        $this->assertSame(['system', 'admin@example.test'], (new AuditTrailService($repository))->actors());
    }
}
