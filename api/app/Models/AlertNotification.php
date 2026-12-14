<?php

namespace App\Models;

use App\Domain\Monitoring\AlertChannel;
use App\Domain\Monitoring\NotificationKind;
use App\Domain\Monitoring\NotificationStatus;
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

    /** @return BelongsTo<Incident, $this> */
    public function incident(): BelongsTo
    {
        return $this->belongsTo(Incident::class);
    }

    /** @return BelongsTo<AlertRecipient, $this> */
    public function recipient(): BelongsTo
    {
        return $this->belongsTo(AlertRecipient::class);
    }
}
