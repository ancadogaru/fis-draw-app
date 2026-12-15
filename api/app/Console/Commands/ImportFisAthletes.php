<?php

namespace App\Console\Commands;

use App\Domain\Draw\SeedingType;
use App\Repositories\AthleteRepository;
use App\Services\FisApi\FisPointsList;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use UnexpectedValueException;

/**
 * Imports athletes into the reference table, from the committed fixture file
 * (default, works offline) or from the public FIS API (--api).
 *
 * The public API (https://api.fis-ski.com/documentation/public) has no athlete search
 * without a login; it publishes each FIS points list as a ZIP data feed, which needs no
 * token. --api downloads the list valid on --date and imports the best --limit athletes
 * of one discipline and gender. The API allows 10 requests a minute; this is one.
 */
class ImportFisAthletes extends Command
{
    private const API_TIMEOUT_SECONDS = 30;

    private const POINTS_LIST_PATH = '/data-feeds/fis-points-lists/normal/%s/download';

    protected $signature = 'fis:import
        {--file= : JSON file to import (default: database/fixtures/fis-athletes.json)}
        {--api : Fetch the FIS points list from the public FIS API instead of the fixture}
        {--sector=AL : FIS sector code, for example AL (alpine)}
        {--discipline=GS : Discipline whose points are imported, for example GS or SL}
        {--gender=M : M or W}
        {--limit=60 : The best this many athletes}
        {--date= : The points list valid on this date, Y-m-d (default: today)}
        {--list= : Name of the points list (default: from the file, or "FIS API <date>")}
        {--valid-from= : Date the list is valid from (default: today)}';

    protected $description = 'Import example athlete data into athletes and athlete_seedings (points and ranks per SeedingType)';

    /** @var array{list_name?: string, valid_from?: string, discipline?: string} */
    private array $listMeta = [];

    public function handle(AthleteRepository $athletes): int
    {
        $rows = $this->option('api') ? $this->fromApi() : $this->fromFile();
        if ($rows === null) {
            return self::FAILURE;
        }

        $source = $this->option('api') ? 'fis-api' : 'fixture';
        $listName = $this->option('list') ?: ($this->listMeta['list_name'] ?? 'FIS points list '.now()->toDateString());
        $validFrom = $this->option('valid-from') ?: ($this->listMeta['valid_from'] ?? now()->toDateString());
        $discipline = $this->listMeta['discipline'] ?? null;

        $count = 0;
        foreach ($rows as $row) {
            $athlete = $athletes->saveByFisCode((string) $row['fis_code'], [
                'name' => $row['name'],
                'birth_year' => (int) $row['birth_year'],
                'nation' => strtoupper($row['nation']),
                'gender' => $row['gender'] ?? null,
                'sector' => $row['sector'] ?? 'AL',
                'source' => $source,
            ]);
            // Any SeedingType value on the row, flat ("fis_points": 12.3) or under "seeding".
            foreach (SeedingType::cases() as $type) {
                $value = $row[$type->value] ?? ($row['seeding'][$type->value] ?? null);
                if ($value === null || $value === '') {
                    continue;
                }
                $athletes->saveSeeding(
                    $athlete,
                    ['type' => $type->value, 'discipline' => $row['discipline'] ?? $discipline, 'list_name' => $listName],
                    ['value' => $value, 'valid_from' => $validFrom, 'source' => $source],
                );
            }
            $count++;
        }

        Log::info('athletes.imported', ['count' => $count, 'source' => $source, 'list' => $listName]);
        $this->info("Imported $count athletes.");

        return self::SUCCESS;
    }

    /** @return array<string, mixed> */
    private function fromFile(): ?array
    {
        $path = $this->option('file') ?: database_path('fixtures/fis-athletes.json');
        if (! is_file($path)) {
            $this->error("File not found: $path");

            return null;
        }
        $data = json_decode(file_get_contents($path), true);
        if (isset($data['athletes'])) {
            $this->listMeta = array_intersect_key($data, array_flip(['list_name', 'valid_from', 'discipline']));
        }

        return $data['athletes'] ?? $data;
    }

    /** @return list<array<string, mixed>>|null */
    private function fromApi(): ?array
    {
        $sector = strtoupper((string) $this->option('sector'));
        $response = Http::baseUrl(config('draw.fis_api.base_url'))->timeout(self::API_TIMEOUT_SECONDS)
            ->get(sprintf(self::POINTS_LIST_PATH, rawurlencode($sector)), ['effectiveDate' => $this->option('date') ?: now()->toDateString()]);
        if (! $response->successful()) {
            $this->error("FIS API returned HTTP {$response->status()}. Use the fixture: php artisan fis:import");

            return null;
        }

        try {
            $pointsList = FisPointsList::fromArchive($response->body());
        } catch (UnexpectedValueException $exception) {
            $this->error('The FIS API did not return a readable points list: '.$exception->getMessage());

            return null;
        }

        $this->listMeta = array_filter([
            'list_name' => $pointsList->name(),
            'valid_from' => $pointsList->validFrom(),
            'discipline' => strtoupper((string) $this->option('discipline')),
        ]);

        return $pointsList->athletes(
            strtoupper((string) $this->option('discipline')),
            strtoupper((string) $this->option('gender')),
            (int) $this->option('limit'),
        );
    }
}
