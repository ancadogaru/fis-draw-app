<?php

namespace App\Services\Audit;

use App\Domain\Audit\AuditAction;
use App\Domain\Audit\AuditSubject;
use App\Domain\Draw\CanonicalJson;
use App\Models\AuditEvent;
use App\Models\User;
use App\Repositories\AuditEventRepository;
use App\Repositories\Database;

/**
 * Appends to the hash-chained audit trail. Call it inside the same transaction as
 * the action it records, so the action and its audit event commit or fail together.
 */
class AuditLogger
{
    public const GENESIS = '0000000000000000000000000000000000000000000000000000000000000000';

    public function __construct(
        private readonly AuditEventRepository $events,
        private readonly Database $database,
    ) {}

    /** @param  array<string, mixed>  $details */
    public function record(AuditAction $action, ?User $actor, ?AuditSubject $subjectType = null, ?string $subjectId = null, array $details = [], ?string $actorLabel = null): AuditEvent
    {
        return $this->database->transaction(function () use ($action, $actor, $subjectType, $subjectId, $details, $actorLabel) {
            // Lock the chain head so two writers cannot both chain onto it.
            $prev = $this->events->headForUpdate() ?? self::GENESIS;

            $row = [
                'occurred_at' => now()->format('Y-m-d H:i:s.u'),
                'actor_id' => $actor?->id,
                'actor_label' => $actorLabel ?? $actor?->email,
                'action' => $action->value,
                'subject_type' => $subjectType?->value,
                'subject_id' => $subjectId,
                'details' => $details === [] ? null : $details,
                'request_id' => request()->attributes->get('request_id'),
            ];
            $row['prev_hash'] = $prev;
            $row['row_hash'] = self::hashRow($prev, $row);

            return $this->events->append($row);
        });
    }

    /** @param  array<string, mixed>  $row */
    public static function hashRow(string $prevHash, array $row): string
    {
        $payload = [
            'occurred_at' => (string) $row['occurred_at'],
            'actor_id' => $row['actor_id'] === null ? null : (int) $row['actor_id'],
            'actor_label' => $row['actor_label'],
            'action' => $row['action'],
            'subject_type' => $row['subject_type'],
            'subject_id' => $row['subject_id'],
            'details' => self::normalize($row['details']),
            'request_id' => $row['request_id'],
        ];

        return hash('sha256', $prevHash.CanonicalJson::encode($payload));
    }

    /** Floats become strings so the canonical form is stable across reads. */
    private static function normalize(mixed $value): mixed
    {
        if (is_array($value)) {
            return array_map(self::normalize(...), $value);
        }

        return is_float($value) ? (string) $value : $value;
    }

    /**
     * Walk the chain. Returns null when intact, or the id of the first broken row.
     */
    public function verify(): ?int
    {
        $prev = self::GENESIS;
        foreach ($this->events->cursor() as $row) {
            $data = (array) $row;
            $data['details'] = $row->details === null ? null : json_decode($row->details, true);
            $data['occurred_at'] = (new \DateTimeImmutable($row->occurred_at))->format('Y-m-d H:i:s.u');
            if ($row->prev_hash !== $prev || self::hashRow($prev, $data) !== $row->row_hash) {
                return (int) $row->id;
            }
            $prev = $row->row_hash;
        }

        return null;
    }

    public function head(): ?string
    {
        return $this->events->head();
    }
}
