<?php

namespace Tests\Unit\Models;

use App\Models\DiceFallback;
use PHPUnit\Framework\Attributes\CoversClass;
use Tests\TestCase;

#[CoversClass(DiceFallback::class)]
class DiceFallbackTest extends TestCase
{
    public function test_open_until_used_or_expired(): void
    {
        $this->assertTrue((new DiceFallback(['expires_at' => now()->addMinute()]))->isOpen());
        $this->assertFalse((new DiceFallback(['expires_at' => now()->subMinute()]))->isOpen());
        $this->assertFalse((new DiceFallback(['expires_at' => now()->addMinute(), 'draw_id' => 'x']))->isOpen());
    }
}
