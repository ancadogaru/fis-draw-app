<?php

namespace Tests\Unit\Services;

use App\Domain\Draw\Verification;
use App\Services\DrawService;
use App\Services\DrawVerifier;
use App\Services\ManualDrawService;
use App\Services\OfflineImportService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\CoversClass;
use Tests\TestCase;

#[CoversClass(DrawVerifier::class)]
class DrawVerifierTest extends TestCase
{
    use RefreshDatabase;

    public function test_an_automatic_draw_verifies_on_every_check(): void
    {
        $this->fakeDrand();
        $input = ['athletes' => $this->athletes(12)];
        $draw = app(DrawService::class)->create($input, $input, $this->official());

        $result = app(DrawVerifier::class)->verify($draw);

        $this->assertTrue($result['verified']);
        $this->assertSame(Verification::Reproducible, $result['level']);
        $this->assertSame(['start_list_hash', 'rule_set_hash', 'signature', 'beacon_randomness', 'seed', 'start_order'], array_keys($result['checks']));
        $this->assertNotContains(false, $result['checks']);
    }

    public function test_an_offline_draw_verifies_without_drand(): void
    {
        $draw = app(OfflineImportService::class)->import($this->buildOfflineExport(), $this->official());
        $result = app(DrawVerifier::class)->verify($draw);

        $this->assertTrue($result['verified']);
        $this->assertSame(Verification::Offline, $result['level']);
        $this->assertArrayNotHasKey('beacon_randomness', $result['checks']);
    }

    public function test_a_manual_draw_is_never_verified(): void
    {
        $athletes = array_map(fn ($athlete, $index) => $athlete + ['start_order' => $index + 1], $this->athletes(3), range(0, 2));
        $input = ['athletes' => $athletes, 'method' => 'Bag of numbered tokens', 'drawn_at' => '2027-01-09T09:10:00Z'];
        $draw = app(ManualDrawService::class)->record($input, $input, $this->official(), null);

        $result = app(DrawVerifier::class)->verify($draw);
        $this->assertFalse($result['verified']);
        $this->assertSame(Verification::Manual, $result['level']);
        $this->assertTrue($result['checks']['signature']);
    }

    public function test_a_stored_order_that_was_changed_does_not_verify(): void
    {
        $this->fakeDrand();
        $input = ['athletes' => $this->athletes(5)];
        $draw = app(DrawService::class)->create($input, $input, $this->official());

        // Swap two results in memory, as if the stored rows had been edited (the triggers stop a real edit).
        $results = $draw->results;
        [$athlete, $secondCode] = [$results[0]->fis_code, $results[1]->fis_code];
        $results[0]->fis_code = $secondCode;
        $results[1]->fis_code = $athlete;

        $result = app(DrawVerifier::class)->verify($draw);
        $this->assertFalse($result['verified']);
        $this->assertFalse($result['checks']['start_order']);
        $this->assertFalse($result['checks']['signature']);
    }
}
