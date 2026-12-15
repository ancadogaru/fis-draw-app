<?php

namespace Tests\Unit\Services;

use App\Repositories\AuditEventRepository;
use App\Repositories\DrawFailureRepository;
use App\Repositories\MonitoringRepository;
use App\Services\Audit\AuditLogger;
use App\Services\OperationsOverviewService;
use Illuminate\Support\Collection;
use PHPUnit\Framework\Attributes\CoversClass;
use Tests\TestCase;

#[CoversClass(OperationsOverviewService::class)]
class OperationsOverviewServiceTest extends TestCase
{
    public function test_overview_gathers_incidents_failures_spool_and_audit_chain(): void
    {
        $incidents = new Collection(['incident']);
        $failures = new Collection(['failure']);
        $monitoring = $this->createMock(MonitoringRepository::class);
        $monitoring->expects($this->once())->method('latestIncidents')->with(50)->willReturn($incidents);
        $failureRepository = $this->createMock(DrawFailureRepository::class);
        $failureRepository->expects($this->once())->method('latest')->with(50)->willReturn($failures);
        $events = $this->createMock(AuditEventRepository::class);
        $events->method('count')->willReturn(12);
        $audit = $this->createMock(AuditLogger::class);
        $audit->method('head')->willReturn('abc');
        $audit->method('verify')->willReturn(null);

        $overview = (new OperationsOverviewService($audit, $events, $failureRepository, $monitoring))->overview();

        $this->assertSame($incidents, $overview['incidents']);
        $this->assertSame($failures, $overview['draw_failures']);
        $this->assertIsInt($overview['spool_lines']);
        $this->assertSame(['events' => 12, 'head' => 'abc', 'first_broken_row' => null], $overview['audit']);
    }
}
