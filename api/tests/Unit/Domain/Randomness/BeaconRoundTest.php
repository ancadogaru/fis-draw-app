<?php

namespace Tests\Unit\Domain\Randomness;

use App\Domain\Randomness\BeaconRound;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(BeaconRound::class)]
class BeaconRoundTest extends TestCase
{
    public function test_holds_the_round_and_its_evidence(): void
    {
        $r = new BeaconRound('drand', 'chain', 7, str_repeat('a', 64), 'ff');
        $this->assertSame(['drand', 'chain', 7, str_repeat('a', 64), 'ff'], [$r->source, $r->chain, $r->round, $r->randomness, $r->proof]);
    }
}
