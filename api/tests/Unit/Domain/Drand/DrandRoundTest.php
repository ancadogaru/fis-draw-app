<?php

namespace Tests\Unit\Domain\Drand;

use App\Domain\Drand\DrandRound;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use UnexpectedValueException;

#[CoversClass(DrandRound::class)]
class DrandRoundTest extends TestCase
{
    private function payload(int $round = 42): array
    {
        $signature = hash('sha512', "sig-$round").hash('sha256', "pad-$round");

        return ['round' => $round, 'signature' => strtoupper($signature), 'randomness' => hash('sha256', hex2bin($signature))];
    }

    public function test_accepts_a_well_formed_round_and_lowercases_hex(): void
    {
        $r = DrandRound::fromArray($this->payload(), 'chain');
        $this->assertSame(42, $r->round);
        $this->assertSame(strtolower($this->payload()['signature']), $r->signature);
        $this->assertSame('chain', $r->chainHash);
    }

    public function test_refuses_randomness_that_is_not_the_hash_of_the_signature(): void
    {
        $p = $this->payload();
        $p['randomness'] = str_repeat('0', 64);
        $this->expectException(UnexpectedValueException::class);
        DrandRound::fromArray($p, 'chain');
    }

    public function test_refuses_a_malformed_response(): void
    {
        $this->expectException(UnexpectedValueException::class);
        DrandRound::fromArray(['round' => 0, 'randomness' => 'xyz', 'signature' => ''], 'chain');
    }
}
