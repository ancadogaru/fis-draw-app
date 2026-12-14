<?php

namespace App\Models;

use App\Domain\Draw\DrawMode;
use App\Domain\Draw\DrawSource;
use App\Domain\Draw\DrawStatus;
use App\Domain\Draw\Verification;
use App\Models\Concerns\Immutable;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * @property bool $replayed set (not stored) when a repeated request gets the draw it already made
 */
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
            'mode' => DrawMode::class,
            'source' => DrawSource::class,
            'status' => DrawStatus::class,
            'verification' => Verification::class,
            'competition' => 'array',
            'request_meta' => 'array',
            'rule_set' => 'array',
            'groups' => 'array',
            'external_round' => 'integer',
            'acknowledged' => 'boolean',
            'created_at' => 'datetime:Y-m-d\TH:i:s.uP',
            'drawn_at' => 'datetime',
            'details' => 'array',
        ];
    }

    /** @return HasMany<DrawResult, $this> */
    public function results(): HasMany
    {
        return $this->hasMany(DrawResult::class)->orderBy('start_order');
    }

    /** @return BelongsTo<User, $this> */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** @return HasOne<Draw, $this> */
    public function supersededBy(): HasOne
    {
        return $this->hasOne(Draw::class, 'supersedes_draw_id');
    }

    /**
     * Public once the TD has confirmed it reached their screen. A superseded draw
     * is public too, so a replaced draw is never hidden from the record.
     */
    public function isPublic(): bool
    {
        return ! $this->isTest() && ($this->acknowledged || $this->status === DrawStatus::Superseded);
    }

    public function isTest(): bool
    {
        return $this->mode === DrawMode::Test;
    }

    /**
     * Two one-way changes, nothing else: status completed -> superseded, and
     * acknowledged false -> true. The database trigger enforces the same.
     */
    protected function allowsUpdate(): bool
    {
        $dirty = array_keys($this->getDirty());
        if ($dirty === [] || array_diff($dirty, ['status', 'acknowledged']) !== []) {
            return false;
        }
        if (in_array('status', $dirty, true) && ! ($this->getOriginal('status') === DrawStatus::Completed && $this->status === DrawStatus::Superseded)) {
            return false;
        }

        return ! in_array('acknowledged', $dirty, true) || (! $this->getOriginal('acknowledged') && $this->acknowledged);
    }
}
