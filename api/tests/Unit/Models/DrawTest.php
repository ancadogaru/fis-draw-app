<?php

namespace Tests\Unit\Models;

use App\Domain\Draw\DrawStatus;
use App\Models\Draw;
use App\Services\DrawService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use LogicException;
use PHPUnit\Framework\Attributes\CoversClass;
use Tests\TestCase;

#[CoversClass(Draw::class)]
class DrawTest extends TestCase
{
    use RefreshDatabase;

    private function draw(string $mode = 'official'): Draw
    {
        $this->fakeDrand();
        $input = ['athletes' => $this->athletes(4), 'mode' => $mode];

        return app(DrawService::class)->create($input, $input, $this->official());
    }

    public function test_the_only_allowed_change_is_completed_to_superseded(): void
    {
        $draw = $this->draw();
        $draw->status = DrawStatus::Superseded;
        $draw->save();
        $this->assertSame(DrawStatus::Superseded, $draw->fresh()->status);
    }

    public function test_changing_status_together_with_anything_else_is_refused(): void
    {
        $draw = $this->draw();
        $draw->status = DrawStatus::Superseded;
        $draw->seed = str_repeat('0', 64);
        $this->expectException(LogicException::class);
        $draw->save();
    }

    public function test_a_superseded_draw_cannot_change_again(): void
    {
        $draw = $this->draw();
        $draw->status = DrawStatus::Superseded;
        $draw->save();
        $draw->status = DrawStatus::Completed;
        $this->expectException(LogicException::class);
        $draw->save();
    }

    public function test_results_come_in_start_order_and_microseconds_are_kept(): void
    {
        $draw = $this->draw('test')->fresh();
        $this->assertTrue($draw->isTest());
        $this->assertSame([1, 2, 3, 4], $draw->results->pluck('start_order')->all());
        $this->assertNotSame('000000', $draw->created_at->format('u'));
    }

    public function test_acknowledged_can_go_from_false_to_true_only(): void
    {
        $draw = $this->draw();
        $draw->acknowledged = true;
        $draw->save();
        $this->assertTrue($draw->fresh()->acknowledged);

        $draw->acknowledged = false;
        $this->expectException(LogicException::class);
        $draw->save();
    }

    public function test_public_once_acknowledged_or_superseded_never_when_test(): void
    {
        $draw = $this->draw();
        $this->assertFalse($draw->isPublic());
        $this->assertTrue((clone $draw)->forceFill(['acknowledged' => true])->isPublic());
        $this->assertTrue((clone $draw)->forceFill(['status' => 'superseded'])->isPublic());
        $this->assertFalse($this->draw('test')->forceFill(['acknowledged' => true])->isPublic());
    }
}
