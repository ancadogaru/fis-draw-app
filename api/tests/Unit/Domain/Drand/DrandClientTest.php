<?php

namespace Tests\Unit\Domain\Drand;

use App\Domain\Drand\DrandClient;
use App\Domain\Drand\DrandUnavailable;
use Illuminate\Http\Client\Factory;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\CoversClass;
use Tests\TestCase;

#[CoversClass(DrandClient::class)]
class DrandClientTest extends TestCase
{
    private function client(array $relays = ['https://drand.test']): DrandClient
    {
        return new DrandClient(app(Factory::class), $relays, 'chain', 1692803367, 3);
    }

    public function test_round_after_and_round_time_follow_quicknet_timing(): void
    {
        $c = $this->client();
        $this->assertSame(2, $c->roundAfter(1692803367));
        $this->assertSame(2, $c->roundAfter(1692803369.9));
        $this->assertSame(3, $c->roundAfter(1692803370));
        $this->assertSame(1692803367, $c->roundTime(1));
        $this->assertGreaterThan(1692803370, $c->roundTime($c->roundAfter(1692803370)));
    }

    public function test_fetches_a_round_from_the_relay(): void
    {
        $this->fakeDrand();
        $this->assertSame(1234, $this->client()->round(1234)->round);
        $this->assertSame(1000000, $this->client()->latest()->round);
        Http::assertSent(fn ($r) => str_contains($r->url(), '/chain/public/1234'));
    }

    public function test_refuses_a_relay_that_answers_another_round(): void
    {
        Http::fake(['drand.test/*' => function () {
            $sig = hash('sha512', 'x').hash('sha256', 'y');

            return Http::response(['round' => 7, 'signature' => $sig, 'randomness' => hash('sha256', hex2bin($sig))]);
        }]);
        $this->expectException(DrandUnavailable::class);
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
        $this->expectException(DrandUnavailable::class);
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
}
