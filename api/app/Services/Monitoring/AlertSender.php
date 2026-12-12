<?php

namespace App\Services\Monitoring;

use App\Models\AlertNotification;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * Sends queued notifications. Email goes through Laravel mail (Mailpit locally,
 * Amazon SES in production); SMS goes to the "sms" log channel locally and to
 * Twilio in production. Swapping providers is configuration only.
 */
class AlertSender
{
    public function sendQueued(): int
    {
        $sent = 0;
        foreach (AlertNotification::with('incident.monitor', 'recipient')->where('status', 'queued')->get() as $n) {
            // Claim the row so two workers never send the same message.
            if (DB::table('alert_notifications')->where('id', $n->id)->where('status', 'queued')->update(['status' => 'sending']) !== 1) {
                continue;
            }
            try {
                $text = $this->text($n);
                if ($n->channel === 'email' && $n->recipient->email) {
                    Mail::raw($text, fn ($m) => $m->to($n->recipient->email)->subject($this->subject($n)));
                } elseif ($n->channel === 'sms' && $n->recipient->phone) {
                    Log::channel(config('logging.sms_channel', 'stderr'))->warning('sms.alert', ['to' => $n->recipient->phone, 'text' => $text]);
                }
                $n->update(['status' => 'sent', 'sent_at' => now()]);
                $sent++;
            } catch (Throwable $e) {
                $n->update(['status' => 'failed', 'error' => $e->getMessage()]);
            }
        }

        return $sent;
    }

    private function subject(AlertNotification $n): string
    {
        $state = ['opened' => 'DOWN', 'resolved' => 'RESOLVED', 'reminder' => 'STILL DOWN'][$n->kind];

        return "[FIS draw] $state: {$n->incident->monitor->name}";
    }

    private function text(AlertNotification $n): string
    {
        $i = $n->incident;

        return $this->subject($n)."\nSeverity: {$i->severity}\nSince: {$i->opened_at->toIso8601String()}\n"
            .($n->kind === 'resolved' ? "Resolved: {$i->resolved_at?->toIso8601String()}\n" : "Last error: {$i->last_error}\n");
    }
}
