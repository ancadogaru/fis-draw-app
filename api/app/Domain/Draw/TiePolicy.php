<?php

namespace App\Domain\Draw;

use App\Domain\Concerns\HasValues;

/** What happens when athletes tie on the seeding value. See docs/ALGORITHM.md. */
enum TiePolicy: string
{
    use HasValues;

    case Fis = 'fis';
    case ExtendGroup = 'extend_group';
    case DrawTie = 'draw_tie';
    case Reject = 'reject';

    /** Whether a block of exactly tied athletes is shuffled with the draw's random stream. */
    public function shufflesTies(): bool
    {
        return $this === self::Fis || $this === self::DrawTie;
    }
}
