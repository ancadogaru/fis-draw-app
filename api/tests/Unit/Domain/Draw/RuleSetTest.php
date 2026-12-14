<?php

namespace Tests\Unit\Domain\Draw;

use App\Domain\Draw\DrawInputException;
use App\Domain\Draw\RuleSet;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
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

    public function test_missing_values_take_their_defaults(): void
    {
        $rules = RuleSet::resolve(['seeding_field' => null, 'seeding_order' => null, 'tie_policy' => null, 'groups' => [['from' => 1, 'to' => null]]], null);
        $this->assertSame(['fis_points', 'asc', 'fis', 'random'], [$rules['seeding_field'], $rules['seeding_order'], $rules['tie_policy'], $rules['groups'][0]['order']]);
    }

    /** @return array<string, array{array<string, mixed>, string, string}> */
    public static function unknownValues(): array
    {
        return [
            'seeding field' => [['seeding_field' => 'shoe_size'], 'rule_set.seeding_field', 'Unknown seeding field shoe_size.'],
            'seeding order' => [['seeding_order' => 'sideways'], 'rule_set.seeding_order', 'Unknown seeding order sideways.'],
            'tie policy' => [['tie_policy' => 'coin_flip'], 'rule_set.tie_policy', 'Unknown tie policy coin_flip.'],
            'group order' => [['groups' => [['from' => 1, 'to' => null, 'order' => 'alphabetical']]], 'groups.0.order', 'Unknown order alphabetical.'],
            'a number for a text value' => [['tie_policy' => 7], 'rule_set.tie_policy', 'Unknown tie policy 7.'],
            'a list for a text value' => [['seeding_order' => ['asc']], 'rule_set.seeding_order', 'Unknown seeding order ["asc"].'],
            'wrong case' => [['seeding_order' => 'ASC'], 'rule_set.seeding_order', 'Unknown seeding order ASC.'],
        ];
    }

    /** @param  array<string, mixed>  $ruleSet */
    #[DataProvider('unknownValues')]
    public function test_an_unknown_value_is_refused_naming_the_field(array $ruleSet, string $field, string $message): void
    {
        try {
            RuleSet::resolve($ruleSet, null);
            $this->fail('Expected a refusal.');
        } catch (DrawInputException $exception) {
            $this->assertSame($message, $exception->getMessage());
            $this->assertArrayHasKey($field, $exception->errors);
            $this->assertStringStartsWith('Must be one of: ', $exception->errors[$field][0]);
        }
    }

    public function test_check_accepts_a_resolved_rule_set(): void
    {
        RuleSet::check(RuleSet::resolve(['seeding_field' => 'rank', 'tie_policy' => 'draw_tie'], [['from' => 1, 'to' => 3, 'order' => 'reverse_seeding']]));
        $this->addToAssertionCount(1);
    }

    /** @return array<string, array{string}> */
    public static function requiredFields(): array
    {
        return ['seeding field' => ['seeding_field'], 'seeding order' => ['seeding_order'], 'tie policy' => ['tie_policy'], 'groups' => ['groups'], 'version' => ['version']];
    }

    #[DataProvider('requiredFields')]
    public function test_check_refuses_a_rule_set_missing_a_field(string $key): void
    {
        $rules = RuleSet::resolve(null, null);
        unset($rules[$key]);
        try {
            RuleSet::check($rules);
            $this->fail('Expected a refusal.');
        } catch (DrawInputException $exception) {
            $this->assertSame('The rule set is incomplete or not in its resolved form.', $exception->getMessage());
            $this->assertSame(['Required.'], $exception->errors["rule_set.$key"]);
        }
    }

    public function test_check_refuses_an_unknown_value_and_a_rule_set_not_in_resolved_form(): void
    {
        $rules = RuleSet::resolve(null, null);
        try {
            RuleSet::check(['tie_policy' => 'coin_flip'] + $rules);
            $this->fail('Expected a refusal.');
        } catch (DrawInputException $exception) {
            $this->assertSame('Unknown tie policy coin_flip.', $exception->getMessage());
        }

        $this->expectExceptionObject(new DrawInputException('The rule set is incomplete or not in its resolved form.'));
        RuleSet::check(['unseeded' => 'first_group'] + $rules);
    }
}
