<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AlertRecipient extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return ['channels' => 'array', 'active' => 'boolean'];
    }

    public function wants(string $severity): bool
    {
        return $this->min_severity === 'warning' || $severity === 'critical';
    }
}
