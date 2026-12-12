<?php

namespace Database\Seeders;

use App\Models\RuleSetVersion;
use Illuminate\Database\Seeder;

/**
 * Example templates only. The real rules per discipline come from FIS and are
 * still to be agreed; these show the shape and the options.
 */
class RuleSetSeeder extends Seeder
{
    public function run(): void
    {
        $templates = [
            ['key' => 'example-brief', 'name' => 'Example: brief groups 1-7, 8-15, rest (FIS points)', 'sector' => null, 'discipline' => null, 'definition' => [
                'seeding_field' => 'fis_points', 'seeding_order' => 'asc', 'tie_policy' => 'fis',
                'groups' => [['from' => 1, 'to' => 7, 'order' => 'random'], ['from' => 8, 'to' => 15, 'order' => 'random'], ['from' => 16, 'to' => null, 'order' => 'random']],
            ]],
            ['key' => 'example-al-technical', 'name' => 'Example: Alpine technical, WCSL seeding, rest by points', 'sector' => 'AL', 'discipline' => 'GS', 'definition' => [
                'seeding_field' => 'wcsl_points', 'seeding_order' => 'desc', 'tie_policy' => 'fis',
                'groups' => [['from' => 1, 'to' => 7, 'order' => 'random'], ['from' => 8, 'to' => 15, 'order' => 'random'], ['from' => 16, 'to' => null, 'order' => 'by_seeding']],
            ]],
            ['key' => 'example-single-group', 'name' => 'Example: everyone in one drawn group', 'sector' => null, 'discipline' => null, 'definition' => [
                'seeding_field' => 'fis_points', 'seeding_order' => 'asc', 'tie_policy' => 'fis',
                'groups' => [['from' => 1, 'to' => null, 'order' => 'random']],
            ]],
        ];

        foreach ($templates as $t) {
            RuleSetVersion::firstOrCreate(['key' => $t['key'], 'version' => 1], $t + ['is_example' => true, 'published_at' => now()]);
        }
    }
}
