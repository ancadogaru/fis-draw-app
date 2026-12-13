<?php

namespace App\Services;

use App\Domain\Draw\CanonicalJson;
use App\Domain\Draw\DrawEngine;
use App\Domain\Draw\DrawInputException;
use App\Domain\Draw\Seed;
use App\Domain\Draw\StartList;
use App\Enums\AcknowledgedVia;
use App\Enums\AuditAction;
use App\Enums\DrawMode;
use App\Enums\DrawSource;
use App\Enums\DrawStatus;
use App\Enums\Verification;
use App\Models\Draw;
use App\Models\User;
use App\Repositories\DrawRepository;
use App\Services\Monitoring\AlertSender;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;

/**
 * Imports a draw made in the offline backup app (.fisdraw.json).
 *
 * The server trusts nothing in the file: it recomputes the export hash, checks
 * the secret against the commitment, recomputes the seed from the dice and the
 * full start order, and refuses the file on any difference.
 */
class OfflineImportService
{
    public const FORMAT = 'fis-draw-offline/1';

    public function __construct(
        private readonly DrawEngine $engine,
        private readonly DrawWriter $writer,
        private readonly OfficialDrawGuard $guard,
        private readonly DrawAcknowledger $acknowledger,
        private readonly AlertSender $alerts,
        private readonly DrawRepository $draws,
    ) {}

    /** The offline app's randomness: ten dice digits, entered as round 0 of the "dice" source. */
    public const DICE_SOURCE = 'dice';

    public const DICE_ROUND = 0;

    public const DICE_DIGITS = 10;

    public const EXPORT_DIRECTORY = 'offline-exports';

    public const EXPORT_EXTENSION = '.fisdraw.json';

    public const CONNECTION_LOST = '[connection_lost] The connection was lost before the online draw was confirmed on the TD\'s screen; the offline backup draw is the official one.';

    /**
     * @param  string|null  $overrideReason  admin only: replace an online draw the TD had already confirmed
     */
    public function import(array $export, User $user, ?string $protocolPath = null, ?string $overrideReason = null): Draw
    {
        $errors = $this->check($export);
        if ($errors !== []) {
            throw new DrawInputException('The offline draw file does not verify, so it was not imported. Do not edit the file; contact support.', ['export' => $errors]);
        }

        $mode = DrawMode::from($export['mode']);
        [$replaces, $reason] = $this->replacedDraw($mode, $export['competition'] ?? null, $user, $overrideReason);
        $this->guard->assertNoOfficialDraw($mode, $export['competition'] ?? null, $replaces?->id);

        $athletes = $export['start_list'];
        $drawn = $this->engine->draw($athletes, $export['rule_set'], $export['seed']);
        $path = self::EXPORT_DIRECTORY.'/'.$export['export_hash'].self::EXPORT_EXTENSION;
        Storage::put($path, json_encode($export, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));

        $draw = $this->writer->write([
            'mode' => $mode,
            'source' => DrawSource::Offline,
            'status' => DrawStatus::Completed,
            'acknowledged' => true, // entered by the TD from the venue: confirmed by the import itself
            'verification' => Verification::Offline,
            'competition' => $export['competition'] ?? null,
            'rule_set' => $export['rule_set'],
            'rule_set_hash' => $export['rule_set_hash'],
            'start_list_hash' => $export['start_list_hash'],
            'groups' => $drawn['groups'],
            'server_secret' => $export['server_secret'],
            'commitment' => $export['commitment'],
            'external_source' => self::DICE_SOURCE,
            'external_round' => self::DICE_ROUND,
            'external_randomness' => Seed::diceRandomness($export['dice']),
            'seed' => $export['seed'],
            'algorithm' => $export['algorithm'],
            'created_by' => $user->id,
            'drawn_at' => Carbon::parse($export['official_draw_time'])->utc(),
            'supersedes_draw_id' => $replaces?->id,
            'supersede_reason' => $reason,
            'details' => [
                'dice' => $export['dice'],
                'official_draw_time' => $export['official_draw_time'],
                'laptop_draw_time' => $export['laptop_draw_time'],
                'time_difference_seconds' => $export['time_difference_seconds'],
                'gap_warning' => $export['gap_warning'],
                'gap_reason' => $export['gap_reason'] ?? null,
                'operator' => $export['operator'] ?? null,
                'witness' => $export['witness'] ?? null,
                'app_version' => $export['app_version'] ?? null,
                'app_sha256' => $export['app_sha256'] ?? null,
                'export_hash' => $export['export_hash'],
                'export_file' => $path,
                'protocol_file' => $protocolPath,
                'event_log' => $export['event_log'],
                'superseded_in_file' => $export['superseded'] ?? [],
                'imported_by' => $user->email,
                'imported_at' => now()->toIso8601ZuluString(),
            ],
        ], DrawWriter::resultRows($drawn['results'], $athletes, $athletes), $user, AuditAction::DrawOfflineImported, function (Draw $draw) use ($replaces, $overrideReason, $user) {
            // The writer holds the lock on the replaced draw here; a confirmation
            // that slipped in before it means the online draw stands.
            if ($replaces && $overrideReason === null && $this->draws->isAcknowledged($replaces->id)) {
                throw new DrawConflict("The online draw {$replaces->id} was confirmed on the TD's screen in the meantime, so the offline draw was not imported.");
            }
            $this->acknowledger->recordAtCreation($draw, $user, AcknowledgedVia::OfflineImport);
        });

        if ($replaces) {
            // Every replacement is reported, so "the connection was lost" cannot quietly
            // hide an unwelcome online result. The replaced draw stays public, marked superseded.
            $this->alerts->drawReplaced($replaces, $draw, $reason);
        }

        return $draw;
    }

