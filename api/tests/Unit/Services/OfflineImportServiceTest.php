<?php

namespace Tests\Unit\Services;

use App\Domain\Draw\CanonicalJson;
use App\Domain\Draw\DrawInputException;
use App\Domain\Draw\DrawSource;
use App\Models\Draw;
use App\Services\OfflineImportService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\CoversClass;
use Tests\TestCase;

#[CoversClass(OfflineImportService::class)]
class OfflineImportServiceTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @param  array<string, mixed>  $e
     * @return array<string, mixed>
     */
    private function rehash(array $e): array
    {
        unset($e['export_hash']);
        $e['export_hash'] = CanonicalJson::hash($e);

        return $e;
    }

    public function test_a_genuine_export_has_no_errors(): void
    {
        $this->assertSame([], app(OfflineImportService::class)->check($this->buildOfflineExport()));
    }

    public function test_a_file_from_the_offline_app_verifies_on_the_server(): void
    {
        // Written by frontend/apps/offline (draw-core): WCSL rule set, unseeded athletes.
        $e = json_decode(file_get_contents(base_path('tests/fixtures/offline-from-draw-core.fisdraw.json')), true);

        $this->assertSame([], app(OfflineImportService::class)->check($e));
        $this->assertArrayNotHasKey('server_secret', $e);
    }

    public function test_an_edited_file_is_caught_by_the_export_hash(): void
    {
        $e = $this->buildOfflineExport();
        $e['operator'] = 'Someone else';
        $this->assertContains('export_hash does not match the file: it was changed after export', app(OfflineImportService::class)->check($e));
    }

    public function test_a_recomputed_export_hash_does_not_hide_a_changed_order(): void
    {
        $e = $this->buildOfflineExport();
        [$e['results'][0], $e['results'][1]] = [$e['results'][1], $e['results'][0]];
        $this->assertContains('the start order in the file differs from the recomputed order', app(OfflineImportService::class)->check($this->rehash($e)));
    }

    public function test_other_dice_do_not_match_the_seed(): void
    {
        $e = $this->buildOfflineExport();
        $e['dice'] = '111111111111111';
        $this->assertContains('seed does not match the dice', app(OfflineImportService::class)->check($this->rehash($e)));
    }

    public function test_wrong_format_and_missing_fields_are_reported(): void
    {
        $service = app(OfflineImportService::class);
        $this->assertStringStartsWith('Missing fields', $service->check(['format' => 'fis-draw-offline/1'])[0]);
        $e = $this->buildOfflineExport();
        $e['format'] = 'something/2';
        $this->assertStringStartsWith('Unknown format', $service->check($e)[0]);
    }

    public function test_import_stores_the_draw_with_the_press_time_in_utc(): void
    {
        $draw = app(OfflineImportService::class)->import($this->buildOfflineExport(), $this->official());

        $this->assertSame(DrawSource::Offline, $draw->source);
        $this->assertSame('dice', $draw->external_source);
        $this->assertSame('2027-01-09 09:05:46', $draw->drawn_at->utc()->format('Y-m-d H:i:s'));
    }

    public function test_a_file_that_does_not_verify_is_not_imported(): void
    {
        $e = $this->buildOfflineExport();
        $e['operator'] = 'Someone else';
        try {
            app(OfflineImportService::class)->import($e, $this->official());
            $this->fail('expected an input error');
        } catch (DrawInputException) {
            $this->assertSame(0, Draw::count());
        }
    }
}
