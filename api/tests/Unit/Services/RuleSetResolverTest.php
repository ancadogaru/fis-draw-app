<?php

namespace Tests\Unit\Services;

use App\Domain\Draw\DrawInputException;
use App\Models\RuleSetVersion;
use App\Services\RuleSetResolver;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\CoversClass;
use Tests\TestCase;

#[CoversClass(RuleSetResolver::class)]
class RuleSetResolverTest extends TestCase
{
    use RefreshDatabase;

    private function stored(): RuleSetVersion
    {
        return RuleSetVersion::create(['key' => 'k', 'version' => 2, 'name' => 'Stored', 'published_at' => now(), 'definition' => [
            'seeding_field' => 'wcsl_points',
            'tie_policy' => 'draw_tie',
            'groups' => [['from' => 1, 'to' => 4], ['from' => 5, 'to' => null]],
        ]]);
    }

    public function test_without_input_uses_the_default_groups(): void
    {
        $this->assertSame(7, app(RuleSetResolver::class)->resolve([])['groups'][0]['to']);
    }

    public function test_a_stored_rule_set_is_used_and_named_with_its_version(): void
    {
        $rules = app(RuleSetResolver::class)->resolve(['rule_set_id' => $this->stored()->id]);
        $this->assertSame('Stored v2', $rules['name']);
        $this->assertSame('wcsl_points', $rules['seeding_field']);
        $this->assertSame('draw_tie', $rules['tie_policy']);
    }

    public function test_inline_rule_set_and_top_level_groups_override_the_stored_one(): void
    {
        $rules = app(RuleSetResolver::class)->resolve([
            'rule_set_id' => $this->stored()->id,
            'rule_set' => ['tie_policy' => 'reject'],
            'groups' => [['from' => 1, 'to' => null]],
        ]);
        $this->assertSame('reject', $rules['tie_policy']);
        $this->assertCount(1, $rules['groups']);
    }

    public function test_unknown_rule_set_id_is_an_input_error(): void
    {
        $this->expectException(DrawInputException::class);
        app(RuleSetResolver::class)->resolve(['rule_set_id' => 999]);
    }
}
