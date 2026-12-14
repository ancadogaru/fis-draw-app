<?php

namespace App\Console\Commands;

use App\Domain\Draw\CanonicalJson;
use App\Domain\Draw\DrawEngine;
use App\Domain\Draw\GroupOrder;
use App\Domain\Draw\RuleSet;
use App\Domain\Draw\Seed;
use App\Domain\Draw\StartList;
use App\Domain\Draw\TiePolicy;
use Illuminate\Console\Command;

/**
 * Writes spec/test-vectors.json: inputs and expected outputs that the PHP API,
 * the TypeScript draw-core package and the Python verifier must all reproduce.
 * Regenerating must never change an existing vector; a change means the algorithm changed.
 */
class GenerateTestVectors extends Command
{
    protected $signature = 'draw:test-vectors {--path=}';

    protected $description = 'Regenerate the cross-language test vectors in spec/';

    public function handle(DrawEngine $engine): int
    {
        $path = $this->option('path') ?: base_path('../spec/test-vectors.json');
        $vectors = [];
        foreach (self::cases() as $case) {
            $vectors[] = self::compute($engine, $case);
        }
        file_put_contents($path, json_encode([
            'algorithm' => DrawEngine::ALGORITHM,
            'vectors' => $vectors,
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)."\n");
        $this->info('Wrote '.count($vectors)." vectors to $path");

        return self::SUCCESS;
    }

    /**
     * @param  array<string, mixed>  $case
     * @return array<string, mixed>
     */
    public static function compute(DrawEngine $engine, array $case): array
    {
        $athletes = StartList::normalize($case['athletes']);
        $ruleSet = RuleSet::resolve($case['rule_set'] ?? null, $case['groups'] ?? null);
        $slh = StartList::hash($athletes);
        $rsh = CanonicalJson::hash($ruleSet);
        $randomness = $case['external']['dice'] ?? null
            ? Seed::diceRandomness($case['external']['dice'])
            : $case['external']['randomness'];
        $seed = Seed::compute($slh, $rsh, $randomness, $case['external']['round']);
        $drawn = $engine->draw($athletes, $ruleSet, $seed);

        return $case + ['expected' => [
            'start_list_canonical' => CanonicalJson::encode($athletes),
            'start_list_hash' => $slh,
            'rule_set' => $ruleSet,
            'rule_set_hash' => $rsh,
            'external_randomness' => $randomness,
            'seed' => $seed,
            'start_order' => array_column($drawn['results'], 'fis_code'),
            'groups' => $drawn['groups'],
        ]];
    }

    /** @return list<array<string, mixed>> */
    public static function cases(): array
    {
        $athletes = fn (int $count, callable $points) => array_map(fn ($index) => [
            'fis_code' => (string) (6530100 + $index * 7),
            'name' => 'ATHLETE '.chr(65 + $index % 26).$index,
            'birth_year' => 1995 + $index % 10,
            'nation' => ['AUT', 'SUI', 'NOR', 'FRA', 'ITA'][$index % 5],
        ] + $points($index), range(0, $count - 1));

        $rand = fn (int $number) => hash('sha256', "vector-randomness-$number");

        return [
            [
                'name' => 'brief example groups 1-7, 8-15, rest; 20 athletes, FIS points',
                'athletes' => $athletes(20, fn ($index) => ['fis_points' => round(3.5 + $index * 2.25, 2)]),
                'external' => ['source' => 'drand', 'round' => 12345678, 'randomness' => $rand(1)],
            ],
            [
                'name' => 'tie on the 7/8 boundary, tie_policy fis extends group 1 to 8',
                'athletes' => $athletes(12, fn ($index) => ['fis_points' => $index >= 6 && $index <= 7 ? 15.0 : round(1 + $index * 2, 2)]),
                'external' => ['source' => 'drand', 'round' => 20000001, 'randomness' => $rand(2)],
            ],
            [
                'name' => 'WCSL points (higher is better), FIS points break ties, unseeded athletes last',
                'athletes' => $athletes(18, fn ($index) => [
                    'wcsl_points' => $index < 14 ? [900, 640, 640, 500, 420, 420, 420, 300, 250, 200, 180, 150, 90, 40][$index] : null,
                    'fis_points' => round(5 + ($index * 37) % 11, 2),
                ]),
                'rule_set' => ['name' => 'WCSL example', 'seeding_field' => 'wcsl_points', 'tie_policy' => TiePolicy::Fis->value],
                'external' => ['source' => 'drand', 'round' => 30000003, 'randomness' => $rand(3)],
            ],
            [
                'name' => 'custom groups 1-5 random, 6-10 random, rest by seeding; draw_tie policy',
                'athletes' => $athletes(14, fn ($index) => ['fis_points' => [2, 4, 6, 8, 10, 10, 12, 14, 16, 18, 20, 22, 24, 26][$index]]),
                'groups' => [
                    ['from' => 1, 'to' => 5, 'order' => GroupOrder::Random->value],
                    ['from' => 6, 'to' => 10, 'order' => GroupOrder::Random->value],
                    ['from' => 11, 'to' => null, 'order' => GroupOrder::BySeeding->value],
                ],
                'rule_set' => ['tie_policy' => TiePolicy::DrawTie->value],
                'external' => ['source' => 'drand', 'round' => 40000004, 'randomness' => $rand(4)],
            ],
            [
                'name' => 'offline draw: six-sided dice rolls as the external randomness, no seeding at all',
                'athletes' => $athletes(9, fn ($index) => []),
                'external' => ['source' => 'dice', 'round' => 0, 'dice' => '316254162534126'],
            ],
        ];
    }
}
