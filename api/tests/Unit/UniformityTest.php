<?php

namespace Tests\Unit;

use App\Domain\Draw\RandomStream;
use PHPUnit\Framework\TestCase;

/**
 * Statistical evidence that positions within a group are uniformly distributed.
 *
 * The seeds are fixed (SHA-256("uniformity" || i)), so the tests are
 * deterministic and never flaky; set UNIFORMITY_SEED_PREFIX and
 * UNIFORMITY_SCALE to rerun them with fresh seeds and larger samples (nightly CI).
 * Pearson's chi-square is compared with its 0.999 quantile.
 */
class UniformityTest extends TestCase
{
    /** 7 athletes, 70,000 draws: each athlete lands in each position about 10,000 times. */
    public function test_positions_within_a_group_are_uniform(): void
    {
        $n = 7;
        $draws = 70_000 * $this->scale();
        $expected = $draws / $n;
        $counts = array_fill(0, $n, array_fill(0, $n, 0));

        for ($i = 0; $i < $draws; $i++) {
            $order = $this->stream($i)->shuffle(range(0, $n - 1));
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
        $chi2 = $this->permutationChiSquare(fn (RandomStream $s, array $a) => $s->shuffle($a));
        // 23 degrees of freedom; 0.999 quantile = 49.73.
        $this->assertLessThan(49.73, $chi2, "chi-square $chi2 with 23 degrees of freedom");
    }

    /** A uniformity test that cannot catch a known bias proves nothing. */
    public function test_the_permutation_test_catches_the_classic_broken_shuffle(): void
    {
        $broken = function (RandomStream $s, array $a) {
            $n = count($a);
            for ($i = $n - 1; $i >= 1; $i--) {
                $j = $s->uniform($n); // wrong: should be uniform($i + 1)
                [$a[$i], $a[$j]] = [$a[$j], $a[$i]];
            }

            return $a;
        };
        $this->assertGreaterThan(49.73, $this->permutationChiSquare($broken));
    }

    private function permutationChiSquare(callable $shuffle): float
    {
        $draws = 24_000 * $this->scale();
        $counts = [];
        for ($i = 0; $i < $draws; $i++) {
            $key = implode('', $shuffle($this->stream($i), [0, 1, 2, 3]));
            $counts[$key] = ($counts[$key] ?? 0) + 1;
        }
        $expected = $draws / 24;
        $chi2 = (24 - count($counts)) * $expected; // orderings never seen
        foreach ($counts as $observed) {
            $chi2 += ($observed - $expected) ** 2 / $expected;
        }

        return $chi2;
    }

    private function stream(int $i): RandomStream
    {
        $prefix = getenv('UNIFORMITY_SEED_PREFIX') ?: 'uniformity';

        return new RandomStream(hash('sha256', $prefix.$i, true));
    }

    private function scale(): int
    {
        return max(1, (int) getenv('UNIFORMITY_SCALE'));
    }
}
