<?php

namespace App\Services;

use App\Domain\Draw\CanonicalJson;
use App\Domain\Draw\DrawEngine;
use App\Domain\Draw\Seed;
use App\Domain\Draw\StartList;
use App\Domain\Randomness\BeaconRound;
use App\Domain\Randomness\RandomnessBeacons;
use App\Models\Draw;
use App\Services\Signing\Signer;

/** Server-side recomputation of a stored draw: the same checks tools/verify.py runs. */
class DrawVerifier
{
    public function __construct(private readonly DrawEngine $engine, private readonly Signer $signer, private readonly RandomnessBeacons $beacons) {}

    public function verify(Draw $draw): array
    {
        $checks = [];
        $start = $draw->results->sortBy('fis_code')->map(fn ($r) => StartList::fromStored(
            $r->fis_code, $r->name, $r->nation, (int) $r->birth_year, $r->seeding
        ))->values()->all();

        $checks['start_list_hash'] = CanonicalJson::hash($start) === $draw->start_list_hash;
        $checks['rule_set_hash'] = CanonicalJson::hash($draw->rule_set) === $draw->rule_set_hash;
        $bundle = DrawWriter::signedBundle($draw->getAttributes() + ['created_at' => $draw->created_at], $draw->results->pluck('fis_code')->all());
        $checks['signature'] = $draw->signature !== null && $this->signer->verify($bundle, $draw->signature);

        if ($draw->source === 'manual') {
            return [
                'verified' => false,
                'level' => 'manual',
                'checks' => $checks,
                'note' => 'A manual draw cannot be verified cryptographically. The signed paper protocol is the evidence.',
            ];
        }

        $checks['commitment'] = Seed::commitment($draw->server_secret) === $draw->commitment;
        // A beacon round is checked by the beacon that produced it, whichever beacon is configured now.
        if ($this->beacons->has((string) $draw->external_source)) {
            $checks['beacon_randomness'] = $this->beacons->get($draw->external_source)->verify(new BeaconRound(
                $draw->external_source, $draw->external_chain, (int) $draw->external_round, (string) $draw->external_randomness, $draw->external_signature,
            ));
        }
        $seed = Seed::compute($draw->start_list_hash, $draw->rule_set_hash, $draw->server_secret, $draw->external_randomness, (int) $draw->external_round);
        $checks['seed'] = $seed === $draw->seed;
        $recomputed = array_column($this->engine->draw($start, $draw->rule_set, $seed)['results'], 'fis_code');
        $checks['start_order'] = $recomputed === $draw->results->pluck('fis_code')->all();

        $ok = ! in_array(false, $checks, true);

        return [
            'verified' => $ok,
            'level' => $draw->verification,
            'checks' => $checks,
            'note' => match ($draw->verification) {
                'committed' => "The secret was committed before the draw window, and the {$draw->external_source} round was published after the press.",
                'reproducible' => "Single-request draw: the randomness is the first {$draw->external_source} round published after the request, and the order is reproducible from the evidence.",
                'offline' => 'Offline backup draw: dice rolled in public were the outside randomness; recomputed on import.',
                default => '',
            },
        ];
    }
}
