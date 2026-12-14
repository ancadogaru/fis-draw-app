<?php

namespace App\Http\Requests\Concerns;

use App\Domain\Draw\GroupOrder;
use App\Domain\Draw\SeedingType;
use App\Domain\Draw\SortOrder;
use App\Domain\Draw\TiePolicy;

/** The validation of a rule set definition, shared by draw requests and rule set publishing. */
trait RuleSetRules
{
    public const MAX_GROUPS = 20;

    /**
     * Groups at $prefix ("groups" or "rule_set.groups").
     *
     * @return array<string, mixed>
     */
    protected static function groupRules(string $prefix, string $presence = 'sometimes'): array
    {
        return [
            $prefix => [$presence, 'array', 'min:1', 'max:'.self::MAX_GROUPS],
            "$prefix.*.from" => ["required_with:$prefix", 'integer', 'min:1'],
            "$prefix.*.to" => ['nullable', 'integer', 'min:1'],
            "$prefix.*.order" => ['sometimes', GroupOrder::rule()],
        ];
    }

    /**
     * A rule set definition at $prefix. $presence is "sometimes" for an override, "required" for a published rule set.
     *
     * @return array<string, mixed>
     */
    protected static function ruleSetRules(string $prefix, string $presence = 'sometimes'): array
    {
        return [
            "$prefix.seeding_field" => [$presence, SeedingType::rule()],
            "$prefix.seeding_order" => ['sometimes', SortOrder::rule()],
            "$prefix.tie_policy" => [$presence, TiePolicy::rule()],
        ] + self::groupRules("$prefix.groups", $presence);
    }
}
