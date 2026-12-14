<?php

namespace Tests\Unit\Console\Commands;

use App\Console\Commands\LoadRuleSetFixtures;
use App\Models\RuleSetVersion;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\CoversClass;
use Tests\TestCase;

#[CoversClass(LoadRuleSetFixtures::class)]
class LoadRuleSetFixturesTest extends TestCase
{
    use RefreshDatabase;

    public function test_loads_every_committed_fixture_as_an_example(): void
    {
        $files = glob(database_path('fixtures/rule-sets/*.json'));
        $this->artisan('rule-sets:load-fixtures')->assertSuccessful();

        $this->assertCount(count($files), RuleSetVersion::all());
        $this->assertTrue(RuleSetVersion::where('key', 'example-brief')->firstOrFail()->is_example);
    }

    public function test_running_twice_publishes_nothing_new(): void
    {
        $this->artisan('rule-sets:load-fixtures')->assertSuccessful();
        $count = RuleSetVersion::count();
        $this->artisan('rule-sets:load-fixtures')->expectsOutputToContain('unchanged')->assertSuccessful();
        $this->assertSame($count, RuleSetVersion::count());
    }

    public function test_a_changed_file_becomes_a_new_version(): void
    {
        $file = tempnam(sys_get_temp_dir(), 'rs').'.json';
        $def = ['key' => 'tmp-rules', 'name' => 'Tmp', 'definition' => ['seeding_field' => 'fis_points', 'tie_policy' => 'fis', 'groups' => [['from' => 1, 'to' => null]]]];
        file_put_contents($file, json_encode($def));
        $this->artisan('rule-sets:load-fixtures', ['--path' => $file])->assertSuccessful();

        $def['definition']['groups'] = [['from' => 1, 'to' => 3], ['from' => 4, 'to' => null]];
        file_put_contents($file, json_encode($def));
        $this->artisan('rule-sets:load-fixtures', ['--path' => $file])->assertSuccessful();
        unlink($file);

        $this->assertSame([1, 2], RuleSetVersion::where('key', 'tmp-rules')->orderBy('version')->pluck('version')->all());
    }

    public function test_an_invalid_file_fails_and_is_reported(): void
    {
        $file = tempnam(sys_get_temp_dir(), 'rs').'.json';
        file_put_contents($file, json_encode(['key' => 'bad', 'name' => 'Bad', 'definition' => ['groups' => [['from' => 3, 'to' => null]]]]));
        $this->artisan('rule-sets:load-fixtures', ['--path' => $file])->assertFailed();
        unlink($file);
        $this->assertDatabaseMissing('rule_sets', ['key' => 'bad']);
    }

    public function test_a_file_with_an_unknown_tie_policy_or_sort_order_fails_and_is_reported(): void
    {
        foreach ([['tie_policy' => 'coin_flip'], ['seeding_order' => 'sideways']] as $index => $bad) {
            $file = tempnam(sys_get_temp_dir(), 'rs').'.json';
            file_put_contents($file, json_encode(['key' => "bad-$index", 'name' => 'Bad', 'definition' => $bad]));
            $this->artisan('rule-sets:load-fixtures', ['--path' => $file])->assertFailed();
            unlink($file);
            $this->assertDatabaseMissing('rule_sets', ['key' => "bad-$index"]);
        }
    }

    public function test_refused_in_production_without_force(): void
    {
        $this->app['env'] = 'production';
        $this->artisan('rule-sets:load-fixtures')->assertFailed();
        $this->assertDatabaseCount('rule_sets', 0);
    }
}
