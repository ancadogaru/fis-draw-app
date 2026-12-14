<?php

namespace App\Services;

use App\Domain\Audit\AuditAction;
use App\Domain\Audit\AuditSubject;
use App\Models\Draw;
use App\Models\User;
use App\Repositories\Database;
use App\Repositories\DrawRepository;
use App\Services\Audit\AuditLogger;
use App\Services\Signing\Signer;
use BackedEnum;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * The single place where a draw is written: draw row, results, signature and
 * audit event in one transaction. A client only ever sees success after COMMIT.
 */
class DrawWriter
{
    public function __construct(
        private readonly Signer $signer,
        private readonly AuditLogger $audit,
        private readonly DrawRepository $draws,
        private readonly Database $db,
    ) {}

    /**
     * @param  array<string, mixed>  $attributes  draw columns (without id, created_at, signature)
     * @param  list<array<string, mixed>>  $results  result rows (without draw_id)
     * @param  (callable(Draw): void)|null  $inTransaction  extra writes that must commit with the draw
     */
    public function write(array $attributes, array $results, User $actor, AuditAction $auditAction, ?callable $inTransaction = null): Draw
    {
        // Enums are stored, signed and audited by their values.
        $attributes = array_map(fn ($v) => $v instanceof BackedEnum ? $v->value : $v, $attributes);
        $id = strtolower((string) Str::ulid());
        $createdAt = now();
        $attributes = ['id' => $id, 'created_at' => $createdAt] + $attributes;
        $attributes['drawn_at'] ??= $createdAt;

        $bundle = self::signedBundle($attributes, array_column($results, 'fis_code'));
        $sig = $this->signer->sign($bundle);
        $attributes['signature'] = $sig['signature'];
        $attributes['signing_key_id'] = $sig['key_id'];

        $this->db->transaction(function () use ($attributes, $results, $actor, $auditAction, $inTransaction, $id) {
            $draw = $this->draws->create($attributes, $results);

            if (! empty($attributes['supersedes_draw_id'])) {
                $this->draws->markSuperseded($attributes['supersedes_draw_id']);
            }
            if ($inTransaction) {
                $inTransaction($draw);
            }

            $this->audit->record($auditAction, $actor, AuditSubject::Draw, $id, array_filter([
                'mode' => $attributes['mode'],
                'source' => $attributes['source'],
                'verification' => $attributes['verification'],
                'seed' => $attributes['seed'] ?? null,
                'start_list_hash' => $attributes['start_list_hash'],
                'supersedes_draw_id' => $attributes['supersedes_draw_id'] ?? null,
                'supersede_reason' => $attributes['supersede_reason'] ?? null,
            ], fn ($v) => $v !== null));
        });

        return $this->draws->find($id);
    }

    /**
     * What the signature covers. Published with the draw so anyone can check it.
     *
     * @param  array<string, mixed>  $a
     * @param  array<int, string>  $startOrder  FIS codes by start order
     * @return array<string, mixed>
     */
    public static function signedBundle(array $a, array $startOrder): array
    {
        $ts = fn ($t) => $t === null ? null : Carbon::parse($t)->utc()->format('Y-m-d\TH:i:s.u\Z');

        return [
            'id' => $a['id'],
            'mode' => $a['mode'],
            'source' => $a['source'],
            'verification' => $a['verification'],
            'created_at' => $ts($a['created_at']),
            'drawn_at' => $ts($a['drawn_at'] ?? null),
            'algorithm' => $a['algorithm'],
            'start_list_hash' => $a['start_list_hash'],
            'rule_set_hash' => $a['rule_set_hash'],
            'external_source' => $a['external_source'],
            'external_round' => isset($a['external_round']) ? (int) $a['external_round'] : null,
            'external_randomness' => $a['external_randomness'] ?? null,
            'seed' => $a['seed'] ?? null,
            'start_order' => array_values($startOrder),
            'supersedes_draw_id' => $a['supersedes_draw_id'] ?? null,
        ];
    }

    /**
     * Result rows from an engine run.
     *
     * @param  list<array<string, mixed>>  $canonical  canonical athletes
     * @param  list<array<string, mixed>>  $rawAthletes  athletes as sent, echoed back
     * @param  list<array<string, mixed>>  $drawnResults
     * @return list<array<string, mixed>>
     */
    public static function resultRows(array $drawnResults, array $canonical, array $rawAthletes): array
    {
        $byCode = array_column($canonical, null, 'fis_code');
        $raw = [];
        foreach ($rawAthletes as $a) {
            $raw[(string) $a['fis_code']] = $a;
        }

        return array_map(function ($r) use ($byCode, $raw) {
            $c = $byCode[$r['fis_code']];

            return [
                'fis_code' => $r['fis_code'],
                'name' => $c['name'],
                'birth_year' => $c['birth_year'],
                'nation' => $c['nation'],
                'seeding' => json_encode((object) ($c['seeding'] ?? [])),
                'input' => json_encode($raw[$r['fis_code']] ?? $c),
                'rank' => $r['rank'],
                'seeded' => $r['seeded'],
                'group_index' => $r['group'],
                'position_in_group' => $r['position_in_group'],
                'start_order' => $r['start_order'],
            ];
        }, $drawnResults);
    }
}
