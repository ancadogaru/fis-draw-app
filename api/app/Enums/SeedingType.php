<?php

namespace App\Enums;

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
    case FisPoints = 'fis_points';
    case WcPoints = 'wc_points';
    case WcslPoints = 'wcsl_points';
    case Rank = 'rank';

    /** @return list<string> */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }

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
    public function defaultOrder(): string
    {
        return match ($this) {
            self::WcPoints, self::WcslPoints => 'desc',
            self::FisPoints, self::Rank => 'asc',
        };
    }

    /** Ranks are whole numbers; points have two decimals. */
    public function isInteger(): bool
    {
        return $this === self::Rank;
    }
}
