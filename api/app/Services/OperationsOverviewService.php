<?php

namespace App\Services;

use App\Repositories\AuditEventRepository;
use App\Repositories\DrawFailureRepository;
use App\Repositories\MonitoringRepository;
use App\Services\Audit\AuditLogger;
use App\Services\Failures\FailureRecorder;

/** Read side of what went wrong: incidents, draw failures, the spool and the audit chain. */
class OperationsOverviewService
{
    /** How many incidents and failures the page shows. */
    private const LATEST = 50;

    public function __construct(
        private readonly AuditLogger $audit,
        private readonly AuditEventRepository $events,
        private readonly DrawFailureRepository $failures,
        private readonly MonitoringRepository $monitoring,
    ) {}

    /** @return array<string, mixed> */
    public function overview(): array
    {
        $spool = FailureRecorder::spoolPath();

        return [
            'incidents' => $this->monitoring->latestIncidents(self::LATEST),
            'draw_failures' => $this->failures->latest(self::LATEST),
            'spool_lines' => is_file($spool) ? count(array_filter(file($spool))) : 0,
            'audit' => [
                'events' => $this->events->count(),
                'head' => $this->audit->head(),
                'first_broken_row' => $this->audit->verify(),
            ],
        ];
    }
}
