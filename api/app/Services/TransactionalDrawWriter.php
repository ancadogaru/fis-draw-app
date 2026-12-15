<?php

namespace App\Services;

use App\Domain\Audit\AuditAction;
use App\Domain\Audit\AuditSubject;
use App\Domain\Draw\SignedBundle;
use App\Models\Draw;
use App\Models\User;
use App\Repositories\Database;
use App\Repositories\DrawRepository;
use App\Services\Audit\AuditLogger;
use App\Services\Signing\Signer;
use BackedEnum;
use Illuminate\Support\Str;

/**
 * Writes a draw: signs it, then stores the draw row, results and audit event in one
 * database transaction. A client only ever sees success after COMMIT.
 */
class TransactionalDrawWriter implements DrawWriter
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

        $bundle = SignedBundle::of($attributes, array_column($results, 'fis_code'));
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
}
