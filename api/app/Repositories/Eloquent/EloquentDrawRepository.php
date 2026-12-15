<?php

namespace App\Repositories\Eloquent;

use App\Domain\Draw\DrawMode;
use App\Domain\Draw\DrawStatus;
use App\Models\Draw;
use App\Repositories\DrawRepository;
use Carbon\CarbonInterface;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class EloquentDrawRepository implements DrawRepository
{
    public function find(string $id): ?Draw
    {
        return Draw::with('results', 'creator', 'supersededBy')->find(strtolower($id));
    }

    public function findForUpdate(string $id): Draw
    {
        return Draw::lockForUpdate()->findOrFail($id);
    }

    public function findMany(array $ids): Collection
    {
        return Draw::whereKey($ids)->get()->keyBy('id');
    }

    public function isAcknowledged(string $id): bool
    {
        return (bool) Draw::whereKey($id)->value('acknowledged');
    }

    public function supersededBy(string $id): ?string
    {
        return Draw::where('supersedes_draw_id', $id)->value('id');
    }

    public function findByIdempotencyKey(int $userId, string $key): ?Draw
    {
        return Draw::with('results', 'creator')->where('created_by', $userId)->where('idempotency_key', $key)->first();
    }

    /** @param  array<string, mixed>  $competition */
    public function officialDrawFor(array $competition, CarbonInterface $moment): ?Draw
    {
        $start = $moment->copy()->month >= 7
            ? $moment->copy()->setDate($moment->year, 7, 1)->startOfDay()
            : $moment->copy()->setDate($moment->year - 1, 7, 1)->startOfDay();

        return Draw::where('mode', DrawMode::Official)->where('status', DrawStatus::Completed)
            ->where('competition->codex', $competition['codex'])
            ->where('created_at', '>=', $start)->where('created_at', '<', $start->copy()->addYear())
            ->when(isset($competition['date']), fn ($query) => $query->where('competition->date', $competition['date']))
            ->first();
    }

    public function paginate(array $filters, bool $publicOnly, int $perPage): LengthAwarePaginator
    {
        return Draw::query()
            ->when($publicOnly, fn ($query) => $query->where('mode', DrawMode::Official)
                ->where(fn ($query) => $query->where('acknowledged', true)->orWhere('status', DrawStatus::Superseded)))
            ->when($filters['mode'] ?? null, fn ($query, $value) => $query->where('mode', $value))
            ->when($filters['source'] ?? null, fn ($query, $value) => $query->where('source', $value))
            ->when($filters['status'] ?? null, fn ($query, $value) => $query->where('status', $value))
            ->when($filters['codex'] ?? null, fn ($query, $value) => $query->where('competition->codex', $value))
            ->withCount('results')
            ->orderByDesc('created_at')
            ->paginate($perPage);
    }

    /** @param  array<string, mixed>  $attributes */
    public function create(array $attributes, array $results): Draw
    {
        $draw = Draw::create($attributes);
        DB::table('draw_results')->insert(array_map(fn ($result) => ['draw_id' => $draw->id] + $result, $results));

        return $draw;
    }

    public function markSuperseded(string $id): void
    {
        $draw = $this->findForUpdate($id);
        $draw->status = DrawStatus::Superseded;
        $draw->save();
    }

    public function markAcknowledged(string $id): void
    {
        $draw = $this->findForUpdate($id);
        $draw->acknowledged = true;
        $draw->save();
    }
}
