<?php

namespace Tests\Unit\Domain\Draw;

use App\Domain\Draw\DrawMode;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use ValueError;

#[CoversClass(DrawMode::class)]
class DrawModeTest extends TestCase
{
    public function test_no_mode_means_official(): void
    {
        $this->assertSame(DrawMode::Official, DrawMode::fromInput(null));
        $this->assertSame(DrawMode::Test, DrawMode::fromInput('test'));
    }

    public function test_an_unknown_mode_is_refused(): void
    {
        $this->expectException(ValueError::class);
        DrawMode::fromInput('rehearsal');
    }
}
