<?php

namespace Tests\Unit\Domain\Draw;

use App\Domain\Draw\RandomStream;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * RandomStream: the deterministic stream, rejection sampling and the shuffle.
 *
 * The statistical tests are evidence that positions within a group are uniformly distributed.
 * The seeds are fixed (SHA-256("uniformity" || i)), so the tests are
 * deterministic and never flaky; set UNIFORMITY_SEED_PREFIX and
 * UNIFORMITY_SCALE to rerun them with fresh seeds and larger samples (nightly CI).
 * Pearson's chi-square is compared with its 0.999 quantile.
 */
#[CoversClass(RandomStream::class)]
class RandomStreamTest extends TestCase
{
    private const SEED = 'a3f1c2d4e5f60718293a4b5c6d7e8f90a1b2c3d4e5f60718293a4b5c6d7e8f90';

    public function test_words_are_the_big_endian_words_of_sha256_seed_and_counter(): void
    {
        $stream = RandomStream::fromHex(self::SEED);
        $words = array_map(fn () => $stream->nextWord(), range(1, 16));
        $this->assertSame(array_merge($this->block(0), $this->block(1)), $words);
    }

    /** @return list<int> the eight 32-bit words of SHA-256(seed || counter) */
    private function block(int $counter): array
    {
        $words = unpack('N8', hash('sha256', hex2bin(self::SEED).pack('N', $counter), true));
        $this->assertIsArray($words);

        return array_values($words);
    }

    public function test_same_seed_gives_the_same_stream(): void
    {
        $stream = RandomStream::fromHex(self::SEED);
        $sameSeed = RandomStream::fromHex(self::SEED);
        $this->assertSame($stream->shuffle(range(1, 30)), $sameSeed->shuffle(range(1, 30)));
    }

    public function test_seed_must_be_32_bytes(): void
    {
        $this->expectException(InvalidArgumentException::class);
        new RandomStream('short');
    }

    public function test_uniform_rejects_n_out_of_range(): void
    {
        $this->expectException(InvalidArgumentException::class);
        RandomStream::fromHex(self::SEED)->uniform(0);
    }

    public function test_uniform_stays_in_range(): void
    {
        $stream = RandomStream::fromHex(self::SEED);
        for ($index = 0; $index < 2000; $index++) {
            $value = $stream->uniform(7);
            $this->assertGreaterThanOrEqual(0, $value);
            $this->assertLessThan(7, $value);
        }
    }

    public function test_uniform_of_one_is_always_zero(): void
    {
        $this->assertSame(0, RandomStream::fromHex(self::SEED)->uniform(1));
    }

    public function test_shuffle_keeps_every_item_and_handles_tiny_lists(): void
    {
        $stream = RandomStream::fromHex(self::SEED);
        $this->assertEqualsCanonicalizing(range(1, 50), $stream->shuffle(range(1, 50)));
        $this->assertSame([], $stream->shuffle([]));
        $this->assertSame(['x'], $stream->shuffle(['x']));
    }

    /** 7 athletes, 70,000 draws: each athlete lands in each position about 10,000 times. */
    public function test_positions_within_a_group_are_uniform(): void
    {
        $size = 7;
        $draws = 70_000 * $this->scale();
        $expected = $draws / $size;
        $counts = array_fill(0, $size, array_fill(0, $size, 0));

        for ($index = 0; $index < $draws; $index++) {
            $order = $this->stream($index)->shuffle(range(0, $size - 1));
            foreach ($order as $position => $athlete) {
                $counts[$athlete][$position]++;
            }
        }

        $chi2 = 0.0;
        foreach ($counts as $row) {
            foreach ($row as $observed) {
                $chi2 += ($observed - $expected) ** 2 / $expected;
                $this->assertEqualsWithDelta($expected, $observed, $expected * 0.05, 'a single cell is more than 5% off');
            }
        }
        // (7-1)^2 = 36 degrees of freedom; chi-square 0.999 quantile = 67.99.
        $this->assertLessThan(67.99, $chi2, "chi-square $chi2 with 36 degrees of freedom");
    }

    /** Positions can be uniform while orderings are not, so check all 24 orderings of 4. */
    public function test_all_permutations_are_equally_likely(): void
    {
        $chi2 = $this->permutationChiSquare(fn (RandomStream $randomStream, array $stream) => $randomStream->shuffle($stream));
        // 23 degrees of freedom; 0.999 quantile = 49.73.
        $this->assertLessThan(49.73, $chi2, "chi-square $chi2 with 23 degrees of freedom");
    }

    /** A uniformity test that cannot catch a known bias proves nothing. */
    public function test_the_permutation_test_catches_the_classic_broken_shuffle(): void
    {
        $broken = function (RandomStream $randomStream, array $stream) {
            $size = count($stream);
            for ($index = $size - 1; $index >= 1; $index--) {
                $pick = $randomStream->uniform($size); // wrong: should be uniform($i + 1)
                [$stream[$index], $stream[$pick]] = [$stream[$pick], $stream[$index]];
            }

            return $stream;
        };
        $this->assertGreaterThan(49.73, $this->permutationChiSquare($broken));
    }

    private function permutationChiSquare(callable $shuffle): float
    {
        $draws = 24_000 * $this->scale();
        $counts = [];
        for ($index = 0; $index < $draws; $index++) {
            $key = implode('', $shuffle($this->stream($index), [0, 1, 2, 3]));
            $counts[$key] = ($counts[$key] ?? 0) + 1;
        }
        $expected = $draws / 24;
        $chi2 = (24 - count($counts)) * $expected; // orderings never seen
        foreach ($counts as $observed) {
            $chi2 += ($observed - $expected) ** 2 / $expected;
        }

        return $chi2;
    }

    private function stream(int $index): RandomStream
    {
        $prefix = getenv('UNIFORMITY_SEED_PREFIX') ?: 'uniformity';

        return new RandomStream(hash('sha256', $prefix.$index, true));
    }

    private function scale(): int
    {
        return max(1, (int) getenv('UNIFORMITY_SCALE'));
    }
}
