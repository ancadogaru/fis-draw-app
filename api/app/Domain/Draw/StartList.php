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
        foreach ($athletes as $input) {
            $seeding = [];
            foreach (SeedingType::cases() as $type) {
                $value = $input[$type->value] ?? ($input['seeding'][$type->value] ?? null);
                if ($value !== null) {
                    $seeding[$type->value] = self::normalizeValue($type, $value);
                }
            }
            ksort($seeding);
            $athlete = [
                'fis_code' => (string) $input['fis_code'],
                'name' => trim((string) $input['name']),
                'nation' => strtoupper((string) $input['nation']),
                'birth_year' => (int) $input['birth_year'],
            ];
            if ($seeding !== []) {
                $athlete['seeding'] = $seeding;
            }
            $out[] = $athlete;
        }
        usort($out, fn ($athlete1, $athlete2) => strcmp($athlete1['fis_code'], $athlete2['fis_code']));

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
        $rowsByCode = [];
        foreach (array_values($athletes) as $row => $athlete) {
            $rowsByCode[(string) ($athlete['fis_code'] ?? '')][] = $row;
        }

        $errors = [];
        foreach ($rowsByCode as $code => $rows) {
            if (count($rows) > 1) {
                $rowList = implode(', ', array_map(fn ($row) => $row + 1, $rows));
                $errors["athletes.{$rows[1]}.fis_code"] = ["FIS code $code appears more than once (athletes $rowList). Keep one row per athlete."];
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
        foreach ($athletes as $athlete) {
            $name = mb_strtolower(preg_replace('/\s+/u', ' ', trim((string) ($athlete['name'] ?? ''))));
            $key = $name.'|'.(int) ($athlete['birth_year'] ?? 0).'|'.strtoupper((string) ($athlete['nation'] ?? ''));
            $byPerson[$key][] = (string) $athlete['fis_code'];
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
        usort($warnings, fn ($warning1, $warning2) => strcmp($warning1['fis_codes'][0], $warning2['fis_codes'][0]));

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
        $seeding = array_filter($seeding ?? [], fn ($value) => $value !== null);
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

    private static function normalizeValue(SeedingType $type, mixed $value): int|string
    {
        if ($type->isInteger()) {
            return (int) $value;
        }

        return number_format(round((float) $value, 2), 2, '.', '');
    }

    /** Compare-ready integer for a seeding value (points in hundredths). */
    public static function sortKey(int|string|null $value): ?int
    {
        if ($value === null) {
            return null;
        }
        if (is_int($value)) {
            return $value;
        }
        [$int, $frac] = explode('.', $value) + [1 => '00'];
        $neg = str_starts_with($int, '-');

        return (int) $int * 100 + ($neg ? -1 : 1) * (int) str_pad($frac, 2, '0');
    }
}
