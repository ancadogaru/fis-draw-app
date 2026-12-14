<?php

namespace App\Models;

use App\Domain\Monitoring\Severity;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Incident extends Model
{
    public $timestamps = false;

    protected $guarded = [];

    protected $dateFormat = 'Y-m-d H:i:s.u';

    protected function casts(): array
    {
        return ['opened_at' => 'datetime', 'resolved_at' => 'datetime', 'acknowledged_at' => 'datetime', 'open_flag' => 'boolean', 'severity' => Severity::class];
    }

    /** @return BelongsTo<Monitor, $this> */
    public function monitor(): BelongsTo
    {
        return $this->belongsTo(Monitor::class);
    }
}
