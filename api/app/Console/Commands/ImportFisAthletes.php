<?php

namespace App\Console\Commands;

use App\Models\Athlete;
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
    protected $signature = 'fis:import
        {--file= : JSON file to import (default: database/fixtures/fis-athletes.json)}
        {--api : Fetch from the FIS API instead of the fixture}
        {--sector=AL} {--gender=M} {--limit=60}';

    protected $description = 'Import example athlete data (FIS code, name, nation, birth year, FIS points)';

    public function handle(): int
    {
        $rows = $this->option('api') ? $this->fromApi() : $this->fromFile();
        if ($rows === null) {
            return self::FAILURE;
        }

        $count = 0;
        foreach ($rows as $r) {
            Athlete::updateOrCreate(['fis_code' => (string) $r['fis_code']], [
                'name' => $r['name'],
                'birth_year' => (int) $r['birth_year'],
                'nation' => strtoupper($r['nation']),
                'gender' => $r['gender'] ?? null,
                'sector' => $r['sector'] ?? 'AL',
                'fis_points' => $r['fis_points'] ?? null,
                'source' => $this->option('api') ? 'fis-api' : 'fixture',
            ]);
            $count++;
        }

        Log::info('athletes.imported', ['count' => $count, 'source' => $this->option('api') ? 'fis-api' : 'fixture']);
        $this->info("Imported $count athletes.");

        return self::SUCCESS;
    }

    private function fromFile(): ?array
    {
        $path = $this->option('file') ?: database_path('fixtures/fis-athletes.json');
        if (! is_file($path)) {
            $this->error("File not found: $path");

            return null;
        }
        $data = json_decode(file_get_contents($path), true);

        return $data['athletes'] ?? $data;
    }

    private function fromApi(): ?array
    {
        $cfg = config('draw.fis_api');
        $res = Http::baseUrl($cfg['base_url'])->timeout(15)->acceptJson()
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

        return collect($res->json('data') ?? $res->json())->map(fn ($a) => [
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
