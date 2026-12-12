<?php

namespace Tests\Unit\Services;

use App\Domain\Drand\DrandClient;
use App\Domain\Draw\DrawInputException;
use App\Domain\Draw\Seed;
use App\Models\Draw;
use App\Models\DrawFailure;
use App\Models\User;
use App\Services\DrawConflict;
use App\Services\DrawService;
use App\Services\Failures\DrawFailed;
use App\Services\IdempotencyConflict;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\CoversClass;
use Tests\TestCase;

#[CoversClass(DrawService::class)]
class DrawServiceTest extends TestCase
{
    use RefreshDatabase;

    private ?User $user = null;

    protected function setUp(): void
    {
        parent::setUp();
        $this->fakeDrand(5000);
    }

    private function create(array $input, ?string $key = null): Draw
    {
        return app(DrawService::class)->create($input, $input, $this->user ??= $this->official(), $key);
    }

    public function test_a_draw_uses_the_first_drand_round_after_the_press_and_a_committed_secret(): void
    {
        $draw = $this->create(['athletes' => $this->athletes(10)]);
        $drand = DrandClient::fromConfig();
        $round = $drand->roundAfter($draw->drawn_at->getPreciseTimestamp(6) / 1e6);

        $this->assertSame('completed', $draw->status);
        $this->assertSame('reproducible', $draw->verification);
        $this->assertSame($round, $draw->external_round);
        $this->assertGreaterThan($draw->drawn_at->getTimestamp(), $drand->roundTime($round)); // published after the press
        $this->assertSame(Seed::commitment($draw->server_secret), $draw->commitment);
        $this->assertSame(Seed::compute($draw->start_list_hash, $draw->rule_set_hash, $draw->server_secret, $draw->external_randomness, $round), $draw->seed);
        $this->assertCount(10, $draw->results);
    }

    public function test_the_same_idempotency_key_returns_the_stored_draw(): void
    {
        $input = ['athletes' => $this->athletes(5)];
        $first = $this->create($input, 'key-1');
        $again = $this->create($input, 'key-1');

        $this->assertSame($first->id, $again->id);
        $this->assertTrue($again->replayed);
        $this->assertSame(1, Draw::count());
    }

    public function test_the_same_key_with_another_body_is_a_conflict(): void
    {
        $this->create(['athletes' => $this->athletes(5)], 'key-1');
        $this->expectException(IdempotencyConflict::class);
        $this->create(['athletes' => $this->athletes(6)], 'key-1');
    }

    public function test_drand_down_records_a_failure_and_stores_no_draw(): void
    {
        $this->drandDown = true;
        try {
            $this->create(['athletes' => $this->athletes(5)]);
            $this->fail('expected DrawFailed');
        } catch (DrawFailed $e) {
            $this->assertSame('randomness', DrawFailure::findOrFail($e->failureId)->stage);
            $this->assertSame(0, Draw::count());
        }
    }

    public function test_an_undrawable_start_list_is_an_input_error_and_not_a_failure(): void
    {
        $athletes = $this->athletes(10);
        $athletes[6]['fis_points'] = $athletes[7]['fis_points'] = 17.5; // ranks 7 and 8 tie across the 1-7 boundary
        try {
            $this->create(['athletes' => $athletes, 'rule_set' => ['tie_policy' => 'reject']]);
            $this->fail('expected DrawInputException');
        } catch (DrawInputException) {
            $this->assertSame(0, DrawFailure::count());
        }
    }

    public function test_a_second_official_draw_for_a_competition_is_refused(): void
    {
        $input = ['athletes' => $this->athletes(5), 'competition' => ['codex' => '1234', 'date' => '2027-01-09']];
        $this->create($input);
        $this->expectException(DrawConflict::class);
        $this->create($input);
    }
}
