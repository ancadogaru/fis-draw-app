<?php

namespace App\Console\Commands;

use App\Domain\Draw\SeedingType;
use App\Repositories\AthleteRepository;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Imports athletes into the reference table, from the committed fixture file
 * (default, works offline) or from the public FIS API.
 *
 * The --api path follows the field names of the FIS public API documentation
 * (https://api.fis-ski.com/documentation/public), but it has not been run against
 * the live API from the build environment; see README "Example data".
 */
class ImportFisAthletes extends Command
{
    private const API_TIMEOUT_SECONDS = 15;

    protected $signature = 'fis:import
        {--file= : JSON file to import (default: database/fixtures/fis-athletes.json)}
        {--api : Fetch from the FIS API instead of the fixture}
        {--sector=AL} {--gender=M} {--limit=60}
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
        $listName = $this->option('list') ?: ($this->listMeta['list_name'] ?? 'FIS API '.now()->toDateString());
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

    /** @return array<string, mixed> */
    private function fromApi(): ?array
    {
        $config = config('draw.fis_api');
        $response = Http::baseUrl($config['base_url'])->timeout(self::API_TIMEOUT_SECONDS)->acceptJson()
            ->when($config['token'], fn ($request) => $request->withToken($config['token']))
            ->get('/athletes', [
                'sectorcode' => $this->option('sector'),
                'gendercode' => $this->option('gender'),
                'limit' => $this->option('limit'),
            ]);
        if (! $response->successful()) {
            $this->error("FIS API returned HTTP {$response->status()}. Use the fixture: php artisan fis:import");

            return null;
        }

        return collect((array) ($response->json('data') ?? $response->json()))->map(fn ($athlete) => [
            'fis_code' => $athlete['fiscode'] ?? $athlete['fis_code'],
            'name' => trim(($athlete['firstname'] ?? '').' '.($athlete['lastname'] ?? $athlete['name'] ?? '')),
            'birth_year' => $athlete['birthyear'] ?? $athlete['birth_year'] ?? substr((string) ($athlete['birthdate'] ?? ''), 0, 4),
            'nation' => $athlete['nationcode'] ?? $athlete['nation'],
            'gender' => $athlete['gendercode'] ?? null,
            'sector' => $athlete['sectorcode'] ?? $this->option('sector'),
            'fis_points' => $athlete['fispoints'] ?? $athlete['fis_points'] ?? null,
        ])->all();
    }
}
