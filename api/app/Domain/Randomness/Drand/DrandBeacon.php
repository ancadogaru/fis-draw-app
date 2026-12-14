<?php

namespace App\Domain\Randomness\Drand;

use App\Domain\Randomness\BeaconRound;
use App\Domain\Randomness\BeaconUnavailable;
use App\Domain\Randomness\RandomnessBeacon;
use Illuminate\Http\Client\Factory as Http;
use Throwable;
use UnexpectedValueException;

/**
 * The drand quicknet beacon (League of Entropy, https://drand.love), behind RandomnessBeacon.
 * Tries each configured relay in turn, retrying up to 3 times over about 10 seconds.
 * Checks that randomness = SHA-256(signature), as drand defines it.
 */
final class DrandBeacon implements RandomnessBeacon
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
        $config = config('draw.drand');

        return new self(app(Http::class), $config['relays'], $config['chain_hash'], $config['genesis_time'], $config['period']);
    }

    public function name(): string
    {
        return 'drand';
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

    public function latest(): BeaconRound
    {
        return $this->fetch('latest');
    }

    public function round(int $round): BeaconRound
    {
        return $this->fetch((string) $round);
    }

    /**
     * The given round, waiting until it is published (roundTime) plus $graceSeconds.
     * Used for "the first round after the request": nobody can know it at the request.
     */
    public function waitForRound(int $round, int $graceSeconds): BeaconRound
    {
        $deadline = $this->roundTime($round) + $graceSeconds;
        while (true) {
            try {
                return $this->round($round);
            } catch (BeaconUnavailable $exception) {
                if (time() >= $deadline) {
                    throw $exception;
                }
                usleep(500_000);
            }
        }
    }

    private function fetch(string $which): BeaconRound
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

                    $round = self::parse((array) $res->json(), $this->chainHash);
                    if ($which !== 'latest' && $round->round !== (int) $which) {
                        $errors[] = "$relay: answered round {$round->round}, asked for $which";

                        continue;
                    }

                    return $round;
                } catch (Throwable $exception) {
                    $errors[] = "$relay: ".$exception->getMessage();
                }
            }
            if ($attempt < 2) {
                usleep(500_000);
            }
        }

        throw new BeaconUnavailable('drand unreachable: '.implode('; ', array_slice($errors, -3)));
    }

    public function verify(BeaconRound $round): bool
    {
        return $round->proof !== null && ctype_xdigit($round->proof) && strlen($round->proof) % 2 === 0
            && hash('sha256', hex2bin($round->proof)) === $round->randomness;
    }

    /**
     * A relay's JSON answer, checked: randomness must be SHA-256(signature), as drand defines it.
     *
     * @param  array<string, mixed>  $data
     */
    public static function parse(array $data, string $chainHash): BeaconRound
    {
        $round = (int) ($data['round'] ?? 0);
        $randomness = strtolower((string) ($data['randomness'] ?? ''));
        $signature = strtolower((string) ($data['signature'] ?? ''));
        if ($round < 1 || ! preg_match('/^[0-9a-f]{64}$/', $randomness) || ! ctype_xdigit($signature) || strlen($signature) % 2 !== 0) {
            throw new UnexpectedValueException('Malformed drand response.');
        }
        if (hash('sha256', hex2bin($signature)) !== $randomness) {
            throw new UnexpectedValueException('drand randomness does not match SHA-256(signature).');
        }

        return new BeaconRound('drand', $chainHash, $round, $randomness, $signature);
    }
}
