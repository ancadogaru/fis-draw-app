<?php

namespace Tests\Unit\Domain\Draw;

use App\Domain\Draw\Seed;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(Seed::class)]
class SeedTest extends TestCase
{
    public function test_seed_is_sha256_of_the_documented_concatenation(): void
    {
        [$first, $second, $third] = [str_repeat('11', 32), str_repeat('22', 32), str_repeat('33', 32)];
        $expected = hash('sha256', 'FIS-DRAW-v2'.hex2bin($first).hex2bin($second).hex2bin($third)."\x00\x00\x00\x00\x00\x0f\x42\x40");
        $this->assertSame($expected, Seed::compute($first, $second, $third, 1_000_000));
    }

    public function test_every_input_changes_the_seed(): void
    {
        $args = [str_repeat('11', 32), str_repeat('22', 32), str_repeat('33', 32), 7];
        $base = Seed::compute(...$args);
        foreach ([0, 1, 2] as $index) {
            $changed = $args;
            $changed[$index] = str_repeat('55', 32);
            $this->assertNotSame($base, Seed::compute(...$changed), "input $index");
        }
        $args[3] = 8;
        $this->assertNotSame($base, Seed::compute(...$args));
    }

    public function test_dice_randomness_hashes_the_digits_as_typed(): void
    {
        $this->assertSame(hash('sha256', 'DICE:3141'), Seed::diceRandomness('3141'));
        $this->assertNotSame(Seed::diceRandomness('3141'), Seed::diceRandomness('03141'));
    }
}
