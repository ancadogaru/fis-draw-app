<?php

namespace Tests\Unit\Repositories\Eloquent;

use App\Domain\Draw\FailureStage;
use App\Models\DrawFailure;
use App\Repositories\Eloquent\EloquentDrawFailureRepository;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\CoversClass;
use Tests\TestCase;

#[CoversClass(EloquentDrawFailureRepository::class)]
class EloquentDrawFailureRepositoryTest extends TestCase
{
    use RefreshDatabase;

    private EloquentDrawFailureRepository $failures;

    protected function setUp(): void
    {
        parent::setUp();
        $this->failures = new EloquentDrawFailureRepository;
    }

    /** @return array<string, mixed> */
    private function row(string $mode, string $occurredAt): array
    {
        return ['id' => strtolower((string) Str::ulid()), 'occurred_at' => $occurredAt, 'stage' => FailureStage::Persist->value, 'mode' => $mode, 'error_class' => 'E', 'message' => 'm'];
    }

    public function test_create_if_missing_does_not_duplicate(): void
    {
        $row = $this->row('official', now()->format('Y-m-d H:i:s.u'));
        $this->failures->createIfMissing($row);
        $this->failures->createIfMissing($row);

        $this->assertSame(1, DrawFailure::count());
    }

    public function test_count_official_since_ignores_test_draws_and_older_failures(): void
    {
        $this->failures->create($this->row('official', now()->subMinutes(2)->format('Y-m-d H:i:s.u')));
        $this->failures->create($this->row('test', now()->subMinutes(2)->format('Y-m-d H:i:s.u')));
        $this->failures->create($this->row('official', now()->subHour()->format('Y-m-d H:i:s.u')));

        $this->assertSame(1, $this->failures->countOfficialSince(now()->subMinutes(10)));
    }

    public function test_latest_is_newest_first_and_limited(): void
    {
        $old = $this->row('official', now()->subHour()->format('Y-m-d H:i:s.u'));
        $new = $this->row('official', now()->format('Y-m-d H:i:s.u'));
        $this->failures->create($old);
        $this->failures->create($new);

        $this->assertSame([$new['id']], $this->failures->latest(1)->pluck('id')->all());
    }
}
