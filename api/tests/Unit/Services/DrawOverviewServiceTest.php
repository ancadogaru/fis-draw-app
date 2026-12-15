<?php

namespace Tests\Unit\Services;

use App\Models\Draw;
use App\Repositories\DrawRepository;
use App\Services\DrawOverviewService;
use Illuminate\Pagination\LengthAwarePaginator;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(DrawOverviewService::class)]
class DrawOverviewServiceTest extends TestCase
{
    private function draw(string $id): Draw
    {
        return (new Draw)->forceFill([
            'id' => $id,
            'mode' => 'official',
            'source' => 'automatic',
            'status' => 'completed',
            'acknowledged' => false,
            'verification' => 'reproducible',
            'competition' => ['name' => 'Example GS'],
            'created_at' => '2026-12-01 10:00:00',
            'drawn_at' => '2026-12-01 10:00:00',
            'results_count' => 5,
            'supersedes_draw_id' => null,
        ]);
    }

    public function test_lists_rows_and_page_meta_and_hides_test_draws_from_the_public(): void
    {
        $repository = $this->createMock(DrawRepository::class);
        $repository->expects($this->once())->method('paginate')
            ->with(['mode' => 'official'], true, 20)
            ->willReturn(new LengthAwarePaginator([$this->draw('A')], 41, 20, 1));

        $page = (new DrawOverviewService($repository))->list(['mode' => 'official'], canSeeTests: false, perPage: 20);

        $this->assertSame(['page' => 1, 'last_page' => 3, 'per_page' => 20, 'total' => 41], $page['meta']);
        $row = $page['data']->first();
        $this->assertSame(['id', 'mode', 'source', 'status', 'acknowledged', 'verification', 'competition', 'created_at', 'drawn_at', 'athletes', 'supersedes_draw_id'], array_keys($row));
        $this->assertSame('A', $row['id']);
        $this->assertSame(5, $row['athletes']);
    }

    public function test_people_who_can_draw_also_see_test_draws(): void
    {
        $repository = $this->createMock(DrawRepository::class);
        $repository->expects($this->once())->method('paginate')
            ->with([], false, 10)
            ->willReturn(new LengthAwarePaginator([], 0, 10, 1));

        (new DrawOverviewService($repository))->list([], canSeeTests: true, perPage: 10);
    }
}
