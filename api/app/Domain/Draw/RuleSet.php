<?php

namespace App\Domain\Draw;

use App\Enums\SeedingType;

/**
 * A resolved draw rule set. See docs/ALGORITHM.md for every field.
 */
final class RuleSet
{
    public const ORDERS = ['random', 'by_seeding', 'reverse_seeding'];

    public const TIE_POLICIES = ['fis', 'extend_group', 'draw_tie', 'reject'];

    public const DEFAULT_GROUPS = [
        ['from' => 1, 'to' => 7, 'order' => 'random'],
        ['from' => 8, 'to' => 15, 'order' => 'random'],
        ['from' => 16, 'to' => null, 'order' => 'random'],
    ];

    /**
     * @param  array<string, mixed>|null  $ruleSet  optional rule_set object from the request
     * @param  list<array<string, mixed>>|null  $groups  optional top-level groups (wins over rule_set.groups)
     * @return array<string, mixed>
     */
    public static function resolve(?array $ruleSet, ?array $groups): array
    {
        $ruleSet ??= [];
        $field = $ruleSet['seeding_field'] ?? SeedingType::FisPoints->value;
        $type = SeedingType::tryFrom($field)
            ?? throw new DrawInputException("Unknown seeding field $field.", ['rule_set.seeding_field' => ['Must be one of: '.implode(', ', SeedingType::values())]]);
        $defaultOrder = $type->defaultOrder();

        $groups ??= $ruleSet['groups'] ?? self::DEFAULT_GROUPS;
        $resolvedGroups = [];
        $expected = 1;
        foreach (array_values($groups) as $i => $g) {
            $from = (int) ($g['from'] ?? $expected);
            $to = array_key_exists('to', $g) && $g['to'] !== null ? (int) $g['to'] : null;
            if ($from !== $expected) {
                throw new DrawInputException('Groups must be contiguous and start at rank 1.', ["groups.$i.from" => ["Expected $expected."]]);
            }
            if ($to !== null && $to < $from) {
                throw new DrawInputException('Group ends before it starts.', ["groups.$i.to" => ['Must be >= from.']]);
            }
            if ($to === null && $i !== count($groups) - 1) {
                throw new DrawInputException('Only the last group may be open-ended.', ["groups.$i.to" => ['Required.']]);
            }
            $resolvedGroups[] = ['from' => $from, 'to' => $to, 'order' => $g['order'] ?? 'random'];
            $expected = $to === null ? null : $to + 1;
        }
        if ($resolvedGroups === [] || end($resolvedGroups)['to'] !== null) {
            // Athletes ranked after the last defined group (and all unseeded) form a final drawn group.
            $resolvedGroups[] = ['from' => $expected ?? 1, 'to' => null, 'order' => 'random'];
        }

        return [
            'version' => 1,
            'name' => (string) ($ruleSet['name'] ?? 'Request groups'),
            'seeding_field' => $field,
            'seeding_order' => $ruleSet['seeding_order'] ?? $defaultOrder,
            'tie_policy' => $ruleSet['tie_policy'] ?? 'fis',
            'unseeded' => 'last_group',
            'groups' => $resolvedGroups,
        ];
    }
}
