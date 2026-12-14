<?php

namespace Tests\Unit\Services\RuleSets;

use App\Domain\Draw\DrawInputException;
use App\Services\RuleSets\RuleSetPublisher;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\CoversClass;
use Tests\TestCase;

#[CoversClass(RuleSetPublisher::class)]
class RuleSetPublisherTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @param  list<array<string, mixed>>  $groups
     * @return array<string, mixed>
     */
    private function data(array $groups = [['from' => 1, 'to' => 5], ['from' => 6, 'to' => null]]): array
    {
        return ['key' => 'my-rules', 'name' => 'My rules', 'sector' => 'AL', 'discipline' => 'GS',
            'definition' => ['seeding_field' => 'fis_points', 'tie_policy' => 'fis', 'groups' => $groups]];
    }

    public function test_publishes_version_one_and_audits_it(): void
    {
        [$version, $created] = app(RuleSetPublisher::class)->publish($this->data(), $this->official());
        $this->assertTrue($created);
        $this->assertSame(1, $version->version);
        $this->assertDatabaseHas('audit_events', ['action' => 'rule_set.published', 'subject_id' => (string) $version->id]);
    }

    public function test_the_same_content_again_is_not_a_new_version(): void
    {
        $publisher = app(RuleSetPublisher::class);
        [$first] = $publisher->publish($this->data(), null);
        [$again, $created] = $publisher->publish($this->data(), null);
        $this->assertFalse($created);
        $this->assertTrue($again->is($first));
    }

    public function test_changed_content_is_the_next_version(): void
    {
        $publisher = app(RuleSetPublisher::class);
        $publisher->publish($this->data(), null);
        [$version, $created] = $publisher->publish($this->data([['from' => 1, 'to' => null]]), null, true);
        $this->assertTrue($created);
        $this->assertSame(2, $version->version);
        $this->assertTrue($version->is_example);
    }

    public function test_invalid_groups_are_refused_and_nothing_is_written(): void
    {
        try {
            app(RuleSetPublisher::class)->publish($this->data([['from' => 2, 'to' => null]]), null);
            $this->fail('expected an input error');
        } catch (DrawInputException) {
            $this->assertDatabaseCount('rule_sets', 0);
        }
    }
}
