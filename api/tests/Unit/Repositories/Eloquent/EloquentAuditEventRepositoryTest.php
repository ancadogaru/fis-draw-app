<?php

namespace Tests\Unit\Repositories\Eloquent;

use App\Repositories\Eloquent\EloquentAuditEventRepository;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\CoversClass;
use Tests\TestCase;

#[CoversClass(EloquentAuditEventRepository::class)]
class EloquentAuditEventRepositoryTest extends TestCase
{
    use RefreshDatabase;

    private EloquentAuditEventRepository $events;

    protected function setUp(): void
    {
        parent::setUp();
        $this->events = new EloquentAuditEventRepository;
    }

    private function append(?string $actor, string $hash): void
    {
        $this->events->append([
            'occurred_at' => now()->format('Y-m-d H:i:s.u'),
            'actor_label' => $actor,
            'action' => 'test.event',
            'prev_hash' => str_repeat('0', 64),
            'row_hash' => $hash,
        ]);
    }

    public function test_head_is_the_hash_of_the_last_row(): void
    {
        $this->assertNull($this->events->head());
        $this->append('a@x.test', str_repeat('a', 64));
        $this->append('b@x.test', str_repeat('b', 64));

        $this->assertSame(str_repeat('b', 64), $this->events->head());
        $this->assertSame(str_repeat('b', 64), $this->events->headForUpdate());
    }

    public function test_cursor_walks_oldest_first_and_count_counts(): void
    {
        $this->append('a@x.test', str_repeat('a', 64));
        $this->append('b@x.test', str_repeat('b', 64));

        $this->assertSame([str_repeat('a', 64), str_repeat('b', 64)], collect($this->events->cursor())->pluck('row_hash')->all());
        $this->assertSame(2, $this->events->count());
    }

    public function test_paginate_filters_by_actor_and_system_means_no_actor(): void
    {
        $this->append('a@x.test', str_repeat('a', 64));
        $this->append(null, str_repeat('b', 64));
        $this->append('a@x.test', str_repeat('c', 64));

        $this->assertSame(3, $this->events->paginate(null, 25)->total());
        $this->assertSame(2, $this->events->paginate('a@x.test', 25)->total());
        $this->assertSame(1, $this->events->paginate('system', 25)->total());
        $this->assertSame(str_repeat('c', 64), collect($this->events->paginate(null, 1)->items())->first()?->row_hash);
    }

    public function test_actors_lists_everyone_with_their_event_count(): void
    {
        $this->append('b@x.test', str_repeat('a', 64));
        $this->append(null, str_repeat('b', 64));
        $this->append('b@x.test', str_repeat('c', 64));

        $this->assertSame([
            ['actor' => 'b@x.test', 'events' => 2],
            ['actor' => 'system', 'events' => 1],
        ], $this->events->actors());
    }
}
