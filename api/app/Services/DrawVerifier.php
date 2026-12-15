<?php

namespace App\Services;

use App\Domain\Draw\CanonicalJson;
use App\Domain\Draw\DrawEngine;
use App\Domain\Draw\DrawSource;
use App\Domain\Draw\Seed;
use App\Domain\Draw\SignedBundle;
use App\Domain\Draw\StartList;
use App\Domain\Randomness\BeaconRound;
use App\Domain\Randomness\Dice;
use App\Domain\Randomness\RandomnessBeacons;
use App\Models\Draw;
use App\Services\Signing\Signer;

/** Server-side recomputation of a stored draw: the same checks tools/verify.py runs. */
class DrawVerifier
{
    public function __construct(private readonly DrawEngine $engine, private readonly Signer $signer, private readonly RandomnessBeacons $beacons) {}

    /** @return array<string, mixed> */
    public function verify(Draw $draw): array
    {
        $checks = [];
        $start = $draw->results->sortBy('fis_code')->map(fn ($result) => StartList::fromStored(
            $result->fis_code, $result->name, $result->nation, (int) $result->birth_year, $result->seeding
        ))->values()->all();

        $checks['start_list_hash'] = CanonicalJson::hash($start) === $draw->start_list_hash;
        $checks['rule_set_hash'] = CanonicalJson::hash($draw->rule_set) === $draw->rule_set_hash;
        $bundle = SignedBundle::of($draw->getAttributes() + ['created_at' => $draw->created_at], $draw->results->pluck('fis_code')->all());
        $checks['signature'] = $draw->signature !== null && $this->signer->verify($bundle, $draw->signature);

        if ($draw->source === DrawSource::Manual) {
            return $this->result(false, $draw, $checks);
        }

        // A beacon round is checked by the beacon that produced it, whichever beacon is configured now.
        if ($this->beacons->has((string) $draw->external_source)) {
            $checks['beacon_randomness'] = $this->beacons->get($draw->external_source)->verify(new BeaconRound(
                $draw->external_source, $draw->external_chain, (int) $draw->external_round, (string) $draw->external_randomness, $draw->external_proof,
            ));
        }
        // Dice (offline draws, and online draws after a beacon failure) are checked against the rolls on record.
        if ($draw->external_source === Dice::SOURCE && Dice::isValid((string) ($draw->details['dice'] ?? ''))) {
            $checks['dice_randomness'] = (new Dice($draw->details['dice']))->randomness() === $draw->external_randomness;
        }
        $seed = Seed::compute($draw->start_list_hash, $draw->rule_set_hash, $draw->external_randomness, (int) $draw->external_round);
        $checks['seed'] = $seed === $draw->seed;
        $recomputed = array_column($this->engine->draw($start, $draw->rule_set, $seed)['results'], 'fis_code');
        $checks['start_order'] = $recomputed === $draw->results->pluck('fis_code')->all();

        return $this->result(! in_array(false, $checks, true), $draw, $checks);
    }

    /**
     * @param  array<string, bool>  $checks
     * @return array<string, mixed>
     */
    private function result(bool $verified, Draw $draw, array $checks): array
    {
        return [
            'verified' => $verified,
            'level' => $draw->verification,
            'checks' => $checks,
            'note' => $draw->verification->note($draw->external_source),
        ];
    }
}
