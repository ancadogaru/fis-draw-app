<?php

namespace App\Services;

use App\Domain\Audit\AuditAction;
use App\Domain\Audit\AuditSubject;
use App\Domain\Draw\AcknowledgedVia;
use App\Domain\Draw\DrawStatus;
use App\Models\Draw;
use App\Models\User;
use App\Repositories\Database;
use App\Repositories\DrawRepository;
use App\Services\Audit\AuditLogger;
use Illuminate\Auth\Access\AuthorizationException;

/**
 * An online draw is stored before the response is sent, so a lost response
 * cannot lose a draw. It stays private (acknowledged = false) until the TD
 * confirms on their screen that they received it. If the connection is lost
 * before that, the TD runs the offline backup, and importing it supersedes the
 * unconfirmed online draw (see OfflineImportService). Nobody outside the venue
 * is involved. Who confirmed and when is in the audit trail.
 */
class DrawAcknowledger
{
    public function __construct(
        private readonly AuditLogger $audit,
        private readonly DrawRepository $draws,
        private readonly Database $database,
    ) {}

    /** Confirm a draw. Repeating it is harmless and returns the draw. */
    public function acknowledge(Draw $draw, User $user): Draw
    {
        if ($draw->created_by !== $user->id && ! $user->isAdmin()) {
            throw new AuthorizationException('Only the official who made the draw, or an admin, can confirm it.');
        }

        $this->database->transaction(function () use ($draw, $user) {
            // Locks the same row an offline import locks to supersede it, so only one of them wins.
            $locked = $this->draws->findForUpdate($draw->id);
            if ($locked->acknowledged) {
                return;
            }
            if ($locked->status !== DrawStatus::Completed) {
                $supersedingId = $this->draws->supersededBy($locked->id);
                throw new DrawConflict('This draw was superseded'.($supersedingId ? " by $supersedingId" : '').' and can no longer be confirmed.');
            }
            $this->draws->markAcknowledged($locked->id);
            $this->recordAcknowledgement($locked->id, $user, AcknowledgedVia::Screen);
        });

        return $this->draws->find($draw->id);
    }

    /** Audit an acknowledgement given at creation (offline import, manual entry). Call inside the draw's transaction. */
    public function recordAtCreation(Draw $draw, User $user, AcknowledgedVia $how): void
    {
        $this->recordAcknowledgement($draw->id, $user, $how);
    }

    private function recordAcknowledgement(string $drawId, User $user, AcknowledgedVia $how): void
    {
        $this->audit->record(AuditAction::DrawAcknowledged, $user, AuditSubject::Draw, $drawId, ['how' => $how->value]);
    }
}
