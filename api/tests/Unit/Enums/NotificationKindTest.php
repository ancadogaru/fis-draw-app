<?php

namespace Tests\Unit\Enums;

use App\Enums\NotificationKind;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(NotificationKind::class)]
class NotificationKindTest extends TestCase
{
    public function test_headlines(): void
    {
        $this->assertSame('DOWN', NotificationKind::Opened->headline());
        $this->assertSame('RESOLVED', NotificationKind::Resolved->headline());
        $this->assertSame('STILL DOWN', NotificationKind::Reminder->headline());
    }
}
