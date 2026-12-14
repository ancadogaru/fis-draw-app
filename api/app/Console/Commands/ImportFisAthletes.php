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
        foreach ($rows as $r) {
            $athlete = $athletes->saveByFisCode((string) $r['fis_code'], [
                'name' => $r['name'],
                'birth_year' => (int) $r['birth_year'],
                'nation' => strtoupper($r['nation']),
                'gender' => $r['gender'] ?? null,
                'sector' => $r['sector'] ?? 'AL',
                'source' => $source,
            ]);
            // Any SeedingType value on the row, flat ("fis_points": 12.3) or under "seeding".
            foreach (SeedingType::cases() as $type) {
                $v = $r[$type->value] ?? ($r['seeding'][$type->value] ?? null);
                if ($v === null || $v === '') {
                    continue;
                }
                $athletes->saveSeeding(
                    $athlete,
                    ['type' => $type->value, 'discipline' => $r['discipline'] ?? $discipline, 'list_name' => $listName],
                    ['value' => $v, 'valid_from' => $validFrom, 'source' => $source],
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
        $cfg = config('draw.fis_api');
        $res = Http::baseUrl($cfg['base_url'])->timeout(self::API_TIMEOUT_SECONDS)->acceptJson()
            ->when($cfg['token'], fn ($h) => $h->withToken($cfg['token']))
            ->get('/athletes', [
                'sectorcode' => $this->option('sector'),
                'gendercode' => $this->option('gender'),
                'limit' => $this->option('limit'),
            ]);
        if (! $res->successful()) {
            $this->error("FIS API returned HTTP {$res->status()}. Use the fixture: php artisan fis:import");

            return null;
        }

        return collect((array) ($res->json('data') ?? $res->json()))->map(fn ($a) => [
            'fis_code' => $a['fiscode'] ?? $a['fis_code'],
            'name' => trim(($a['firstname'] ?? '').' '.($a['lastname'] ?? $a['name'] ?? '')),
            'birth_year' => $a['birthyear'] ?? $a['birth_year'] ?? substr((string) ($a['birthdate'] ?? ''), 0, 4),
            'nation' => $a['nationcode'] ?? $a['nation'],
            'gender' => $a['gendercode'] ?? null,
            'sector' => $a['sectorcode'] ?? $this->option('sector'),
            'fis_points' => $a['fispoints'] ?? $a['fis_points'] ?? null,
        ])->all();
    }
}
