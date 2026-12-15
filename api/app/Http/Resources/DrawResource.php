<?php

namespace App\Http\Resources;

use App\Domain\Draw\DrawStatus;
use App\Domain\Draw\SeedingType;
use App\Domain\Draw\StartList;
use App\Http\ApiFormat;
use App\Models\Draw;
use App\Services\DrawWriter;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Draw */
class DrawResource extends JsonResource
{
    public static $wrap = null;

    /** The athlete fields a request may carry (besides the seeding types at the top level). */
    private const ATHLETE_FIELDS = ['fis_code', 'name', 'birth_year', 'nation', 'seeding'];

    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        // Only the athlete fields the API knows: anything else a client sent is never published.
        $known = array_flip([...self::ATHLETE_FIELDS, ...SeedingType::values()]);
        $athletes = $this->results->map(fn ($result) => array_merge(self::knownFields($result->input, $known), [
            'start_order' => $result->start_order,
            'group' => $result->group_index,
            'position_in_group' => $result->position_in_group,
            'rank' => $result->seeded ? $result->rank : null,
        ]))->values();

        // request_meta (unknown top-level fields of older draws) is deliberately not published.
        return [
            'id' => $this->id,
            'mode' => $this->mode,
            'source' => $this->source,
            'status' => $this->status,
            'acknowledged' => $this->acknowledged,
            'verification' => $this->verification,
            'created_at' => ApiFormat::timestamp($this->created_at),
            'drawn_at' => ApiFormat::timestamp($this->drawn_at),
            'created_by' => $this->creator?->name,
            'competition' => $this->competition,
            'rule_set' => $this->rule_set,
            'groups' => $this->groups,
            'athletes' => $athletes,
            'warnings' => StartList::warnings($this->results->map(fn ($result) => [
                'fis_code' => $result->fis_code,
                'name' => $result->name,
                'birth_year' => $result->birth_year,
                'nation' => $result->nation,
            ])),
            'evidence' => [
                'algorithm' => $this->algorithm,
                'start_list_hash' => $this->start_list_hash,
                'rule_set_hash' => $this->rule_set_hash,
                // The outside randomness, in terms every beacon has (BeaconRound); dice have no chain or proof.
                'external' => [
                    'source' => $this->external_source,
                    'chain' => $this->external_chain,
                    'round' => $this->external_round,
                    'randomness' => $this->external_randomness,
                    'proof' => $this->external_proof,
                ],
                'seed' => $this->seed,
                'signature' => [
                    'algorithm' => 'ECDSA-P256-SHA256',
                    'key_id' => $this->signing_key_id,
                    'value' => $this->signature,
                    'signed' => DrawWriter::signedBundle($this->resource->getAttributes() + ['created_at' => $this->created_at], $this->results->pluck('fis_code')->all()),
                ],
                'start_list' => $this->results->sortBy('fis_code')->map(fn ($result) => StartList::fromStored(
                    $result->fis_code, $result->name, $result->nation, (int) $result->birth_year, $result->seeding
                ))->values(),
            ],
            'details' => $this->publicDetails(),
            'superseded_by' => $this->status === DrawStatus::Superseded ? $this->supersededBy?->id : null,
            'supersedes_draw_id' => $this->supersedes_draw_id,
            'supersede_reason' => $this->supersede_reason,
        ];
    }

    /**
     * @param  array<string, mixed>  $input  the athlete as the client sent it
     * @param  array<string, int>  $known
     * @return array<string, mixed>
     */
    private static function knownFields(array $input, array $known): array
    {
        $athlete = array_intersect_key($input, $known);
        if (is_array($athlete['seeding'] ?? null)) {
            $athlete['seeding'] = array_intersect_key($athlete['seeding'], array_flip(SeedingType::values()));
        }

        return $athlete;
    }

    /**
     * Source details, without internal file paths.
     *
     * @return array<string, mixed>
     */
    private function publicDetails(): ?array
    {
        if ($this->details === null) {
            return null;
        }

        return array_diff_key($this->details, array_flip(['export_file', 'protocol_file']))
            + ['has_protocol_scan' => ! empty($this->details['protocol_file'])];
    }
}
