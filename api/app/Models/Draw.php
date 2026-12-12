<?php

namespace App\Models;

use App\Models\Concerns\Immutable;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Draw extends Model
{
    use HasUlids, Immutable;

    public const UPDATED_AT = null;

    protected $guarded = [];

    protected $dateFormat = 'Y-m-d H:i:s.u';

    protected $hidden = [];

    protected function casts(): array
    {
        return [
            'competition' => 'array',
            'request_meta' => 'array',
            'rule_set' => 'array',
            'groups' => 'array',
            'external_round' => 'integer',
            'created_at' => 'datetime:Y-m-d\TH:i:s.uP',
            'drawn_at' => 'datetime',
            'details' => 'array',
        ];
    }

    public function results(): HasMany
    {
        return $this->hasMany(DrawResult::class)->orderBy('start_order');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function supersededBy(): HasOne
    {
        return $this->hasOne(Draw::class, 'supersedes_draw_id');
    }

    public function isTest(): bool
    {
        return $this->mode === 'test';
    }

    /** Only completed -> superseded, and nothing else may change. */
    protected function allowsUpdate(): bool
    {
        return $this->getOriginal('status') === 'completed'
            && $this->status === 'superseded'
            && array_keys($this->getDirty()) === ['status'];
    }
}
