<?php

namespace Database\Seeders;

use App\Models\AlertRecipient;
use App\Models\Monitor;
use Illuminate\Database\Seeder;

class MonitorSeeder extends Seeder
{
    public function run(): void
    {
        foreach ([
            ['key' => 'database', 'name' => 'Database reachable', 'severity' => 'critical'],
            ['key' => 'beacon', 'name' => 'Randomness beacon reachable', 'severity' => 'warning'],
            ['key' => 'draw_failures', 'name' => 'No failed official draws in the last 10 minutes', 'severity' => 'critical', 'failure_threshold' => 1],
            ['key' => 'audit_chain', 'name' => 'Audit chain intact', 'severity' => 'critical', 'failure_threshold' => 1],
            ['key' => 'spool', 'name' => 'Failure spool empty', 'severity' => 'warning'],
        ] as $m) {
            Monitor::firstOrCreate(['key' => $m['key']], $m);
        }

        // Local demo recipient: mail goes to Mailpit, SMS to the log.
        AlertRecipient::firstOrCreate(['email' => 'oncall@example.test'], [
            'name' => 'On-call (local demo)', 'phone' => '+41790000000', 'channels' => ['email', 'sms'],
        ]);
    }
}
