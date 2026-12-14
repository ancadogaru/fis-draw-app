<?php

namespace Tests\Unit\Services;

use App\Domain\Draw\DrawInputException;
use App\Domain\Draw\Verification;
use App\Services\ManualDrawService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\CoversClass;
use Tests\TestCase;

#[CoversClass(ManualDrawService::class)]
class ManualDrawServiceTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @param  list<int>  $orders
     * @return array<string, mixed>
     */
    private function input(array $orders): array
    {
        $athletes = array_map(fn ($athlete, $order) => $athlete + ['start_order' => $order], $this->athletes(count($orders)), $orders);

        return ['athletes' => $athletes, 'method' => 'Bag of numbered tokens', 'drawn_at' => '2027-01-09T10:10:00+01:00', 'witnesses' => ['A. Witness']];
    }

    public function test_records_the_order_as_entered_with_no_randomness(): void
    {
        $input = $this->input([3, 1, 2]);
        $draw = app(ManualDrawService::class)->record($input, $input, $this->official(), 'protocols/x.pdf');

        $this->assertSame(['6540002', '6540003', '6540001'], $draw->results->pluck('fis_code')->all());
        $this->assertSame(Verification::Manual, $draw->verification);
        $this->assertSame('none', $draw->external_source);
        $this->assertNull($draw->seed);
        $this->assertSame('2027-01-09 09:10:00', $draw->drawn_at->utc()->format('Y-m-d H:i:s'));
        $this->assertSame(['A. Witness'], $draw->details['witnesses']);
        $this->assertDatabaseHas('audit_events', ['action' => 'draw.manual_recorded', 'subject_id' => $draw->id]);
    }

    public function test_start_orders_must_run_from_one_without_gaps_or_repeats(): void
    {
        foreach ([[1, 1, 2], [1, 2, 4], [0, 1, 2]] as $orders) {
            try {
                $input = $this->input($orders);
                app(ManualDrawService::class)->record($input, $input, $this->official(), null);
                $this->fail('accepted '.implode(',', $orders));
            } catch (DrawInputException) {
                $this->addToAssertionCount(1);
            }
        }
    }
}
