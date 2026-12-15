<?php

namespace App\Services\FisApi;

use UnexpectedValueException;

/**
 * A FIS points list as the public API's data feed publishes it
 * (GET /data-feeds/fis-points-lists/normal/{sector}/download): a ZIP of tab-separated
 * files. Three of them are read: the list header (…hdr.csv), the competitors (…com.csv)
 * and their points per discipline (…pts.csv).
 */
final class FisPointsList
{
    private const HEADER_FILE_SUFFIX = 'hdr.csv';

    private const COMPETITORS_FILE_SUFFIX = 'com.csv';

    private const POINTS_FILE_SUFFIX = 'pts.csv';

    /** Competitor status of an athlete; teams and nations in the same file have another status. */
    private const ACTIVE_STATUS = 'O';

    /**
     * @param  array<string, string>  $header  the list's header row, by column name
     * @param  list<array<string, string>>  $competitors
     * @param  list<array<string, string>>  $points
     */
    private function __construct(
        private readonly array $header,
        private readonly array $competitors,
        private readonly array $points,
    ) {}

    /** @throws UnexpectedValueException when the archive is not a FIS points list */
    public static function fromArchive(string $archive): self
    {
        $files = ZipFiles::read($archive);
        $headers = self::rows(self::file($files, self::HEADER_FILE_SUFFIX));

        return new self(
            $headers[0] ?? [],
            self::rows(self::file($files, self::COMPETITORS_FILE_SUFFIX)),
            self::rows(self::file($files, self::POINTS_FILE_SUFFIX)),
        );
    }

    /** For example "22nd FIS points list 2026/27". */
    public function name(): ?string
    {
        return $this->header['Listname'] ?? null;
    }

    /** The date the list is valid from, Y-m-d. */
    public function validFrom(): ?string
    {
        return $this->header['Validfrom'] ?? null;
    }

    /**
     * The best athletes of one discipline and gender, best first, in the shape fis:import stores.
     *
     * @return list<array<string, mixed>>
     */
    public function athletes(string $discipline, string $gender, int $limit): array
    {
        $competitors = [];
        foreach ($this->competitors as $competitor) {
            $isAthlete = ($competitor['Status'] ?? null) === self::ACTIVE_STATUS && ($competitor['Birthdate'] ?? '') !== '';
            if ($isAthlete && ($competitor['Gender'] ?? null) === $gender) {
                $competitors[$competitor['Competitorid']] = $competitor;
            }
        }

        $ranked = array_filter(
            $this->points,
            fn (array $points) => ($points['Disciplinecode'] ?? null) === $discipline
                && ($points['Fispoints'] ?? '') !== ''
                && isset($competitors[$points['Competitorid'] ?? '']),
        );
        usort($ranked, fn (array $points1, array $points2) => (float) $points1['Fispoints'] <=> (float) $points2['Fispoints']);

        return array_map(fn (array $points) => self::athlete($competitors[$points['Competitorid']], $points), array_slice($ranked, 0, $limit));
    }

    /**
     * @param  array<string, string>  $competitor
     * @param  array<string, string>  $points
     * @return array<string, mixed>
     */
    private static function athlete(array $competitor, array $points): array
    {
        return [
            'fis_code' => $competitor['Fiscode'],
            'name' => trim($competitor['Lastname'].' '.$competitor['Firstname']),
            'birth_year' => (int) substr($competitor['Birthdate'], 0, 4),
            'nation' => $competitor['Nationcode'],
            'gender' => $competitor['Gender'],
            'sector' => $competitor['Sectorcode'],
            'discipline' => $points['Disciplinecode'],
            'fis_points' => (float) $points['Fispoints'],
        ];
    }

    /** @param  array<string, string>  $files */
    private static function file(array $files, string $suffix): string
    {
        foreach ($files as $name => $contents) {
            if (str_ends_with(strtolower($name), $suffix)) {
                return $contents;
            }
        }

        throw new UnexpectedValueException("The points list has no …$suffix file.");
    }

    /** @return list<array<string, string>> tab-separated rows, keyed by the first line's column names */
    private static function rows(string $contents): array
    {
        $contents = preg_replace('/^\xEF\xBB\xBF/', '', $contents);
        $lines = preg_split('/\r\n|\n/', trim($contents));
        $columns = explode("\t", array_shift($lines));

        $rows = [];
        foreach ($lines as $line) {
            $values = explode("\t", $line);
            $rows[] = array_combine($columns, array_pad(array_slice($values, 0, count($columns)), count($columns), ''));
        }

        return $rows;
    }
}
