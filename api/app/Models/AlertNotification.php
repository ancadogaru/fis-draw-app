<?php

namespace App\Models;

use App\Enums\AlertChannel;
use App\Enums\NotificationKind;
use App\Enums\NotificationStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AlertNotification extends Model
{
    protected $guarded = [];

    protected $dateFormat = 'Y-m-d H:i:s.u';

    protected function casts(): array
    {
        return ['sent_at' => 'datetime', 'status' => NotificationStatus::class, 'kind' => NotificationKind::class, 'channel' => AlertChannel::class];
    }

    public function incident(): BelongsTo
    {
        return $this->belongsTo(Incident::class);
    }

    public function recipient(): BelongsTo
    {
        return $this->belongsTo(AlertRecipient::class);
    }
}
