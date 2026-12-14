<?php

namespace App\Services;

use App\Domain\Draw\DrawInputException;
use App\Domain\Draw\RuleSet;
use App\Repositories\RuleSetRepository;

/**
 * Resolves the rules for a draw request: a stored rule set (rule_set_id), an
 * inline rule_set object, the brief's top-level groups, or the default
 * (1-7, 8-15, rest). Top-level groups always win, as the brief asks.
 */
class RuleSetResolver
{
    public function __construct(private readonly RuleSetRepository $ruleSets) {}

    /**
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    public function resolve(array $input): array
    {
        $base = $input['rule_set'] ?? null;
        if (! empty($input['rule_set_id'])) {
            $stored = $this->ruleSets->find((int) $input['rule_set_id']);
            if (! $stored) {
                throw new DrawInputException('Unknown rule set.', ['rule_set_id' => ['Not found.']]);
            }
            $base = array_merge($stored->definition, ['name' => "{$stored->name} v{$stored->version}"], $base ?? []);
        }

        return RuleSet::resolve($base, $input['groups'] ?? null);
    }
}
