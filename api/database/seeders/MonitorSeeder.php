<?php

namespace Database\Seeders;

use App\Domain\Monitoring\AlertChannel;
use App\Domain\Monitoring\MonitorKey;
use App\Models\AlertRecipient;
use App\Models\Monitor;
use Illuminate\Database\Seeder;

class MonitorSeeder extends Seeder
{
    public function run(): void
    {
        foreach (MonitorKey::cases() as $key) {
            Monitor::firstOrCreate(['key' => $key], [
                'name' => $key->label(),
                'severity' => $key->severity(),
                'failure_threshold' => $key->failureThreshold(),
            ]);
        }

        // Local demo recipient: mail goes to Mailpit, SMS to the log.
        AlertRecipient::firstOrCreate(['email' => 'oncall@example.test'], [
            'name' => 'On-call (local demo)',
            'phone' => '+41790000000',
            'channels' => AlertChannel::cases(),
        ]);
    }
}
