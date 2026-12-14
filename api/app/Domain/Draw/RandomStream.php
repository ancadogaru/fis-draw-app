<?php

namespace App\Domain\Draw;

use InvalidArgumentException;

/**
 * Deterministic random stream (algorithm fisher-yates-sha256-v1).
 *
 * Block k = SHA-256(seed || uint32_be(k)), k = 0, 1, 2, ... Each block yields
 * eight unsigned 32-bit big-endian words, consumed in order. 32-bit words keep
 * the arithmetic exact in PHP, JavaScript and Python alike.
 */
final class RandomStream
{
    /** A SHA-256 digest. */
    public const SEED_BYTES = 32;

    private int $counter = 0;

    /** @var list<int> */
    private array $words = [];

    public function __construct(private readonly string $seed)
    {
        if (strlen($seed) !== self::SEED_BYTES) {
            throw new InvalidArgumentException('Seed must be '.self::SEED_BYTES.' raw bytes.');
        }
    }

    public static function fromHex(string $seedHex): self
    {
        return new self(hex2bin($seedHex));
    }

    public function nextWord(): int
    {
        if ($this->words === []) {
            $block = hash('sha256', $this->seed.pack('N', $this->counter), true);
            $this->counter++;
            $this->words = array_values(unpack('N8', $block));
        }

        return array_shift($this->words);
    }

    /** Uniform integer in [0, n) by rejection sampling: no modulo bias. */
    public function uniform(int $bound): int
    {
        if ($bound < 1 || $bound > 0xFFFFFFFF) {
            throw new InvalidArgumentException('n out of range.');
        }
        $limit = intdiv(0x100000000, $bound) * $bound;
        do {
            $word = $this->nextWord();
        } while ($word >= $limit);

        return $word % $bound;
    }

    /**
     * Fisher-Yates: for i from n-1 down to 1, swap a[i] with a[uniform(i+1)].
     *
     * @template T
     *
     * @param  list<T>  $items
     * @return list<T>
     */
    public function shuffle(array $items): array
    {
        for ($index = count($items) - 1; $index >= 1; $index--) {
            $swapWith = $this->uniform($index + 1);
            [$items[$index], $items[$swapWith]] = [$items[$swapWith], $items[$index]];
        }

        return $items;
    }
}
