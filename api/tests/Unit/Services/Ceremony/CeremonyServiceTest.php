<?php

namespace Tests\Unit\Services\Ceremony;

use App\Models\Ceremony;
use App\Models\User;
use App\Services\Ceremony\CeremonyService;
use App\Services\DrawConflict;
use App\Services\Failures\DrawFailed;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\CoversClass;
use Tests\TestCase;

#[CoversClass(CeremonyService::class)]
class CeremonyServiceTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->fakeDrand();
        config(['draw.ceremony.reveal_wait_seconds' => 0]);
        $this->user = $this->official();
    }

    private function service(): CeremonyService
    {
        return app(CeremonyService::class);
    }

    private function committed(): Ceremony
    {
        return $this->service()->create(['athletes' => $this->athletes(10)], $this->user);
    }

    public function test_create_commits_to_a_secret_without_revealing_it(): void
    {
        $c = $this->committed();
        $this->assertSame('committed', $c->status);
        $this->assertSame(hash('sha256', hex2bin($c->server_secret)), $c->commitment);
        $this->assertArrayNotHasKey('server_secret', $c->toArray());
        $this->assertDatabaseHas('audit_events', ['action' => 'ceremony.committed', 'subject_id' => $c->id]);
    }

    public function test_open_sets_the_window_and_only_once(): void
    {
        $c = $this->service()->open($this->committed(), $this->user);
        $this->assertSame('open', $c->status);
        $this->assertEqualsWithDelta(config('draw.ceremony.window_minutes'), $c->window_opens_at->diffInMinutes($c->window_closes_at), 0.001);

        $this->expectException(DrawConflict::class);
        $this->service()->open($c, $this->user);
    }

    public function test_the_press_fixes_the_next_round_and_completes_the_draw(): void
    {
        $c = $this->service()->open($this->committed(), $this->user);
        $draw = $this->service()->trigger($c, $this->user);
        $c->refresh();

        $this->assertSame('completed', $c->status);
        $this->assertSame($draw->id, $c->draw_id);
        $this->assertSame('committed', $draw->verification);
        $this->assertSame($c->drand_round, $draw->external_round);
        $this->assertSame($c->commitment, $draw->commitment);
    }

    public function test_pressing_before_the_window_opens_is_refused(): void
    {
        $this->expectException(DrawConflict::class);
        $this->service()->trigger($this->committed(), $this->user);
    }

    public function test_a_second_press_is_refused_but_a_retry_with_the_same_key_is_not(): void
    {
        $c = $this->service()->open($this->committed(), $this->user);
        $draw = $this->service()->trigger($c, $this->user, 'press-1');

        $this->assertSame($draw->id, $this->service()->trigger($c, $this->user, 'press-1')->id);
        $this->expectException(DrawConflict::class);
        $this->service()->trigger($c, $this->user, 'press-2');
    }

    public function test_drand_down_keeps_the_press_and_a_retried_reveal_uses_the_same_round(): void
    {
        $c = $this->service()->open($this->committed(), $this->user);
        $this->drandDown = true;
        try {
            $this->service()->trigger($c, $this->user);
            $this->fail('expected DrawFailed');
        } catch (DrawFailed) {
            $c->refresh();
            $this->assertSame('pressed', $c->status);
        }
        $round = $c->drand_round;

        $this->drandDown = false;
        $draw = $this->service()->reveal($c, $this->user);
        $this->assertSame($round, $draw->external_round);
    }

    public function test_expired_windows_are_abandoned_on_record(): void
    {
        $c = $this->service()->open($this->committed(), $this->user);
        $this->travel(config('draw.ceremony.window_minutes') + 1)->minutes();

        $this->assertSame(1, $this->service()->expireWindows());
        $this->assertSame('abandoned', $c->refresh()->status);
        $this->assertDatabaseHas('audit_events', ['action' => 'ceremony.abandoned', 'subject_id' => $c->id, 'actor_label' => 'system']);
        $this->assertSame(0, $this->service()->expireWindows());
    }

    public function test_a_press_after_the_window_ended_abandons_the_ceremony(): void
    {
        $c = $this->service()->open($this->committed(), $this->user);
        $this->travel(config('draw.ceremony.window_minutes') + 1)->minutes();
        try {
            $this->service()->trigger($c, $this->user);
            $this->fail('expected DrawConflict');
        } catch (DrawConflict) {
            $this->assertSame('abandoned', $c->refresh()->status);
        }
    }
}
