<?php

use App\Services\Audit\AuditLogger;
use App\Services\Ceremony\CeremonyService;
use App\Services\Failures\FailureRecorder;
use App\Services\Monitoring\MonitorRunner;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;
use Illuminate\Support\Facades\Storage;

Artisan::command('monitors:check', function (MonitorRunner $runner) {
    foreach ($runner->runAll() as $key => $state) {
        $this->line(str_pad($key, 16).$state);
    }
})->purpose('Run the in-app monitors, open or resolve incidents, send deduplicated alerts');

Artisan::command('failures:replay', function (FailureRecorder $recorder) {
    $this->info('Replayed '.$recorder->replaySpool().' spooled failure(s).');
})->purpose('Move failures spooled while the database was down into draw_failures');

Artisan::command('audit:verify', function (AuditLogger $audit) {
    $broken = $audit->verify();
    if ($broken !== null) {
        $this->error("Audit chain broken at row $broken.");

        return 1;
    }
    $this->info('Audit chain intact. Head: '.($audit->head() ?? '(empty)'));
})->purpose('Walk the hash-chained audit trail');

Artisan::command('audit:anchor', function (AuditLogger $audit) {
    // Production: an S3 bucket with Object Lock (compliance mode), so the anchors cannot be rewritten.
    $head = $audit->head();
    if ($head) {
        Storage::disk(config('draw.audit_anchor_disk', 'local'))->put('audit-anchors/'.now()->format('Y/m/d/His').'.txt', $head);
        $this->info("Anchored $head");
    }
})->purpose('Copy the audit chain head to write-once storage');

Artisan::command('ceremonies:expire', function (CeremonyService $service) {
    $this->info('Abandoned '.$service->expireWindows().' ceremony window(s).');
})->purpose('Record ceremonies whose window ended without a press');

Schedule::command('failures:replay')->everyMinute()->withoutOverlapping();
Schedule::command('monitors:check')->everyThirtySeconds()->withoutOverlapping();
Schedule::command('ceremonies:expire')->everyMinute();
Schedule::command('audit:anchor')->hourly();
