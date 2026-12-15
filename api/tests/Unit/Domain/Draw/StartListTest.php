<?php

namespace Tests\Unit\Domain\Draw;

use App\Domain\Draw\CanonicalJson;
use App\Domain\Draw\DrawInputException;
use App\Domain\Draw\StartList;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(StartList::class)]
class StartListTest extends TestCase
{
    public function test_normalises_fields_and_sorts_by_fis_code(): void
    {
        $out = StartList::normalize([
            ['fis_code' => 6540002, 'name' => '  B  ', 'nation' => 'aut', 'birth_year' => '2001', 'fis_points' => 12.3],
            ['fis_code' => '6540001', 'name' => 'A', 'nation' => 'SUI', 'birth_year' => 2000, 'rank' => '4'],
        ]);

        $this->assertSame([
            ['fis_code' => '6540001', 'name' => 'A', 'nation' => 'SUI', 'birth_year' => 2000, 'seeding' => ['rank' => 4]],
            ['fis_code' => '6540002', 'name' => 'B', 'nation' => 'AUT', 'birth_year' => 2001, 'seeding' => ['fis_points' => '12.30']],
        ], $out);
    }

    public function test_points_are_two_decimal_strings_rounded_half_away_from_zero(): void
    {
        $out = StartList::normalize([['fis_code' => '1', 'name' => 'A', 'nation' => 'SUI', 'birth_year' => 2000, 'fis_points' => 0.125, 'wc_points' => 400]]);
        $this->assertSame(['fis_points' => '0.13', 'wc_points' => '400.00'], $out[0]['seeding']);
    }

    public function test_seeding_can_be_nested_and_a_flat_field_wins(): void
    {
        $out = StartList::normalize([[
            'fis_code' => '1',
            'name' => 'A',
            'nation' => 'SUI',
            'birth_year' => 2000,
            'fis_points' => 5,
            'seeding' => ['fis_points' => 9, 'wcsl_points' => 120],
        ]]);
        $this->assertSame(['fis_points' => '5.00', 'wcsl_points' => '120.00'], $out[0]['seeding']);
    }

    public function test_an_athlete_without_values_has_no_seeding_key(): void
    {
        $out = StartList::normalize([['fis_code' => '1', 'name' => 'A', 'nation' => 'SUI', 'birth_year' => 2000, 'fis_points' => null]]);
        $this->assertArrayNotHasKey('seeding', $out[0]);
    }

    public function test_only_present_values_are_hashed_so_new_seeding_types_keep_old_hashes(): void
    {
        $athletes = [['fis_code' => '1', 'name' => 'A', 'nation' => 'SUI', 'birth_year' => 2000, 'fis_points' => 1]];
        $expected = CanonicalJson::hash([['birth_year' => 2000, 'fis_code' => '1', 'name' => 'A', 'nation' => 'SUI', 'seeding' => ['fis_points' => '1.00']]]);
        $this->assertSame($expected, StartList::hash(StartList::normalize($athletes)));
    }

    public function test_from_stored_rebuilds_the_canonical_athlete(): void
    {
        $canonical = StartList::normalize([['fis_code' => '1', 'name' => 'A', 'nation' => 'SUI', 'birth_year' => 2000, 'wc_points' => 3, 'fis_points' => 1]]);
        $this->assertSame($canonical[0], StartList::fromStored('1', 'A', 'SUI', 2000, ['wc_points' => '3.00', 'fis_points' => '1.00']));
        $this->assertSame(['fis_code' => '2', 'name' => 'B', 'nation' => 'AUT', 'birth_year' => 1999], StartList::fromStored('2', 'B', 'AUT', 1999, []));
        $this->assertArrayNotHasKey('seeding', StartList::fromStored('2', 'B', 'AUT', 1999, null));
    }

    public function test_value_and_sort_key(): void
    {
        $athlete = ['seeding' => ['fis_points' => '12.30', 'rank' => 3]];
        $this->assertSame('12.30', StartList::value($athlete, 'fis_points'));
        $this->assertNull(StartList::value($athlete, 'wc_points'));
        $this->assertNull(StartList::value([], 'fis_points'));

        $this->assertSame(1230, StartList::sortKey('12.30'));
        $this->assertSame(5, StartList::sortKey('0.05'));
        $this->assertSame(3, StartList::sortKey(3));
        $this->assertNull(StartList::sortKey(null));
    }

    public function test_the_same_fis_code_twice_is_refused_naming_both_rows(): void
    {
        $first = ['fis_code' => '6545810', 'name' => 'A', 'nation' => 'USA', 'birth_year' => 2003, 'fis_points' => 0.73];
        $second = ['fis_code' => '6558648', 'name' => 'B', 'nation' => 'USA', 'birth_year' => 2002];

        try {
            StartList::normalize([$first, $second, ['fis_points' => 12.5] + $first]);
            $this->fail('Expected a DrawInputException.');
        } catch (DrawInputException $exception) {
            $this->assertSame(['athletes.2.fis_code' => ['FIS code 6545810 appears more than once (athletes 1, 3). Keep one row per athlete.']], $exception->errors);
        }
    }

    public function test_each_repeated_code_gets_one_error_naming_every_row(): void
    {
        $athlete = ['name' => 'A', 'nation' => 'USA', 'birth_year' => 2003];
        $codes = ['1', '2', '1', '3', '2', '1'];
        try {
            StartList::normalize(array_map(fn ($code) => ['fis_code' => $code] + $athlete, $codes));
            $this->fail('Expected a DrawInputException.');
        } catch (DrawInputException $exception) {
            $this->assertSame([
                'athletes.2.fis_code' => ['FIS code 1 appears more than once (athletes 1, 3, 6). Keep one row per athlete.'],
                'athletes.4.fis_code' => ['FIS code 2 appears more than once (athletes 2, 5). Keep one row per athlete.'],
            ], $exception->errors);
        }
    }

    public function test_different_fis_codes_with_equal_values_are_a_tie_not_a_duplicate(): void
    {
        $first = ['fis_code' => '1', 'name' => 'A', 'nation' => 'USA', 'birth_year' => 2003, 'fis_points' => 5];
        $this->assertCount(2, StartList::normalize([$first, ['fis_code' => '2'] + $first]));
    }

    public function test_the_same_person_under_two_fis_codes_is_a_warning_not_an_error(): void
    {
        $first = ['fis_code' => '6545810', 'name' => 'BRENNER Lukas', 'nation' => 'USA', 'birth_year' => 2003];
        $athletes = [$first, ['fis_code' => '6599999', 'name' => ' brenner  lukas ', 'nation' => 'usa'] + $first,
            ['fis_code' => '6500001', 'name' => 'BRENNER Lukas', 'nation' => 'USA', 'birth_year' => 2004]];

        $this->assertCount(3, StartList::normalize($athletes));
        $this->assertSame([[
            'code' => 'possible_duplicate_person',
            'fis_codes' => ['6545810', '6599999'],
            'message' => 'FIS codes 6545810, 6599999 have the same name, birth year and nation. Check that this is not one athlete entered twice.',
        ]], StartList::warnings($athletes));
        $this->assertSame([], StartList::warnings([$first]));
    }
}
