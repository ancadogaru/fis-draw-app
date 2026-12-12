<?php

namespace App\Services;

use App\Models\Draw;

/**
 * One official draw per competition (identified by its FIS codex and date).
 * A second one needs the supersede flow: an admin, a reason, and both stay on record.
 */
class OfficialDrawGuard
{
    public function assertNoOfficialDraw(string $mode, ?array $competition, ?string $supersedesDrawId): void
    {
        if ($mode !== 'official' || empty($competition['codex'])) {
            return;
        }
        $existing = Draw::where('mode', 'official')->where('status', 'completed')
            ->where('competition->codex', $competition['codex'])
            ->when(isset($competition['date']), fn ($q) => $q->where('competition->date', $competition['date']))
            ->value('id');

        if ($existing && $existing !== $supersedesDrawId) {
            throw new DrawConflict("An official draw ($existing) already exists for this competition. A redraw goes through POST /draws/$existing/supersede.");
        }
    }
}
