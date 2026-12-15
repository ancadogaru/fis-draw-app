<?php

namespace Tests\Unit\Repositories\Eloquent;

use App\Repositories\Eloquent\EloquentRuleSetRepository;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\CoversClass;
use Tests\TestCase;

#[CoversClass(EloquentRuleSetRepository::class)]
class EloquentRuleSetRepositoryTest extends TestCase
{
    use RefreshDatabase;

    private EloquentRuleSetRepository $ruleSets;

    protected function setUp(): void
    {
        parent::setUp();
        $this->ruleSets = new EloquentRuleSetRepository;
    }

    private function create(string $key, int $version): int
    {
        return $this->ruleSets->create([
            'key' => $key,
            'version' => $version,
            'name' => "$key v$version",
            'definition' => ['seeding_field' => 'fis_points', 'tie_policy' => 'fis', 'groups' => [['size' => 15]]],
            'is_example' => false,
            'published_at' => now(),
        ])->id;
    }

    public function test_find(): void
    {
        $id = $this->create('gs', 1);
        $this->assertSame('gs v1', $this->ruleSets->find($id)->name);
        $this->assertNull($this->ruleSets->find($id + 1));
    }

    public function test_find_many_keys_versions_by_id_and_skips_unknown_ids(): void
    {
        $id = $this->create('gs', 1);

        $found = $this->ruleSets->findMany([(string) $id, $id + 1]);

        $this->assertSame([$id], $found->keys()->all());
        $this->assertSame('gs v1', $found[$id]->name);
    }

    public function test_latest_version_for_update_returns_the_highest_version_of_the_key(): void
    {
        $this->create('gs', 1);
        $this->create('gs', 2);
        $this->create('sl', 5);

        $this->assertSame(2, $this->ruleSets->latestVersionForUpdate('gs')->version);
        $this->assertNull($this->ruleSets->latestVersionForUpdate('dh'));
    }

    public function test_all_is_ordered_by_key_then_newest_version(): void
    {
        $this->create('sl', 1);
        $this->create('gs', 1);
        $this->create('gs', 2);

        $this->assertSame(['gs v2', 'gs v1', 'sl v1'], $this->ruleSets->all()->pluck('name')->all());
    }
}
