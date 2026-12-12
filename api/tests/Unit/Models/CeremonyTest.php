<?php

namespace Tests\Unit\Models;

use App\Models\Ceremony;
use PHPUnit\Framework\Attributes\CoversClass;
use Tests\TestCase;

#[CoversClass(Ceremony::class)]
class CeremonyTest extends TestCase
{
    public function test_window_expired_only_for_an_open_ceremony_past_its_close(): void
    {
        $open = new Ceremony(['status' => 'open', 'window_closes_at' => now()->subSecond()]);
        $running = new Ceremony(['status' => 'open', 'window_closes_at' => now()->addMinute()]);
        $pressed = new Ceremony(['status' => 'pressed', 'window_closes_at' => now()->subMinute()]);

        $this->assertTrue($open->windowExpired());
        $this->assertFalse($running->windowExpired());
        $this->assertFalse($pressed->windowExpired());
    }

    public function test_the_secret_is_hidden_from_serialisation(): void
    {
        $c = new Ceremony(['server_secret' => 'abc', 'mode' => 'test']);
        $this->assertArrayNotHasKey('server_secret', $c->toArray());
        $this->assertTrue($c->isTest());
    }
}
