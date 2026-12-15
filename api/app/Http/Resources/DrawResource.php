<?php

namespace App\Http\Resources;

use App\Domain\Draw\DrawStatus;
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

    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $athletes = $this->results->map(fn ($result) => array_merge($result->input, [
            'start_order' => $result->start_order,
            'group' => $result->group_index,
            'position_in_group' => $result->position_in_group,
            'rank' => $result->seeded ? $result->rank : null,
        ]))->values();

        return array_merge($this->request_meta ?? [], [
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
                'external' => [
                    'source' => $this->external_source,
                    'chain_hash' => $this->external_chain,
                    'round' => $this->external_round,
                    'randomness' => $this->external_randomness,
                    'signature' => $this->external_signature,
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
        ]);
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
