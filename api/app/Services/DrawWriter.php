<?php

namespace App\Services;

use App\Domain\Audit\AuditAction;
use App\Models\Draw;
use App\Models\User;

/**
 * The single place where a draw is written: draw row, results, signature and audit
 * event together. A client only ever sees success once all of it is stored.
 * TransactionalDrawWriter is the implementation in use.
 */
interface DrawWriter
{
    /**
     * @param  array<string, mixed>  $attributes  draw columns (without id, created_at, signature)
     * @param  list<array<string, mixed>>  $results  result rows (without draw_id), see DrawResultRows
     * @param  (callable(Draw): void)|null  $inTransaction  extra writes that must be stored with the draw
     */
    public function write(array $attributes, array $results, User $actor, AuditAction $auditAction, ?callable $inTransaction = null): Draw;
}
