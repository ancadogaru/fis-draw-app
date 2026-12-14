<?php

namespace App\Domain\Randomness;

use App\Domain\Draw\Seed;
use InvalidArgumentException;

/**
 * Rolls of an ordinary six-sided die in public, typed in the order rolled (each 1 to 6):
 * the outside randomness of an offline draw, and of
 * an online draw when the randomness beacon is unreachable. Recorded as round 0 of
 * the "dice" source, so the seed is computed exactly as for a beacon round.
 */
final class Dice
{
    public const SOURCE = 'dice';

    public const ROUND = 0;

    /** An ordinary die: faces 1 to FACES. */
    public const FACES = 6;

    /** 15 rolls of a six-sided die: 6^15, about 39 bits, more than anyone can steer or guess. */
    public const ROLLS = 15;

    public function __construct(public readonly string $digits)
    {
        if (! self::isValid($digits)) {
            throw new InvalidArgumentException('Dice must be exactly '.self::ROLLS.' rolls, each 1 to '.self::FACES.'.');
        }
    }

    public static function isValid(string $digits): bool
    {
        return (bool) preg_match(self::pattern(), $digits);
    }

    /** The validation rule for dice typed in a form. */
    public static function rule(): string
    {
        return 'regex:'.self::pattern();
    }

    private static function pattern(): string
    {
        return '/^[1-'.self::FACES.']{'.self::ROLLS.'}$/';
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
