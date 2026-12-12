<?php

namespace App\Domain\Draw;

/**
 * Normalises athletes into the canonical snapshot that is hashed and drawn.
 *
 * Seeding points are stored as decimal strings with two fractional digits
 * ("12.30"); rank is an integer. Missing values are null.
 */
final class StartList
{
    public const SEEDING_FIELDS = ['fis_points', 'wc_points', 'wcsl_points', 'rank'];

    /**
     * @param  list<array<string, mixed>>  $athletes  validated request athletes
     * @return list<array<string, mixed>> canonical athletes, sorted by FIS code
     */
    public static function normalize(array $athletes): array
    {
        $out = [];
        foreach ($athletes as $a) {
            $seeding = [];
            foreach (self::SEEDING_FIELDS as $field) {
                $v = $a[$field] ?? ($a['seeding'][$field] ?? null);
                $seeding[$field] = $v === null ? null : self::normalizeValue($field, $v);
            }
            $out[] = [
                'fis_code' => (string) $a['fis_code'],
                'name' => trim((string) $a['name']),
                'nation' => strtoupper((string) $a['nation']),
                'birth_year' => (int) $a['birth_year'],
                'seeding' => $seeding,
            ];
        }
        usort($out, fn ($x, $y) => strcmp($x['fis_code'], $y['fis_code']));

        return $out;
    }

    /** @param list<array<string, mixed>> $canonical */
    public static function hash(array $canonical): string
    {
        return CanonicalJson::hash($canonical);
    }

    private static function normalizeValue(string $field, mixed $v): int|string
    {
        if ($field === 'rank') {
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
