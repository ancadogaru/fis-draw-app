<?php

namespace Tests\Unit\Domain\Randomness;

use App\Domain\Draw\Seed;
use App\Domain\Randomness\Dice;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(Dice::class)]
class DiceTest extends TestCase
{
    private const ROLLS = '316254162534126';

    public function test_exactly_fifteen_rolls_of_one_to_six(): void
    {
        $this->assertTrue(Dice::isValid(self::ROLLS));
        $this->assertFalse(Dice::isValid(substr(self::ROLLS, 1)), 'one roll short');
        $this->assertFalse(Dice::isValid(self::ROLLS.'1'), 'one roll too many');
        $this->assertFalse(Dice::isValid('016254162534126'), 'a die has no 0');
        $this->assertFalse(Dice::isValid('716254162534126'), 'a six-sided die has no 7');
        $this->assertFalse(Dice::isValid('3162541x2534126'));
    }

    public function test_invalid_dice_are_refused(): void
    {
        $this->expectException(InvalidArgumentException::class);
        new Dice('123');
    }

    public function test_dice_are_round_zero_of_the_dice_source(): void
    {
        $round = (new Dice(self::ROLLS))->round();

        $this->assertSame(Dice::SOURCE, $round->source);
        $this->assertSame(Dice::ROUND, $round->round);
        $this->assertSame(Seed::diceRandomness(self::ROLLS), $round->randomness);
        $this->assertNull($round->proof);
    }

    public function test_the_rule_matches_is_valid(): void
    {
        $this->assertSame('regex:/^[1-'.Dice::FACES.']{'.Dice::ROLLS.'}$/', Dice::rule());
    }
}
