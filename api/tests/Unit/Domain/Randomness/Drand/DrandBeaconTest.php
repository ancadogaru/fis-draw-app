<?php

namespace Tests\Unit\Domain\Randomness\Drand;

use App\Domain\Randomness\BeaconRound;
use App\Domain\Randomness\BeaconUnavailable;
use App\Domain\Randomness\Drand\DrandBeacon;
use Illuminate\Http\Client\Factory;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\CoversClass;
use Tests\TestCase;
use UnexpectedValueException;

#[CoversClass(DrandBeacon::class)]
class DrandBeaconTest extends TestCase
{
    /** @param  list<string>  $relays */
    private function client(array $relays = ['https://drand.test']): DrandBeacon
    {
        return new DrandBeacon(app(Factory::class), $relays, 'chain', 1692803367, 3);
    }

    public function test_round_after_and_round_time_follow_quicknet_timing(): void
    {
        $beacon = $this->client();
        $this->assertSame(2, $beacon->roundAfter(1692803367));
        $this->assertSame(2, $beacon->roundAfter(1692803369.9));
        $this->assertSame(3, $beacon->roundAfter(1692803370));
        $this->assertSame(1692803367, $beacon->roundTime(1));
        $this->assertGreaterThan(1692803370, $beacon->roundTime($beacon->roundAfter(1692803370)));
    }

    public function test_fetches_a_round_from_the_relay(): void
    {
        $this->fakeDrand();
        $this->assertSame(1234, $this->client()->round(1234)->round);
        $this->assertSame(1000000, $this->client()->latest()->round);
        Http::assertSent(fn ($request) => str_contains($request->url(), '/chain/public/1234'));
    }

    public function test_refuses_a_relay_that_answers_another_round(): void
    {
        Http::fake(['drand.test/*' => function () {
            $sig = hash('sha512', 'x').hash('sha256', 'y');

            return Http::response(['round' => 7, 'signature' => $sig, 'randomness' => hash('sha256', hex2bin($sig))]);
        }]);
        $this->expectException(BeaconUnavailable::class);
        $this->client()->round(8);
    }

    public function test_falls_back_to_the_next_relay(): void
    {
        $this->fakeDrand();
        Http::fake(['broken.test/*' => Http::response('down', 500)]);
        $this->assertSame(5, $this->client(['https://broken.test', 'https://drand.test'])->round(5)->round);
    }

    public function test_throws_when_every_relay_fails(): void
    {
        $this->fakeDrand();
        $this->drandDown = true;
        $this->expectException(BeaconUnavailable::class);
        $this->client()->round(5);
    }

    public function test_waits_for_a_round_until_it_is_published(): void
    {
        $calls = 0;
        $client = $this->client();
        $next = $client->roundAfter(microtime(true)); // published within 3 s
        Http::fake(['drand.test/*' => function () use (&$calls, $next) {
            $calls++;
            if ($calls <= 3) {
                return Http::response('not yet', 425); // the round is not published yet
            }
            $signature = str_repeat('ab', 48);

            return Http::response(['round' => $next, 'randomness' => hash('sha256', hex2bin($signature)), 'signature' => $signature]);
        }]);
        $this->assertSame($next, $client->waitForRound($next, 5)->round);
        $this->assertGreaterThan(3, $calls);
    }

    /** @return array<string, mixed> */
    private function payload(int $round = 42): array
    {
        $signature = hash('sha512', "sig-$round").hash('sha256', "pad-$round");

        return ['round' => $round, 'signature' => strtoupper($signature), 'randomness' => hash('sha256', hex2bin($signature))];
    }

    public function test_parse_accepts_a_well_formed_round_and_lowercases_hex(): void
    {
        $request = DrandBeacon::parse($this->payload(), 'chain');
        $this->assertSame(['drand', 'chain', 42], [$request->source, $request->chain, $request->round]);
        $this->assertSame(strtolower($this->payload()['signature']), $request->proof);
    }

    public function test_parse_refuses_randomness_that_is_not_the_hash_of_the_signature(): void
    {
        $payload = $this->payload();
        $payload['randomness'] = str_repeat('0', 64);
        $this->expectException(UnexpectedValueException::class);
        DrandBeacon::parse($payload, 'chain');
    }

    public function test_parse_refuses_a_malformed_response(): void
    {
        $this->expectException(UnexpectedValueException::class);
        DrandBeacon::parse(['round' => 0, 'randomness' => 'xyz', 'signature' => ''], 'chain');
    }

    public function test_verify_checks_a_stored_round_without_the_network(): void
    {
        $good = DrandBeacon::parse($this->payload(), 'chain');
        $this->assertSame('drand', $this->client()->name());
        $this->assertTrue($this->client()->verify($good));
        $this->assertFalse($this->client()->verify(new BeaconRound('drand', 'chain', 42, str_repeat('0', 64), $good->proof)));
        $this->assertFalse($this->client()->verify(new BeaconRound('drand', 'chain', 42, $good->randomness, null)));
    }
}
