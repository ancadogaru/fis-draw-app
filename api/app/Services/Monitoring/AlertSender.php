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
        foreach ($this->monitoring->queuedNotifications() as $notification) {
            // Claim the row so two workers never send the same message.
            if (! $this->monitoring->claimNotification($notification->id)) {
                continue;
            }
            try {
                $text = $this->text($notification);
                $this->deliver($notification->channel, $notification->recipient, $this->subject($notification), $text);
                $this->monitoring->updateNotification($notification, ['status' => NotificationStatus::Sent, 'sent_at' => now()]);
                $sent++;
            } catch (Throwable $exception) {
                $this->monitoring->updateNotification($notification, ['status' => NotificationStatus::Failed, 'error' => $exception->getMessage()]);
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
        $competition = $replacement->competition ?? [];
        $subject = self::SUBJECT_PREFIX.' Online draw replaced by an offline draw: '.trim(($competition['name'] ?? '').' '.($competition['codex'] ?? '').' '.($competition['date'] ?? ''));
        $text = $subject."\nReplaced (online, now superseded): {$replaced->id}\nOfficial (offline import): {$replacement->id}\n"
            ."Imported by: {$replacement->creator?->email}\nReason: $reason\n"
            .'Both draws stay public: '.url("/draws/{$replaced->id}/verify")."\n";
        Log::warning('draw.replaced_by_offline', ['replaced' => $replaced->id, 'replacement' => $replacement->id, 'reason' => $reason]);

        $sent = 0;
        foreach ($this->monitoring->activeRecipients() as $recipient) {
            try {
                foreach ($recipient->channels as $channel) {
                    // An SMS carries the subject only.
                    $sent += (int) $this->deliver($channel, $recipient, $subject, $channel === AlertChannel::Sms ? $subject : $text);
                }
            } catch (Throwable $exception) {
                // The draw is already stored; a failed alert must not undo it. The log line above is the fallback.
                Log::error('draw.replaced_alert_failed', ['recipient' => $recipient->id, 'error' => $exception->getMessage()]);
            }
        }

        return $sent;
    }

    /** Sends one message on one channel. Returns false when the recipient has no address for it. */
    private function deliver(AlertChannel $channel, AlertRecipient $recipient, string $subject, string $text): bool
    {
        if ($channel === AlertChannel::Email && $recipient->email) {
            Mail::raw($text, fn ($message) => $message->to($recipient->email)->subject($subject));

            return true;
        }
        if ($channel === AlertChannel::Sms && $recipient->phone) {
            Log::channel(config('logging.sms_channel', 'stderr'))->warning('sms.alert', ['to' => $recipient->phone, 'text' => $text]);

            return true;
        }

        return false;
    }

    private function subject(AlertNotification $notification): string
    {
        return self::SUBJECT_PREFIX." {$notification->kind->headline()}: {$notification->incident->monitor->name}";
    }

    private function text(AlertNotification $notification): string
    {
        $incident = $notification->incident;

        return $this->subject($notification)."\nSeverity: {$incident->severity->value}\nSince: {$incident->opened_at->toIso8601String()}\n"
            .($notification->kind === NotificationKind::Resolved ? "Resolved: {$incident->resolved_at?->toIso8601String()}\n" : "Last error: {$incident->last_error}\n");
    }
}
