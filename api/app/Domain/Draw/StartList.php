<?php

namespace App\Domain\Draw;

/**
 * Normalises athletes into the canonical snapshot that is hashed and drawn.
 *
 * Seeding values come from App\Domain\Draw\SeedingType. Points are decimal strings
 * with two fractional digits ("12.30"); ranks are integers. Only values that are
 * present are kept, and an athlete without any has no "seeding" key, so adding
 * a seeding type never changes the hash of an existing start list.
 */
final class StartList
{
    /** The largest start list one draw accepts. */
    public const MAX_ATHLETES = 500;

    /**
     * @param  list<array<string, mixed>>  $athletes  validated request athletes
     * @return list<array<string, mixed>> canonical athletes, sorted by FIS code
     */
    public static function normalize(array $athletes): array
    {
        self::rejectDuplicates($athletes);

        $out = [];
        foreach ($athletes as $a) {
            $seeding = [];
            foreach (SeedingType::cases() as $type) {
                $v = $a[$type->value] ?? ($a['seeding'][$type->value] ?? null);
                if ($v !== null) {
                    $seeding[$type->value] = self::normalizeValue($type, $v);
                }
            }
            ksort($seeding);
            $athlete = [
                'fis_code' => (string) $a['fis_code'],
                'name' => trim((string) $a['name']),
                'nation' => strtoupper((string) $a['nation']),
                'birth_year' => (int) $a['birth_year'],
            ];
            if ($seeding !== []) {
                $athlete['seeding'] = $seeding;
            }
            $out[] = $athlete;
        }
        usort($out, fn ($x, $y) => strcmp($x['fis_code'], $y['fis_code']));

        return $out;
    }

    /**
     * The same FIS code twice is a mistake in the list (often the same athlete with
     * two different rankings). Refuse it before anything is hashed or drawn: there
     * is no right way to pick one of the rows.
     *
     * @param  array<array-key, array<string, mixed>>  $athletes
     */
    public static function rejectDuplicates(array $athletes): void
    {
        $rows = [];
        foreach (array_values($athletes) as $i => $a) {
            $rows[(string) ($a['fis_code'] ?? '')][] = $i;
        }
        $errors = [];
        foreach ($rows as $code => $at) {
            if (count($at) > 1) {
                $list = implode(', ', array_map(fn ($i) => $i + 1, $at));
                foreach (array_slice($at, 1) as $i) {
                    $errors["athletes.$i.fis_code"] = ["FIS code $code appears more than once (athletes $list). Keep one row per athlete."];
                }
            }
        }
        if ($errors !== []) {
            throw new DrawInputException('The start list has the same FIS code more than once.', $errors);
        }
    }

    /**
     * Mistakes that do not block the draw: the same name, birth year and nation under
     * different FIS codes is probably one person entered twice, but can be two people.
     *
     * @param  iterable<array<string, mixed>>  $athletes  canonical or request athletes
     * @return list<array{code: string, fis_codes: list<string>, message: string}>
     */
    public static function warnings(iterable $athletes): array
    {
        $byPerson = [];
        foreach ($athletes as $a) {
            $name = mb_strtolower(preg_replace('/\s+/u', ' ', trim((string) ($a['name'] ?? ''))));
            $key = $name.'|'.(int) ($a['birth_year'] ?? 0).'|'.strtoupper((string) ($a['nation'] ?? ''));
            $byPerson[$key][] = (string) $a['fis_code'];
        }
        $warnings = [];
        foreach ($byPerson as $codes) {
            if (count(array_unique($codes)) > 1) {
                sort($codes, SORT_STRING);
                $warnings[] = [
                    'code' => 'possible_duplicate_person',
                    'fis_codes' => $codes,
                    'message' => 'FIS codes '.implode(', ', $codes).' have the same name, birth year and nation. Check that this is not one athlete entered twice.',
                ];
            }
        }
        usort($warnings, fn ($x, $y) => strcmp($x['fis_codes'][0], $y['fis_codes'][0]));

        return $warnings;
    }

    /**
     * Rebuilds the canonical athlete from a stored draw_results row.
     *
     * @param  array<string, mixed>|null  $seeding
     * @return array<string, mixed>
     */
    public static function fromStored(string $fisCode, string $name, string $nation, int $birthYear, ?array $seeding): array
    {
        $athlete = ['fis_code' => $fisCode, 'name' => $name, 'nation' => $nation, 'birth_year' => $birthYear];
        $seeding = array_filter($seeding ?? [], fn ($v) => $v !== null);
        if ($seeding !== []) {
            ksort($seeding);
            $athlete['seeding'] = $seeding;
        }

        return $athlete;
    }

    /** @param list<array<string, mixed>> $canonical */
    public static function hash(array $canonical): string
    {
        return CanonicalJson::hash($canonical);
    }

    /**
     * A seeding value, or null when the athlete has none of that type.
     *
     * @param  array<string, mixed>  $athlete
     */
    public static function value(array $athlete, string $type): int|string|null
    {
        return $athlete['seeding'][$type] ?? null;
    }

    private static function normalizeValue(SeedingType $type, mixed $v): int|string
    {
        if ($type->isInteger()) {
            return (int) $v;
        }

        return number_format(round((float) $v, 2), 2, '.', '');
    }

    /** Compare-ready integer for a seeding value (points in hundredths). */
    public static function sortKey(int|string|null $v): ?int
    {
        if ($v === null) {
            return null;
        }
        if (is_int($v)) {
            return $v;
        }
        [$int, $frac] = explode('.', $v) + [1 => '00'];
        $neg = str_starts_with($int, '-');

        return (int) $int * 100 + ($neg ? -1 : 1) * (int) str_pad($frac, 2, '0');
    }
}
