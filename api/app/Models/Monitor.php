<?php

namespace App\Models;

use App\Enums\HealthState;
use App\Enums\MonitorKey;
use App\Enums\Severity;
use Illuminate\Database\Eloquent\Model;

class Monitor extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return ['last_checked_at' => 'datetime', 'key' => MonitorKey::class, 'state' => HealthState::class, 'severity' => Severity::class];
    }
}
