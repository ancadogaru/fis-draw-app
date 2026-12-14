<?php

namespace App\Repositories;

use App\Models\AuditEvent;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

interface AuditEventRepository
{
    /** How events with no human actor (scheduler, commands) are named. */
    public const SYSTEM_ACTOR = 'system';

    /** The newest row_hash, locked so two writers cannot chain onto it. Call inside a transaction. */
    public function headForUpdate(): ?string;

    public function head(): ?string;

    /** @param  array<string, mixed>  $row */
    public function append(array $row): AuditEvent;

    /**
     * Every row in id order, as stored (details as JSON text, occurred_at as text).
     *
     * @return iterable<object>
     */
    public function cursor(): iterable;

    public function count(): int;

    /**
     * Newest first; $actor "system" means events with no person behind them.
     *
     * @return LengthAwarePaginator<int, AuditEvent>
     */
    public function paginate(?string $actor, int $perPage): LengthAwarePaginator;

    /** @return list<array{actor: string, events: int}> */
    public function actors(): array;
}
