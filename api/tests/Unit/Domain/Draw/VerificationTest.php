<?php

namespace Tests\Unit\Domain\Draw;

use App\Domain\Draw\Verification;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(Verification::class)]
class VerificationTest extends TestCase
{
    public function test_the_note_names_the_randomness_source(): void
    {
        $this->assertStringContainsString('drand', Verification::Reproducible->note('drand'));
        $this->assertStringContainsString('dice', Verification::Offline->note('dice'));
        $this->assertStringContainsString('paper protocol', Verification::Manual->note(null));
    }
}
