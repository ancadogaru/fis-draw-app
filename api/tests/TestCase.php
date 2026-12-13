<?php

namespace Tests;

use App\Domain\Draw\CanonicalJson;
use App\Domain\Draw\DrawEngine;
use App\Domain\Draw\RuleSet;
use App\Domain\Draw\Seed;
use App\Domain\Draw\StartList;
use App\Enums\Role;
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
        return User::factory()->create(['role' => Role::Official]);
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

    /** What the offline app produces, built here with the same engine. */
    protected function buildOfflineExport(?array $competition = null): array
    {
        $start = StartList::normalize($this->athletes(10));
        $rules = RuleSet::resolve(null, null);
        $secret = hash('sha256', 'offline-secret');
        $dice = '3870142596';
        $slh = StartList::hash($start);
        $rsh = CanonicalJson::hash($rules);
        $seed = Seed::compute($slh, $rsh, $secret, Seed::diceRandomness($dice), 0);
        $drawn = (new DrawEngine)->draw($start, $rules, $seed);

        $export = [
            'format' => 'fis-draw-offline/1', 'app_version' => '1.0.0', 'app_sha256' => str_repeat('a', 64),
            'mode' => 'official', 'competition' => $competition,
            'start_list' => $start, 'rule_set' => $rules, 'start_list_hash' => $slh, 'rule_set_hash' => $rsh,
            'commitment' => Seed::commitment($secret), 'server_secret' => $secret, 'dice' => $dice,
            'seed' => $seed, 'algorithm' => DrawEngine::ALGORITHM,
            'results' => array_map(fn ($r) => ['fis_code' => $r['fis_code'], 'start_order' => $r['start_order'], 'group' => $r['group']], $drawn['results']),
            'window_opened_at' => '2027-01-09T09:00:02.120+01:00',
            'laptop_draw_time' => '2027-01-09T10:05:46.311+01:00',
            'official_draw_time' => '2027-01-09T10:04:32+01:00',
            'time_difference_seconds' => 74, 'gap_warning' => true, 'gap_reason' => 'laptop clock not synced',
            'operator' => 'TD Example', 'witness' => 'Witness Example',
            'event_log' => [['at' => '2027-01-09T09:00:02.120+01:00', 'step' => 'window_opened', 'values' => []]],
            'superseded' => [],
        ];
        $export['export_hash'] = CanonicalJson::hash($export);

        return $export;
    }
}
