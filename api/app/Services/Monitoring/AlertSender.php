<?php

namespace App\Services\Monitoring;

use App\Domain\Monitoring\AlertChannel;
use App\Domain\Monitoring\NotificationKind;
use App\Domain\Monitoring\NotificationStatus;
use App\Models\AlertNotification;
use App\Models\AlertRecipient;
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
    private const SUBJECT_PREFIX = '[FIS draw]';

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
                $this->deliver($n->channel, $n->recipient, $this->subject($n), $text);
                $this->monitoring->updateNotification($n, ['status' => NotificationStatus::Sent, 'sent_at' => now()]);
                $sent++;
            } catch (Throwable $e) {
                $this->monitoring->updateNotification($n, ['status' => NotificationStatus::Failed, 'error' => $e->getMessage()]);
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
        $subject = self::SUBJECT_PREFIX.' Online draw replaced by an offline draw: '.trim(($c['name'] ?? '').' '.($c['codex'] ?? '').' '.($c['date'] ?? ''));
        $text = $subject."\nReplaced (online, now superseded): {$replaced->id}\nOfficial (offline import): {$replacement->id}\n"
            ."Imported by: {$replacement->creator?->email}\nReason: $reason\n"
            .'Both draws stay public: '.url("/draws/{$replaced->id}/verify")."\n";
        Log::warning('draw.replaced_by_offline', ['replaced' => $replaced->id, 'replacement' => $replacement->id, 'reason' => $reason]);

        $sent = 0;
        foreach ($this->monitoring->activeRecipients() as $r) {
            try {
                foreach ($r->channels as $channel) {
                    // An SMS carries the subject only.
                    $sent += (int) $this->deliver($channel, $r, $subject, $channel === AlertChannel::Sms ? $subject : $text);
                }
            } catch (Throwable $e) {
                // The draw is already stored; a failed alert must not undo it. The log line above is the fallback.
                Log::error('draw.replaced_alert_failed', ['recipient' => $r->id, 'error' => $e->getMessage()]);
            }
        }

        return $sent;
    }

    /** Sends one message on one channel. Returns false when the recipient has no address for it. */
    private function deliver(AlertChannel $channel, AlertRecipient $to, string $subject, string $text): bool
    {
        if ($channel === AlertChannel::Email && $to->email) {
            Mail::raw($text, fn ($m) => $m->to($to->email)->subject($subject));

            return true;
        }
        if ($channel === AlertChannel::Sms && $to->phone) {
            Log::channel(config('logging.sms_channel', 'stderr'))->warning('sms.alert', ['to' => $to->phone, 'text' => $text]);

            return true;
        }

        return false;
    }

    private function subject(AlertNotification $n): string
    {
        return self::SUBJECT_PREFIX." {$n->kind->headline()}: {$n->incident->monitor->name}";
    }

    private function text(AlertNotification $n): string
    {
        $i = $n->incident;

        return $this->subject($n)."\nSeverity: {$i->severity->value}\nSince: {$i->opened_at->toIso8601String()}\n"
            .($n->kind === NotificationKind::Resolved ? "Resolved: {$i->resolved_at?->toIso8601String()}\n" : "Last error: {$i->last_error}\n");
    }
}
