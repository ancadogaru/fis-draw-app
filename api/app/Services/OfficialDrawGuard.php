<?php

namespace App\Services;

use App\Models\Draw;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;

/**
 * One official draw per competition: its FIS codex within the FIS season (1 July to 30 June),
 * because codices are reused from one season to the next. A race date, when one is sent,
 * narrows it further. A second draw needs the supersede flow: an admin, a reason, and both
 * stay on record.
 */
class OfficialDrawGuard
{
    /** Completed official draws of the same competition in the season of $at. */
    public static function sameCompetition(array $competition, ?CarbonInterface $at = null): Builder
    {
        $at ??= now();
        $start = $at->copy()->month >= 7 ? $at->copy()->setDate($at->year, 7, 1)->startOfDay() : $at->copy()->setDate($at->year - 1, 7, 1)->startOfDay();

        return Draw::where('mode', 'official')->where('status', 'completed')
            ->where('competition->codex', $competition['codex'])
            ->where('created_at', '>=', $start)->where('created_at', '<', $start->copy()->addYear())
            ->when(isset($competition['date']), fn ($q) => $q->where('competition->date', $competition['date']));
    }

    public function assertNoOfficialDraw(string $mode, ?array $competition, ?string $supersedesDrawId): void
    {
        if ($mode !== 'official' || empty($competition['codex'])) {
            return;
        }
        $existing = self::sameCompetition($competition)->value('id');

        if ($existing && $existing !== $supersedesDrawId) {
            throw new DrawConflict("An official draw ($existing) already exists for this competition. A redraw goes through POST /draws/$existing/supersede.");
        }
    }
}
