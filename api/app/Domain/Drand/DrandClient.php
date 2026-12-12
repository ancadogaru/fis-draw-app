<?php

namespace App\Domain\Drand;

use Illuminate\Http\Client\Factory as Http;
use Throwable;

/**
 * Fetches rounds from the drand quicknet beacon (League of Entropy).
 * Tries each configured relay in turn, retrying up to 3 times over about 10 seconds.
 * Checks that randomness = SHA-256(signature), as drand defines it.
 */
final class DrandClient
{
    public function __construct(
        private readonly Http $http,
        /** @var list<string> */
        private readonly array $relays,
        private readonly string $chainHash,
        private readonly int $genesis,
        private readonly int $period,
    ) {}

    public static function fromConfig(): self
    {
        $c = config('draw.drand');

        return new self(app(Http::class), $c['relays'], $c['chain_hash'], $c['genesis_time'], $c['period']);
    }

    public function chainHash(): string
    {
        return $this->chainHash;
    }

    /** First round published strictly after the given Unix time (in seconds, may be fractional). */
    public function roundAfter(float $unixTime): int
    {
        return (int) floor(($unixTime - $this->genesis) / $this->period) + 2;
    }

    public function roundTime(int $round): int
    {
        return $this->genesis + ($round - 1) * $this->period;
    }

    public function latest(): DrandRound
    {
        return $this->fetch('latest');
    }

    public function round(int $round): DrandRound
    {
        return $this->fetch((string) $round);
    }

    /**
     * The given round, waiting until it is published (roundTime) plus $graceSeconds.
     * Used for "the first round after the request": nobody can know it at the request.
     */
    public function waitForRound(int $round, int $graceSeconds): DrandRound
    {
        $deadline = $this->roundTime($round) + $graceSeconds;
        while (true) {
            try {
                return $this->round($round);
            } catch (DrandUnavailable $e) {
                if (time() >= $deadline) {
                    throw $e;
                }
                usleep(500_000);
            }
        }
    }

    private function fetch(string $which): DrandRound
    {
        $errors = [];
        for ($attempt = 0; $attempt < 3; $attempt++) {
            foreach ($this->relays as $relay) {
                try {
                    $res = $this->http->timeout(3)->acceptJson()
                        ->get(rtrim($relay, '/')."/{$this->chainHash}/public/{$which}");
                    if (! $res->successful()) {
                        $errors[] = "$relay: HTTP {$res->status()}";

                        continue;
                    }

                    $round = DrandRound::fromArray($res->json(), $this->chainHash);
                    if ($which !== 'latest' && $round->round !== (int) $which) {
                        $errors[] = "$relay: answered round {$round->round}, asked for $which";

                        continue;
                    }

                    return $round;
                } catch (Throwable $e) {
                    $errors[] = "$relay: ".$e->getMessage();
                }
            }
            if ($attempt < 2) {
                usleep(500_000);
            }
        }

        throw new DrandUnavailable('drand unreachable: '.implode('; ', array_slice($errors, -3)));
    }
}
