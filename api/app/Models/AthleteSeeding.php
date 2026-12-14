<?php

namespace App\Models;

use App\Domain\Draw\SeedingType;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AthleteSeeding extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return ['type' => SeedingType::class, 'value' => 'decimal:2', 'valid_from' => 'date'];
    }

    /** @return BelongsTo<Athlete, $this> */
    public function athlete(): BelongsTo
    {
        return $this->belongsTo(Athlete::class);
    }
}
