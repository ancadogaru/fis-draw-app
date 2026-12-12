<?php

namespace App\Models;

use App\Models\Concerns\Immutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DrawResult extends Model
{
    use Immutable;

    public $timestamps = false;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['seeding' => 'array', 'input' => 'array', 'seeded' => 'boolean'];
    }

    public function draw(): BelongsTo
    {
        return $this->belongsTo(Draw::class);
    }
}
