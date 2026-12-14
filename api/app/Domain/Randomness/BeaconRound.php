<?php

namespace App\Domain\Randomness;

/** One published round of a randomness beacon, with what is needed to check it later. */
final class BeaconRound
{
    public function __construct(
        public readonly string $source,     // the beacon's name(), e.g. "drand"
        public readonly ?string $chain,     // which chain or network of that beacon
        public readonly int $round,
        public readonly string $randomness, // 64 hex characters, mixed into the seed
        public readonly ?string $proof,     // the beacon's own evidence (drand: the BLS signature)
    ) {}
}
