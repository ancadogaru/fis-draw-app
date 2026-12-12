<?php

namespace App\Http\Resources;

use App\Models\Draw;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Draw */
class DrawResource extends JsonResource
{
    public static $wrap = null;

    public function toArray(Request $request): array
    {
        $athletes = $this->results->map(fn ($r) => array_merge($r->input, [
            'start_order' => $r->start_order,
            'group' => $r->group_index,
            'position_in_group' => $r->position_in_group,
            'rank' => $r->seeded ? $r->rank : null,
        ]))->values();

        return array_merge($this->request_meta ?? [], [
            'id' => $this->id,
            'mode' => $this->mode,
            'source' => $this->source,
            'status' => $this->status,
            'verification' => $this->verification,
            'created_at' => $this->created_at->format('Y-m-d\TH:i:s.up'),
            'created_by' => $this->creator?->name,
            'competition' => $this->competition,
            'rule_set' => $this->rule_set,
            'groups' => $this->groups,
            'athletes' => $athletes,
            'evidence' => [
                'algorithm' => $this->algorithm,
                'start_list_hash' => $this->start_list_hash,
                'rule_set_hash' => $this->rule_set_hash,
                'commitment' => $this->commitment,
                'server_secret' => $this->server_secret,
                'external' => [
                    'source' => $this->external_source,
                    'chain_hash' => $this->external_chain,
                    'round' => $this->external_round,
                    'randomness' => $this->external_randomness,
                    'signature' => $this->external_signature,
                ],
                'seed' => $this->seed,
                'start_list' => $this->results->sortBy('fis_code')->map(fn ($r) => [
                    'fis_code' => $r->fis_code,
                    'name' => $r->name,
                    'nation' => $r->nation,
                    'birth_year' => $r->birth_year,
                    'seeding' => $r->seeding,
                ])->values(),
            ],
            'supersedes_draw_id' => $this->supersedes_draw_id,
            'supersede_reason' => $this->supersede_reason,
        ]);
    }
}
