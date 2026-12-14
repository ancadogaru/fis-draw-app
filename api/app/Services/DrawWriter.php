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
        private readonly Database $database,
    ) {}

    /**
     * @param  array<string, mixed>  $attributes  draw columns (without id, created_at, signature)
     * @param  list<array<string, mixed>>  $results  result rows (without draw_id)
     * @param  (callable(Draw): void)|null  $inTransaction  extra writes that must commit with the draw
     */
    public function write(array $attributes, array $results, User $actor, AuditAction $auditAction, ?callable $inTransaction = null): Draw
    {
        // Enums are stored, signed and audited by their values.
        $attributes = array_map(fn ($value) => $value instanceof BackedEnum ? $value->value : $value, $attributes);
        $id = strtolower((string) Str::ulid());
        $createdAt = now();
        $attributes = ['id' => $id, 'created_at' => $createdAt] + $attributes;
        $attributes['drawn_at'] ??= $createdAt;

        $bundle = self::signedBundle($attributes, array_column($results, 'fis_code'));
        $sig = $this->signer->sign($bundle);
        $attributes['signature'] = $sig['signature'];
        $attributes['signing_key_id'] = $sig['key_id'];

        $this->database->transaction(function () use ($attributes, $results, $actor, $auditAction, $inTransaction, $id) {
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
            ], fn ($value) => $value !== null));
        });

        return $this->draws->find($id);
    }

    /**
     * What the signature covers. Published with the draw so anyone can check it.
     *
     * @param  array<string, mixed>  $attributes
     * @param  array<int, string>  $startOrder  FIS codes by start order
     * @return array<string, mixed>
     */
    public static function signedBundle(array $attributes, array $startOrder): array
    {
        $timestamp = fn ($time) => $time === null ? null : Carbon::parse($time)->utc()->format('Y-m-d\TH:i:s.u\Z');

        return [
            'id' => $attributes['id'],
            'mode' => $attributes['mode'],
            'source' => $attributes['source'],
            'verification' => $attributes['verification'],
            'created_at' => $timestamp($attributes['created_at']),
            'drawn_at' => $timestamp($attributes['drawn_at'] ?? null),
            'algorithm' => $attributes['algorithm'],
            'start_list_hash' => $attributes['start_list_hash'],
            'rule_set_hash' => $attributes['rule_set_hash'],
            'external_source' => $attributes['external_source'],
            'external_round' => isset($attributes['external_round']) ? (int) $attributes['external_round'] : null,
            'external_randomness' => $attributes['external_randomness'] ?? null,
            'seed' => $attributes['seed'] ?? null,
            'start_order' => array_values($startOrder),
            'supersedes_draw_id' => $attributes['supersedes_draw_id'] ?? null,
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
        foreach ($rawAthletes as $athlete) {
            $raw[(string) $athlete['fis_code']] = $athlete;
        }

        return array_map(function ($result) use ($byCode, $raw) {
            $athleteRow = $byCode[$result['fis_code']];

            return [
                'fis_code' => $result['fis_code'],
                'name' => $athleteRow['name'],
                'birth_year' => $athleteRow['birth_year'],
                'nation' => $athleteRow['nation'],
                'seeding' => json_encode((object) ($athleteRow['seeding'] ?? [])),
                'input' => json_encode($raw[$result['fis_code']] ?? $athleteRow),
                'rank' => $result['rank'],
                'seeded' => $result['seeded'],
                'group_index' => $result['group'],
                'position_in_group' => $result['position_in_group'],
                'start_order' => $result['start_order'],
            ];
        }, $drawnResults);
    }
}
