<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/** GET /draws: its filters and paging, validated by ListDrawsRequest. */
class ListDrawsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->fakeDrand();
        Sanctum::actingAs($this->official());
    }

    private function drawFor(string $codex, string $mode = 'test'): void
    {
        $competition = [
            'name' => "Race $codex",
            'codex' => $codex,
            'date' => '2027-01-09',
        ];
        $this->postJson('/draws', ['athletes' => $this->athletes(3), 'competition' => $competition, 'mode' => $mode])->assertCreated();
    }

    public function test_filters_narrow_the_list_down(): void
    {
        $this->drawFor('0042');
        $this->drawFor('0043');
        $this->drawFor('0044', 'official');

        $this->getJson('/draws')->assertOk()->assertJsonPath('meta.total', 3);
        $this->getJson('/draws?codex=0043')->assertOk()->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.competition.codex', '0043');
        $this->getJson('/draws?mode=official')->assertOk()->assertJsonPath('meta.total', 1);
        $this->getJson('/draws?mode=test&source=automatic&status=completed')->assertOk()->assertJsonPath('meta.total', 2);
    }

    public function test_pages_hold_per_page_draws(): void
    {
        $this->drawFor('0042');
        $this->drawFor('0043');
        $this->drawFor('0044');

        $this->getJson('/draws?per_page=2')->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('meta.per_page', 2)
            ->assertJsonPath('meta.last_page', 2);
        $this->getJson('/draws?per_page=2&page=2')->assertOk()->assertJsonCount(1, 'data');
    }

    public function test_unknown_filter_values_are_refused(): void
    {
        $this->getJson('/draws?mode=practice')->assertUnprocessable()->assertJsonValidationErrors('mode');
        $this->getJson('/draws?source=fax')->assertUnprocessable()->assertJsonValidationErrors('source');
        $this->getJson('/draws?status=deleted')->assertUnprocessable()->assertJsonValidationErrors('status');
        $this->getJson('/draws?codex='.str_repeat('9', 17))->assertUnprocessable()->assertJsonValidationErrors('codex');
    }

    public function test_paging_out_of_bounds_is_refused(): void
    {
        $this->getJson('/draws?per_page=0')->assertUnprocessable()->assertJsonValidationErrors('per_page');
        $this->getJson('/draws?per_page=101')->assertUnprocessable()->assertJsonValidationErrors('per_page');
        $this->getJson('/draws?page=0')->assertUnprocessable()->assertJsonValidationErrors('page');
    }
}
