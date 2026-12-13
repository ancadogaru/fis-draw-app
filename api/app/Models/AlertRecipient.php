<?php

namespace App\Models;

use App\Enums\AlertChannel;
use App\Enums\Severity;
use Illuminate\Database\Eloquent\Casts\AsEnumCollection;
use Illuminate\Database\Eloquent\Model;

class AlertRecipient extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return ['channels' => AsEnumCollection::of(AlertChannel::class), 'active' => 'boolean', 'min_severity' => Severity::class];
    }

    public function wants(Severity $severity): bool
    {
        return $this->min_severity->includes($severity);
    }
}
