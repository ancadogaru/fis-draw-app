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
    public function test_exactly_ten_digits(): void
    {
        $this->assertTrue(Dice::isValid('0123456789'));
        $this->assertFalse(Dice::isValid('012345678'));
        $this->assertFalse(Dice::isValid('01234567890'));
        $this->assertFalse(Dice::isValid('01234x6789'));
    }

    public function test_invalid_dice_are_refused(): void
    {
        $this->expectException(InvalidArgumentException::class);
        new Dice('123');
    }

    public function test_dice_are_round_zero_of_the_dice_source(): void
    {
        $round = (new Dice('3141592653'))->round();

        $this->assertSame(Dice::SOURCE, $round->source);
        $this->assertSame(Dice::ROUND, $round->round);
        $this->assertSame(Seed::diceRandomness('3141592653'), $round->randomness);
        $this->assertNull($round->proof);
    }

    public function test_the_rule_matches_is_valid(): void
    {
        $this->assertSame('regex:/^[0-9]{'.Dice::DIGITS.'}$/', Dice::rule());
    }
}
