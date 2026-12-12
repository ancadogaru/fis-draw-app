<?php

namespace Tests;

use App\Models\User;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\Http;

abstract class TestCase extends BaseTestCase
{
    /** Answer drand requests with a well-formed round (randomness = SHA-256(signature)). */
    protected bool $drandDown = false;

    protected function fakeDrand(int $latest = 1000000): void
    {
        Http::fake([
            'drand.test/*' => function ($request) use ($latest) {
                if ($this->drandDown) {
                    return Http::response('down', 500);
                }
                $which = basename(parse_url($request->url(), PHP_URL_PATH));
                $round = $which === 'latest' ? $latest : (int) $which;
                $signature = hash('sha512', "fake-signature-$round").hash('sha256', "pad-$round");

                return Http::response([
                    'round' => $round,
                    'randomness' => hash('sha256', hex2bin($signature)),
                    'signature' => $signature,
                ]);
            },
        ]);
    }

    protected function official(): User
    {
        return User::factory()->create(['role' => 'official']);
    }

    /** @return list<array<string, mixed>> */
    protected function athletes(int $n = 20): array
    {
        return array_map(fn ($i) => [
            'fis_code' => (string) (6540000 + $i),
            'name' => "ATHLETE $i",
            'birth_year' => 1998,
            'nation' => 'SUI',
            'fis_points' => 10 + $i,
        ], range(1, $n));
    }
}
