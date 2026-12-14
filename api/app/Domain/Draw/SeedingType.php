<?php

namespace App\Domain\Draw;

use App\Domain\Concerns\HasValues;

/**
 * The kinds of seeding values an athlete can have. Adding a ranking (for example
 * Continental Cup points) is one new case here: validation, the rule sets, the
 * athlete_seedings table and the draw all read their list from this enum.
 *
 * The draw's canonical start list carries only the seeding values that are
 * present, so a new case does not change the hash of any existing start list.
 */
enum SeedingType: string
{
    use HasValues;

    case FisPoints = 'fis_points';
    case WcPoints = 'wc_points';
    case WcslPoints = 'wcsl_points';
    case Rank = 'rank';

    public function label(): string
    {
        return match ($this) {
            self::FisPoints => 'FIS points',
            self::WcPoints => 'World Cup points',
            self::WcslPoints => 'World Cup Starting List points',
            self::Rank => 'Rank',
        };
    }

    /** Which end is better: FIS points and ranks are better when lower, cup points when higher. */
    public function defaultOrder(): SortOrder
    {
        return match ($this) {
            self::WcPoints, self::WcslPoints => SortOrder::Desc,
            self::FisPoints, self::Rank => SortOrder::Asc,
        };
    }

    /** Ranks are whole numbers; points have two decimals. */
    public function isInteger(): bool
    {
        return $this === self::Rank;
    }
}
