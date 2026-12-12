<?php

namespace Tests\Unit\Models\Concerns;

use App\Models\Concerns\Immutable;
use App\Models\RuleSetVersion;
use Illuminate\Foundation\Testing\RefreshDatabase;
use LogicException;
use PHPUnit\Framework\Attributes\CoversTrait;
use Tests\TestCase;

#[CoversTrait(Immutable::class)]
class ImmutableTest extends TestCase
{
    use RefreshDatabase;

    private function ruleSet(): RuleSetVersion
    {
        return RuleSetVersion::create(['key' => 'k', 'version' => 1, 'name' => 'n', 'definition' => ['groups' => []], 'published_at' => now()]);
    }

    public function test_refuses_updates(): void
    {
        $rs = $this->ruleSet();
        $rs->name = 'changed';
        $this->expectException(LogicException::class);
        $rs->save();
    }

    public function test_refuses_deletes(): void
    {
        $rs = $this->ruleSet();
        $this->expectException(LogicException::class);
        $rs->delete();
    }
}
