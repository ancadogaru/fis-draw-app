<?php

namespace App\Services\Failures;

use App\Domain\Draw\FailureStage;
use App\Repositories\DrawFailureRepository;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

/**
 * Records every draw attempt that did not reach a committed row.
 *
 * The record goes to the draw_failures table. If the database itself is what
 * failed, it goes as one JSON line to storage/spool/failures.jsonl (a mounted
 * volume) and to stderr; the scheduler replays the spool once the database is
 * back. Nothing about a failed draw lives only in memory.
 */
class FailureRecorder
{
    private const MAX_MESSAGE_LENGTH = 2000;

    public function __construct(private readonly DrawFailureRepository $failures) {}

    /** @param  array<string, mixed>  $context */
    public function record(FailureStage $stage, Throwable $exception, array $context = []): string
    {
        $row = [
            'id' => strtolower((string) Str::ulid()),
            'occurred_at' => now()->format('Y-m-d H:i:s.u'),
            'stage' => $stage->value,
            'mode' => ($context['mode'] ?? null)?->value,
            'request_id' => request()->attributes->get('request_id'),
            'user_id' => $context['user_id'] ?? null,
            'error_class' => $exception::class,
            'message' => Str::limit($exception->getMessage(), self::MAX_MESSAGE_LENGTH),
            'payload_hash' => $context['payload_hash'] ?? null,
        ];

        Log::error('draw.failed', $row);

        try {
            // Callers record after the draw's transaction has rolled back.
            $this->failures->create($row);
        } catch (Throwable $dbError) {
            $this->spool($row + ['spool_reason' => $dbError->getMessage()]);
        }

        return $row['id'];
    }

    public static function spoolPath(): string
    {
        return storage_path('spool/failures.jsonl');
    }

    /** @param  array<string, mixed>  $row */
    private function spool(array $row): void
    {
        $dir = dirname(self::spoolPath());
        if (! is_dir($dir)) {
            @mkdir($dir, 0o775, true);
        }
        $line = json_encode($row, JSON_UNESCAPED_SLASHES)."\n";
        $written = @file_put_contents(self::spoolPath(), $line, FILE_APPEND | LOCK_EX);
        // stderr always gets it, so the log store has it even if the volume is gone.
        file_put_contents('php://stderr', 'DRAW_FAILURE_SPOOL '.$line);
        if ($written === false) {
            Log::critical('draw.failure_spool_unwritable', $row);
        }
    }

    /** Move spooled failures into the database. Returns the number replayed. */
    public function replaySpool(): int
    {
        $path = self::spoolPath();
        if (! is_file($path) || filesize($path) === 0) {
            return 0;
        }
        $handle = fopen($path, 'c+');
        flock($handle, LOCK_EX);
        $lines = array_filter(explode("\n", stream_get_contents($handle)));
        $count = 0;
        foreach ($lines as $line) {
            $row = json_decode($line, true);
            unset($row['spool_reason']);
            $this->failures->createIfMissing($row + ['replayed_from_spool' => true]);
            $count++;
        }
        ftruncate($handle, 0);
        flock($handle, LOCK_UN);
        fclose($handle);

        return $count;
    }
}
