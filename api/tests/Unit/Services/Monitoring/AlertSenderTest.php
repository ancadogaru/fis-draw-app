<?php

namespace Tests\Unit\Services\Monitoring;

use App\Models\AlertNotification;
use App\Models\AlertRecipient;
use App\Models\Incident;
use App\Models\Monitor;
use App\Services\DrawService;
use App\Services\Monitoring\AlertSender;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Mail\Events\MessageSent;
use Illuminate\Support\Facades\Event;
use PHPUnit\Framework\Attributes\CoversClass;
use Tests\TestCase;

#[CoversClass(AlertSender::class)]
class AlertSenderTest extends TestCase
{
    use RefreshDatabase;

    private function queued(string $kind = 'opened', array $channels = ['email']): AlertNotification
    {
        $monitor = Monitor::create(['key' => 'database', 'name' => 'Database reachable']);
        $incident = Incident::create(['monitor_id' => $monitor->id, 'open_flag' => true, 'severity' => 'critical', 'opened_at' => now(), 'last_error' => 'refused', 'check_failures' => 2]);
        $r = AlertRecipient::create(['name' => 'On call', 'email' => 'oncall@example.test', 'phone' => '+41790000000', 'channels' => $channels]);
        foreach ($channels as $channel) {
            AlertNotification::insert(['incident_id' => $incident->id, 'recipient_id' => $r->id, 'channel' => $channel, 'kind' => $kind, 'status' => 'queued', 'created_at' => now(), 'updated_at' => now()]);
        }

        return AlertNotification::firstOrFail();
    }

    public function test_sends_queued_email_once_with_a_clear_subject(): void
    {
        Event::fake([MessageSent::class]);
        $n = $this->queued();

        $this->assertSame(1, app(AlertSender::class)->sendQueued());
        $this->assertSame(0, app(AlertSender::class)->sendQueued(), 'a sent message is not sent again');
        $this->assertSame('sent', $n->refresh()->status);
        Event::assertDispatched(MessageSent::class, fn ($e) => $e->message->getSubject() === '[FIS draw] DOWN: Database reachable');
    }

    public function test_sms_goes_to_the_sms_channel(): void
    {
        $this->queued('reminder', ['sms']);
        $this->assertSame(1, app(AlertSender::class)->sendQueued());
        $this->assertSame('sent', AlertNotification::first()->status);
    }

    public function test_a_claimed_message_is_skipped(): void
    {
        $n = $this->queued();
        AlertNotification::whereKey($n->id)->update(['status' => 'sending']); // another worker has it
        $this->assertSame(0, app(AlertSender::class)->sendQueued());
    }

    public function test_draw_replaced_alerts_every_active_recipient_on_every_channel(): void
    {
        Event::fake([MessageSent::class]);
        $this->fakeDrand();
        AlertRecipient::create(['name' => 'Support', 'email' => 'support@example.test', 'phone' => '+41790000001', 'channels' => ['email', 'sms']]);
        AlertRecipient::create(['name' => 'Off', 'email' => 'off@example.test', 'channels' => ['email'], 'active' => false]);
        $user = $this->official();
        $input = ['athletes' => $this->athletes(4)];
        $old = app(DrawService::class)->create($input, $input, $user);
        $new = app(DrawService::class)->create($input, $input, $user);

        $this->assertSame(2, app(AlertSender::class)->drawReplaced($old, $new, 'connection lost'));
        $this->assertSame(2, app(AlertSender::class)->drawReplaced($old, $new, 'connection lost'), 'no deduplication');
        Event::assertDispatched(MessageSent::class, fn ($e) => str_contains($e->message->getTextBody(), $old->id) && str_contains($e->message->getTextBody(), 'connection lost'));
    }
}
