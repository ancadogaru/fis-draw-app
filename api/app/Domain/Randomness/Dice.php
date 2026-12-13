<?php

namespace App\Domain\Randomness;

use App\Domain\Draw\Seed;
use InvalidArgumentException;

/**
 * Ten dice digits rolled in public: the outside randomness of an offline draw, and of
 * an online draw when the randomness beacon is unreachable. Recorded as round 0 of
 * the "dice" source, so the seed is computed exactly as for a beacon round.
 */
final class Dice
{
    public const SOURCE = 'dice';

    public const ROUND = 0;

    public const DIGITS = 10;

    public function __construct(public readonly string $digits)
    {
        if (! self::isValid($digits)) {
            throw new InvalidArgumentException('Dice must be exactly '.self::DIGITS.' digits.');
        }
    }

    public static function isValid(string $digits): bool
    {
        return (bool) preg_match('/^[0-9]{'.self::DIGITS.'}$/', $digits);
    }

    /** The validation rule for dice typed in a form. */
    public static function rule(): string
    {
        return 'regex:/^[0-9]{'.self::DIGITS.'}$/';
    }

    public function randomness(): string
    {
        return Seed::diceRandomness($this->digits);
    }

    /** The dice as a round, so a draw takes them the same way it takes a beacon round. */
    public function round(): BeaconRound
    {
        return new BeaconRound(self::SOURCE, null, self::ROUND, $this->randomness(), null);
    }
}
