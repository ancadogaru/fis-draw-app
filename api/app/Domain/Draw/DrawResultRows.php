<?php

namespace App\Domain\Draw;

/**
 * The draw_results rows of a draw: each drawn position joined with the athlete's
 * canonical data, and the athlete as sent echoed back in "input".
 */
final class DrawResultRows
{
    /**
     * @param  list<array<string, mixed>>  $drawnResults  the engine's results
     * @param  list<array<string, mixed>>  $canonical  canonical athletes
     * @param  list<array<string, mixed>>  $rawAthletes  athletes as sent
     * @return list<array<string, mixed>>
     */
    public static function from(array $drawnResults, array $canonical, array $rawAthletes): array
    {
        $byCode = array_column($canonical, null, 'fis_code');
        $raw = [];
        foreach ($rawAthletes as $athlete) {
            $raw[(string) $athlete['fis_code']] = $athlete;
        }

        return array_map(function ($result) use ($byCode, $raw) {
            $athleteRow = $byCode[$result['fis_code']];

            return [
                'fis_code' => $result['fis_code'],
                'name' => $athleteRow['name'],
                'birth_year' => $athleteRow['birth_year'],
                'nation' => $athleteRow['nation'],
                'seeding' => json_encode((object) ($athleteRow['seeding'] ?? [])),
                'input' => json_encode($raw[$result['fis_code']] ?? $athleteRow),
                'rank' => $result['rank'],
                'seeded' => $result['seeded'],
                'group_index' => $result['group'],
                'position_in_group' => $result['position_in_group'],
                'start_order' => $result['start_order'],
            ];
        }, $drawnResults);
    }
}
