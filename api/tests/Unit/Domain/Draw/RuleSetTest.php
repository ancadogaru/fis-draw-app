<?php

namespace Tests\Unit\Domain\Draw;

use App\Domain\Draw\DrawInputException;
use App\Domain\Draw\RuleSet;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(RuleSet::class)]
class RuleSetTest extends TestCase
{
    public function test_defaults_are_the_brief_groups_on_fis_points(): void
    {
        $rules = RuleSet::resolve(null, null);
        $this->assertSame('fis_points', $rules['seeding_field']);
        $this->assertSame('asc', $rules['seeding_order']);
        $this->assertSame('fis', $rules['tie_policy']);
        $this->assertSame('last_group', $rules['unseeded']);
        $this->assertSame(RuleSet::DEFAULT_GROUPS, $rules['groups']);
    }

    public function test_cup_points_default_to_descending(): void
    {
        $this->assertSame('desc', RuleSet::resolve(['seeding_field' => 'wcsl_points'], null)['seeding_order']);
        $this->assertSame('asc', RuleSet::resolve(['seeding_field' => 'wcsl_points', 'seeding_order' => 'asc'], null)['seeding_order']);
    }

    public function test_top_level_groups_win_over_rule_set_groups(): void
    {
        $rules = RuleSet::resolve(['groups' => [['from' => 1, 'to' => null]]], [['from' => 1, 'to' => 4], ['from' => 5, 'to' => null]]);
        $this->assertSame(4, $rules['groups'][0]['to']);
    }

    public function test_an_open_group_is_appended_when_the_last_group_is_closed(): void
    {
        $rules = RuleSet::resolve(null, [['from' => 1, 'to' => 5]]);
        $this->assertSame([['from' => 1, 'to' => 5, 'order' => 'random'], ['from' => 6, 'to' => null, 'order' => 'random']], $rules['groups']);
    }

    public function test_from_defaults_to_the_next_rank(): void
    {
        $rules = RuleSet::resolve(null, [['to' => 3], ['to' => null]]);
        $this->assertSame(4, $rules['groups'][1]['from']);
    }

    public function test_unknown_seeding_field_is_refused(): void
    {
        $this->expectException(DrawInputException::class);
        RuleSet::resolve(['seeding_field' => 'shoe_size'], null);
    }

    public function test_non_contiguous_groups_are_refused(): void
    {
        $this->expectException(DrawInputException::class);
        RuleSet::resolve(null, [['from' => 1, 'to' => 7], ['from' => 9, 'to' => null]]);
    }

    public function test_a_group_ending_before_it_starts_is_refused(): void
    {
        $this->expectException(DrawInputException::class);
        RuleSet::resolve(null, [['from' => 1, 'to' => 0]]);
    }

    public function test_only_the_last_group_may_be_open(): void
    {
        $this->expectException(DrawInputException::class);
        RuleSet::resolve(null, [['from' => 1, 'to' => null], ['from' => 2, 'to' => null]]);
    }
}
