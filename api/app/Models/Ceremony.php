<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Ceremony extends Model
{
    use HasUlids;

    protected $guarded = [];

    protected $dateFormat = 'Y-m-d H:i:s.u';

    protected $hidden = ['server_secret'];

    protected function casts(): array
    {
        return [
            'competition' => 'array',
            'start_list' => 'array',
            'rule_set' => 'array',
            'window_opens_at' => 'datetime',
            'window_closes_at' => 'datetime',
            'triggered_at' => 'datetime',
            'drand_round' => 'integer',
        ];
    }

    public function draw(): BelongsTo
    {
        return $this->belongsTo(Draw::class);
    }

    public function isTest(): bool
    {
        return $this->mode === 'test';
    }

    public function windowExpired(): bool
    {
        return $this->status === 'open' && $this->window_closes_at && now()->greaterThan($this->window_closes_at);
    }
}
