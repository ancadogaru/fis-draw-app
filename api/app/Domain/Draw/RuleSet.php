<?php

namespace App\Domain\Draw;

/**
 * A resolved draw rule set. See docs/ALGORITHM.md for every field.
 */
final class RuleSet
{
    /** The rule set format; part of the rule set hash. */
    public const VERSION = 1;

    /** Unseeded athletes always form the last group. */
    public const UNSEEDED_LAST_GROUP = 'last_group';

    public const DEFAULT_NAME = 'Request groups';

    public const DEFAULT_GROUPS = [
        ['from' => 1, 'to' => 7, 'order' => GroupOrder::Random->value],
        ['from' => 8, 'to' => 15, 'order' => GroupOrder::Random->value],
        ['from' => 16, 'to' => null, 'order' => GroupOrder::Random->value],
    ];

    /**
     * @param  array<string, mixed>|null  $ruleSet  optional rule_set object from the request
     * @param  list<array<string, mixed>>|null  $groups  optional top-level groups (wins over rule_set.groups)
     * @return array<string, mixed>
     */
    public static function resolve(?array $ruleSet, ?array $groups): array
    {
        $ruleSet ??= [];
        $type = self::enumValue(SeedingType::class, $ruleSet, 'seeding_field', SeedingType::FisPoints);
        $order = self::enumValue(SortOrder::class, $ruleSet, 'seeding_order', $type->defaultOrder());
        $policy = self::enumValue(TiePolicy::class, $ruleSet, 'tie_policy', TiePolicy::Fis);

        $groups ??= $ruleSet['groups'] ?? self::DEFAULT_GROUPS;
        $resolvedGroups = [];
        $expected = 1;
        foreach (array_values($groups) as $index => $group) {
            $from = (int) ($group['from'] ?? $expected);
            $toRank = array_key_exists('to', $group) && $group['to'] !== null ? (int) $group['to'] : null;
            if ($from !== $expected) {
                throw new DrawInputException('Groups must be contiguous and start at rank 1.', ["groups.$index.from" => ["Expected $expected."]]);
            }
            if ($toRank !== null && $toRank < $from) {
                throw new DrawInputException('Group ends before it starts.', ["groups.$index.to" => ['Must be >= from.']]);
            }
            if ($toRank === null && $index !== count($groups) - 1) {
                throw new DrawInputException('Only the last group may be open-ended.', ["groups.$index.to" => ['Required.']]);
            }
            $groupOrder = self::enumValue(GroupOrder::class, $group, 'order', GroupOrder::Random, "groups.$index.order");
            $resolvedGroups[] = ['from' => $from, 'to' => $toRank, 'order' => $groupOrder->value];
            $expected = $toRank === null ? null : $toRank + 1;
        }
        if ($resolvedGroups === [] || end($resolvedGroups)['to'] !== null) {
            // Athletes ranked after the last defined group (and all unseeded) form a final drawn group.
            $resolvedGroups[] = ['from' => $expected ?? 1, 'to' => null, 'order' => GroupOrder::Random->value];
        }

        return [
            'version' => self::VERSION,
            'name' => (string) ($ruleSet['name'] ?? self::DEFAULT_NAME),
            'seeding_field' => $type->value,
            'seeding_order' => $order->value,
            'tie_policy' => $policy->value,
            'unseeded' => self::UNSEEDED_LAST_GROUP,
            'groups' => $resolvedGroups,
        ];
    }

    /**
     * Refuses a rule set that does not come out of resolve() unchanged: a missing field, an unknown
     * seeding field, sort order, tie policy or group order, or groups that do not fit together.
     * The engine runs this first, so a rule set read from a file or the database is refused with a
     * clear message (HTTP 422) instead of failing in the middle of a draw.
     *
     * @param  array<string, mixed>  $resolved
     */
    public static function check(array $resolved): void
    {
        $again = self::resolve($resolved, null); // DrawInputException for an unknown value
        if (CanonicalJson::hash($again) !== CanonicalJson::hash($resolved)) {
            $missing = array_values(array_diff(array_keys($again), array_keys($resolved)));
            throw new DrawInputException('The rule set is incomplete or not in its resolved form.',
                $missing === [] ? ['rule_set' => ['Differs from its resolved form.']]
                    : array_fill_keys(array_map(fn ($key) => "rule_set.$key", $missing), ['Required.']));
        }
    }

    /**
     * The enum case named by $data[$key], its default when the key is absent, or a refusal naming the field.
     *
     * @template T of \BackedEnum
     *
     * @param  class-string<T>  $enum
     * @param  array<string, mixed>  $data
     * @param  T  $default
     * @return T
     */
    private static function enumValue(string $enum, array $data, string $key, \BackedEnum $default, ?string $field = null): \BackedEnum
    {
        if (! array_key_exists($key, $data) || $data[$key] === null) {
            return $default;
        }
        $value = $data[$key];
        $case = is_string($value) || is_int($value) ? $enum::tryFrom($value) : null;

        return $case ?? throw new DrawInputException(
            sprintf('Unknown %s %s.', str_replace('_', ' ', $key), is_scalar($value) ? $value : json_encode($value)),
            [$field ?? "rule_set.$key" => ['Must be one of: '.implode(', ', array_map(fn ($option) => $option->value, $enum::cases()))]],
        );
    }
}