    /**
     * The official draw this import replaces, if the competition already has one.
     * An online draw nobody confirmed is replaced automatically: the connection
     * was lost and the backup ran. A confirmed one needs an admin and a reason.
     *
     * @return array{0: Draw|null, 1: string|null}
     */
    private function replacedDraw(DrawMode $mode, ?array $competition, User $user, ?string $overrideReason): array
    {
        if ($mode !== DrawMode::Official || empty($competition['codex'])) {
            return [null, null];
        }
        $existing = $this->guard->existingOfficialDraw($competition);
        if (! $existing) {
            return [null, null];
        }
        if (! $existing->acknowledged && $existing->source === DrawSource::Automatic) {
            return [$existing, self::CONNECTION_LOST];
        }
        if ($overrideReason !== null) {
            if (! $user->isAdmin()) {
                throw new AuthorizationException('Only an admin can replace a confirmed draw with an offline draw.');
            }

            return [$existing, "[admin_override] $overrideReason"];
        }

        throw new DrawConflict("An official draw ({$existing->id}) was already confirmed for this competition. Importing the offline draw over it needs an admin and a reason.");
    }

    /** @return list<string> every reason the file does not verify */
    public function check(array $e): array
    {
        $required = ['format', 'mode', 'start_list', 'rule_set', 'start_list_hash', 'rule_set_hash', 'commitment',
            'server_secret', 'dice', 'seed', 'algorithm', 'results', 'official_draw_time', 'laptop_draw_time',
            'time_difference_seconds', 'gap_warning', 'event_log', 'export_hash'];
        $missing = array_values(array_diff($required, array_keys($e)));
        if ($missing !== []) {
            return ['Missing fields: '.implode(', ', $missing)];
        }
        if ($e['format'] !== self::FORMAT) {
            return ["Unknown format {$e['format']}; expected ".self::FORMAT];
        }
        if ($e['algorithm'] !== DrawEngine::ALGORITHM) {
            return ["Unknown algorithm {$e['algorithm']}"];
        }
        if (! DrawMode::tryFrom((string) $e['mode']) || ! preg_match('/^[0-9]{'.self::DICE_DIGITS.'}$/', (string) $e['dice'])) {
            return ['mode must be one of '.implode(', ', DrawMode::values()).', and dice exactly '.self::DICE_DIGITS.' digits'];
        }
        foreach (['start_list_hash', 'rule_set_hash', 'commitment', 'server_secret', 'seed', 'export_hash'] as $k) {
            if (! is_string($e[$k]) || ! preg_match('/^[0-9a-f]{64}$/', $e[$k])) {
                return ["$k must be 64 lowercase hex characters"];
            }
        }

        $errors = [];
        try {
            $withoutHash = $e;
            unset($withoutHash['export_hash']);
            if (CanonicalJson::hash($withoutHash) !== $e['export_hash']) {
                $errors[] = 'export_hash does not match the file: it was changed after export';
            }
        } catch (\InvalidArgumentException $ex) {
            $errors[] = 'The file contains values that cannot be canonicalised: '.$ex->getMessage();
        }

        if (StartList::normalize($e['start_list']) !== $e['start_list']) {
            $errors[] = 'start_list is not in canonical form';
        }
        if (StartList::hash($e['start_list']) !== $e['start_list_hash']) {
            $errors[] = 'start_list_hash does not match the start list';
        }
        if (CanonicalJson::hash($e['rule_set']) !== $e['rule_set_hash']) {
            $errors[] = 'rule_set_hash does not match the rule set';
        }
        if (Seed::commitment($e['server_secret']) !== $e['commitment']) {
            $errors[] = 'the revealed secret does not match the commitment';
        }
        $seed = Seed::compute($e['start_list_hash'], $e['rule_set_hash'], $e['server_secret'], Seed::diceRandomness((string) $e['dice']), self::DICE_ROUND);
        if ($seed !== $e['seed']) {
            $errors[] = 'seed does not match the secret and the dice';
        }
        if ($errors === []) {
            try {
                $drawn = $this->engine->draw($e['start_list'], $e['rule_set'], $seed);
                $mine = array_map(fn ($r) => [$r['fis_code'], $r['start_order']], $drawn['results']);
                $theirs = array_map(fn ($r) => [(string) $r['fis_code'], (int) $r['start_order']], $e['results']);
                if ($mine !== $theirs) {
                    $errors[] = 'the start order in the file differs from the recomputed order';
                }
            } catch (DrawInputException $ex) {
                $errors[] = $ex->getMessage();
            }
        }

        return $errors;
    }
}
