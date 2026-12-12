<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Monitor extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return ['last_checked_at' => 'datetime'];
    }

    public function incidents(): HasMany
    {
        return $this->hasMany(Incident::class);
    }

    public function openIncident(): ?Incident
    {
        return $this->incidents()->where('open_flag', true)->first();
    }
}
