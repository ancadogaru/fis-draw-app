<?php

namespace App\Services;

use App\Models\Draw;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;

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
    public function __construct(private readonly AuditLogger $audit) {}

    /** Confirm a draw. Repeating it is harmless and returns the draw. */
    public function acknowledge(Draw $draw, User $user): Draw
    {
        if ($draw->created_by !== $user->id && ! $user->isAdmin()) {
            throw new AuthorizationException('Only the official who made the draw, or an admin, can confirm it.');
        }

        DB::transaction(function () use ($draw, $user) {
            // Locks the same row an offline import locks to supersede it, so only one of them wins.
            $locked = Draw::lockForUpdate()->findOrFail($draw->id);
            if ($locked->acknowledged) {
                return;
            }
            if ($locked->status !== 'completed') {
                $by = Draw::where('supersedes_draw_id', $locked->id)->value('id');
                throw new DrawConflict('This draw was superseded'.($by ? " by $by" : '').' and can no longer be confirmed.');
            }
            $locked->acknowledged = true;
            $locked->save();
            $this->audit->record('draw.acknowledged', $user, 'draw', $locked->id, ['how' => 'screen']);
        });

        return Draw::with('results', 'creator')->findOrFail($draw->id);
    }

    /** Audit an acknowledgement given at creation (offline import, manual entry). Call inside the draw's transaction. */
    public function recordAtCreation(Draw $draw, User $user, string $how): void
    {
        $this->audit->record('draw.acknowledged', $user, 'draw', $draw->id, ['how' => $how]);
    }
}
