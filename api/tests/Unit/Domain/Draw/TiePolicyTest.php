<?php

namespace Tests\Unit\Domain\Draw;

use App\Domain\Draw\TiePolicy;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(TiePolicy::class)]
class TiePolicyTest extends TestCase
{
    public function test_fis_and_draw_tie_shuffle_tied_athletes(): void
    {
        $this->assertTrue(TiePolicy::Fis->shufflesTies());
        $this->assertTrue(TiePolicy::DrawTie->shufflesTies());
        $this->assertFalse(TiePolicy::ExtendGroup->shufflesTies());
        $this->assertFalse(TiePolicy::Reject->shufflesTies());
    }
}
