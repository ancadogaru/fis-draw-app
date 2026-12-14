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
        [$a, $b, $c] = [str_repeat('11', 32), str_repeat('22', 32), str_repeat('33', 32)];
        $expected = hash('sha256', 'FIS-DRAW-v2'.hex2bin($a).hex2bin($b).hex2bin($c)."\x00\x00\x00\x00\x00\x0f\x42\x40");
        $this->assertSame($expected, Seed::compute($a, $b, $c, 1_000_000));
    }

    public function test_every_input_changes_the_seed(): void
    {
        $args = [str_repeat('11', 32), str_repeat('22', 32), str_repeat('33', 32), 7];
        $base = Seed::compute(...$args);
        foreach ([0, 1, 2] as $i) {
            $changed = $args;
            $changed[$i] = str_repeat('55', 32);
            $this->assertNotSame($base, Seed::compute(...$changed), "input $i");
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
