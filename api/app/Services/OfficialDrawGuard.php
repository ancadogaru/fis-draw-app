<?php

namespace App\Services;

use App\Domain\Draw\DrawMode;
use App\Models\Draw;
use App\Repositories\DrawRepository;

/**
 * One official draw per competition: its FIS codex within the FIS season (1 July to 30 June),
 * because codices are reused from one season to the next. A race date, when one is sent,
 * narrows it further. A second draw needs the supersede flow: an admin, a reason, and both
 * stay on record.
 */
class OfficialDrawGuard
{
    public function __construct(private readonly DrawRepository $draws) {}

    /**
     * The completed official draw of the same competition in the current season, if any.
     *
     * @param  array<string, mixed>  $competition
     */
    public function existingOfficialDraw(array $competition): ?Draw
    {
        return $this->draws->officialDrawFor($competition, now());
    }

    /** @param  array<string, mixed>  $competition */
    public function assertNoOfficialDraw(DrawMode $mode, ?array $competition, ?string $supersedesDrawId): void
    {
        if ($mode !== DrawMode::Official || empty($competition['codex'])) {
            return;
        }
        $existing = $this->existingOfficialDraw($competition)?->id;

        if ($existing && $existing !== $supersedesDrawId) {
            throw new DrawConflict("An official draw ($existing) already exists for this competition. A redraw goes through POST /draws/$existing/supersede.");
        }
    }
}
