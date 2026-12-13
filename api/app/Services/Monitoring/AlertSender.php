<?php

namespace App\Services\Monitoring;

use App\Models\AlertNotification;
use App\Models\Draw;
use App\Repositories\MonitoringRepository;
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
    public function __construct(private readonly MonitoringRepository $monitoring) {}

    public function sendQueued(): int
    {
        $sent = 0;
        foreach ($this->monitoring->queuedNotifications() as $n) {
            // Claim the row so two workers never send the same message.
            if (! $this->monitoring->claimNotification($n->id)) {
                continue;
            }
            try {
                $text = $this->text($n);
                if ($n->channel === 'email' && $n->recipient->email) {
                    Mail::raw($text, fn ($m) => $m->to($n->recipient->email)->subject($this->subject($n)));
                } elseif ($n->channel === 'sms' && $n->recipient->phone) {
                    Log::channel(config('logging.sms_channel', 'stderr'))->warning('sms.alert', ['to' => $n->recipient->phone, 'text' => $text]);
                }
                $this->monitoring->updateNotification($n, ['status' => 'sent', 'sent_at' => now()]);
                $sent++;
            } catch (Throwable $e) {
                $this->monitoring->updateNotification($n, ['status' => 'failed', 'error' => $e->getMessage()]);
            }
        }

        return $sent;
    }

    /**
     * Sent every time an offline import replaces an official online draw, with
     * no deduplication: each replacement must be looked at by support, so a
     * claimed lost connection cannot quietly hide an unwelcome result.
     */
    public function drawReplaced(Draw $replaced, Draw $replacement, string $reason): int
    {
        $c = $replacement->competition ?? [];
        $subject = '[FIS draw] Online draw replaced by an offline draw: '.trim(($c['name'] ?? '').' '.($c['codex'] ?? '').' '.($c['date'] ?? ''));
        $text = $subject."\nReplaced (online, now superseded): {$replaced->id}\nOfficial (offline import): {$replacement->id}\n"
            ."Imported by: {$replacement->creator?->email}\nReason: $reason\n"
            .'Both draws stay public: '.url("/draws/{$replaced->id}/verify")."\n";
        Log::warning('draw.replaced_by_offline', ['replaced' => $replaced->id, 'replacement' => $replacement->id, 'reason' => $reason]);

        $sent = 0;
        foreach ($this->monitoring->activeRecipients() as $r) {
            try {
                if (in_array('email', $r->channels, true) && $r->email) {
                    Mail::raw($text, fn ($m) => $m->to($r->email)->subject($subject));
                    $sent++;
                }
                if (in_array('sms', $r->channels, true) && $r->phone) {
                    Log::channel(config('logging.sms_channel', 'stderr'))->warning('sms.alert', ['to' => $r->phone, 'text' => $subject]);
                    $sent++;
                }
            } catch (Throwable $e) {
                // The draw is already stored; a failed alert must not undo it. The log line above is the fallback.
                Log::error('draw.replaced_alert_failed', ['recipient' => $r->id, 'error' => $e->getMessage()]);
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
