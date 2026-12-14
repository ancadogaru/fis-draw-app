<?php

namespace Tests\Unit\Domain\Randomness;

use App\Domain\Randomness\BeaconRound;
use App\Domain\Randomness\Drand\DrandBeacon;
use App\Domain\Randomness\RandomnessBeacon;
use App\Domain\Randomness\RandomnessBeacons;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\CoversClass;
use Tests\TestCase;

#[CoversClass(RandomnessBeacons::class)]
class RandomnessBeaconsTest extends TestCase
{
    public function test_drand_is_the_configured_beacon_by_default(): void
    {
        $this->assertInstanceOf(DrandBeacon::class, app(RandomnessBeacon::class));
        $this->assertSame('drand', app(RandomnessBeacons::class)->configured()->name());
    }

    public function test_another_beacon_can_replace_drand_for_new_draws(): void
    {
        $other = $this->fakeBeacon('other');
        $beacons = new RandomnessBeacons(['drand' => fn () => DrandBeacon::fromConfig(), 'other' => fn () => $other], 'other');

        $this->assertSame($other, $beacons->configured());
        $this->assertTrue($beacons->has('drand')); // old drand draws can still be verified
        $this->assertInstanceOf(DrandBeacon::class, $beacons->get('drand'));
    }

    public function test_an_unknown_beacon_is_refused(): void
    {
        $this->assertFalse(app(RandomnessBeacons::class)->has('dice'));
        $this->expectException(InvalidArgumentException::class);
        (new RandomnessBeacons([], 'nope'))->configured();
    }

    private function fakeBeacon(string $name): RandomnessBeacon
    {
        return new class($name) implements RandomnessBeacon
        {
            public function __construct(private string $name) {}

            public function name(): string
            {
                return $this->name;
            }

            public function roundAfter(float $unixTime): int
            {
                return (int) $unixTime + 1;
            }

            public function roundTime(int $round): int
            {
                return $round;
            }

            public function latest(): BeaconRound
            {
                return $this->round(1);
            }

            public function round(int $round): BeaconRound
            {
                return new BeaconRound($this->name, null, $round, str_repeat('1', 64), null);
            }

            public function waitForRound(int $round, int $graceSeconds): BeaconRound
            {
                return $this->round($round);
            }

            public function verify(BeaconRound $round): bool
            {
                return true;
            }
        };
    }
}
