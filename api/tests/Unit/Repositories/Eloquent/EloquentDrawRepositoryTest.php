<?php

namespace Tests\Unit\Repositories\Eloquent;

use App\Domain\Draw\DrawStatus;
use App\Models\Draw;
use App\Models\User;
use App\Repositories\Eloquent\EloquentDrawRepository;
use App\Services\DrawService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\CoversClass;
use Tests\TestCase;

#[CoversClass(EloquentDrawRepository::class)]
class EloquentDrawRepositoryTest extends TestCase
{
    use RefreshDatabase;

    private EloquentDrawRepository $draws;

    private User $delegate;

    protected function setUp(): void
    {
        parent::setUp();
        $this->fakeDrand();
        $this->delegate = $this->official();
        $this->draws = new EloquentDrawRepository;
    }

    /** @param  array<string, mixed>  $input */
    private function draw(array $input = [], ?string $key = null): Draw
    {
        $input += ['athletes' => $this->athletes(5)];

        return app(DrawService::class)->create($input, $input, $this->delegate, $key);
    }

    public function test_find_loads_results_and_accepts_upper_case_ids(): void
    {
        $draw = $this->draw();

        $found = $this->draws->find(strtoupper($draw->id));
        $this->assertSame($draw->id, $found->id);
        $this->assertCount(5, $found->results);
        $this->assertNull($this->draws->find('nope'));
    }

    public function test_find_many_keys_draws_by_id_and_skips_unknown_ids(): void
    {
        $first = $this->draw();
        $second = $this->draw();

        $found = $this->draws->findMany([$first->id, $second->id, 'unknown']);

        $this->assertEqualsCanonicalizing([$first->id, $second->id], $found->keys()->all());
    }

    public function test_find_by_idempotency_key_is_per_user(): void
    {
        $draw = $this->draw([], 'key-1');

        $this->assertSame($draw->id, $this->draws->findByIdempotencyKey($this->delegate->id, 'key-1')->id);
        $this->assertNull($this->draws->findByIdempotencyKey($this->delegate->id + 1, 'key-1'));
    }

    public function test_acknowledge_and_supersede_flags(): void
    {
        $draw = $this->draw();
        $this->assertFalse($this->draws->isAcknowledged($draw->id));

        $this->draws->markAcknowledged($draw->id);
        $this->assertTrue($this->draws->isAcknowledged($draw->id));

        $this->draws->markSuperseded($draw->id);
        $this->assertSame(DrawStatus::Superseded, $this->draws->findForUpdate($draw->id)->status);
    }

    public function test_superseded_by_names_the_replacing_draw(): void
    {
        $old = $this->draw(['mode' => 'official', 'competition' => ['codex' => '1234']]);
        $input = ['athletes' => $this->athletes(5), 'mode' => 'official', 'competition' => ['codex' => '1234']];
        $new = app(DrawService::class)->create($input, $input, $this->delegate, null,
            ['draw_id' => $old->id, 'reason' => '[start_list_error] wrong athlete'],
        );

        $this->assertSame($new->id, $this->draws->supersededBy($old->id));
        $this->assertNull($this->draws->supersededBy($new->id));
    }

    public function test_official_draw_for_is_per_codex_and_season(): void
    {
        $draw = $this->draw(['mode' => 'official', 'competition' => ['codex' => '1234']]);

        $this->assertSame($draw->id, $this->draws->officialDrawFor(['codex' => '1234'], now())->id);
        $this->assertNull($this->draws->officialDrawFor(['codex' => '9999'], now()));
        $this->assertNull($this->draws->officialDrawFor(['codex' => '1234'], now()->addYear()));
    }

    public function test_paginate_hides_test_and_unconfirmed_draws_from_the_public(): void
    {
        $this->draw(['mode' => 'test']);
        $confirmed = $this->draw(['mode' => 'official', 'competition' => ['codex' => '1']]);
        $this->draws->markAcknowledged($confirmed->id);
        $this->draw(['mode' => 'official', 'competition' => ['codex' => '2']]);

        $this->assertSame([$confirmed->id], collect($this->draws->paginate([], true, 25)->items())->pluck('id')->all());
        $this->assertSame(3, $this->draws->paginate([], false, 25)->total());
        $this->assertSame(1, $this->draws->paginate(['mode' => 'test'], false, 25)->total());
        $this->assertSame(1, $this->draws->paginate(['codex' => '2'], false, 25)->total());
        $this->assertSame(5, collect($this->draws->paginate([], false, 25)->items())->first()?->results_count);
    }
}
