<?php

namespace App\Services;

use App\Domain\Audit\AuditAction;
use App\Domain\Draw\AcknowledgedVia;
use App\Domain\Draw\CanonicalJson;
use App\Domain\Draw\DrawEngine;
use App\Domain\Draw\DrawInputException;
use App\Domain\Draw\DrawMode;
use App\Domain\Draw\DrawResultRows;
use App\Domain\Draw\DrawSource;
use App\Domain\Draw\DrawStatus;
use App\Domain\Draw\Seed;
use App\Domain\Draw\StartList;
use App\Domain\Draw\Verification;
use App\Domain\Randomness\Dice;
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
 * The server trusts nothing in the file: it recomputes the export hash, the
 * seed from the dice and the full start order, and refuses the file on any
 * difference.
 */
class OfflineImportService
{
    public const FORMAT = 'fis-draw-offline/2';

    public function __construct(
        private readonly DrawEngine $engine,
        private readonly DrawWriter $writer,
        private readonly OfficialDrawGuard $guard,
        private readonly DrawAcknowledger $acknowledger,
        private readonly AlertSender $alerts,
        private readonly DrawRepository $draws,
    ) {}

    public const EXPORT_DIRECTORY = 'offline-exports';

    public const EXPORT_EXTENSION = '.fisdraw.json';

    /** Prefix of the reason when the replaced online draw was never confirmed on the TD's screen. */
    public const CONNECTION_LOST = '[connection_lost]';

    /** Prefix of the reason when the replaced online draw had been confirmed. */
    public const ADMIN_OVERRIDE = '[admin_override]';

    /**
     * @param  string|null  $overrideReason  admin only: why this import replaces the competition's online draw
     * @param  array<string, mixed>  $export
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
            'external_source' => Dice::SOURCE,
            'external_round' => Dice::ROUND,
            'external_randomness' => (new Dice($export['dice']))->randomness(),
            'seed' => $export['seed'],
            'algorithm' => $export['algorithm'],
            'created_by' => $user->id,
            'drawn_at' => Carbon::parse($export['laptop_draw_time'])->utc(),
            'supersedes_draw_id' => $replaces?->id,
            'supersede_reason' => $reason,
            'details' => [
                'dice' => $export['dice'],
                'laptop_draw_time' => $export['laptop_draw_time'],
                'operator' => $export['operator'] ?? null,
                'witness' => $export['witness'] ?? null,
                'app_version' => $export['app_version'] ?? null,
                'app_sha256' => $export['app_sha256'] ?? null,
                'export_hash' => $export['export_hash'],
                'export_file' => $path,
                'protocol_file' => $protocolPath,
                'event_log' => $export['event_log'],
                'locked_at' => $export['locked_at'] ?? null,
                'imported_by' => $user->name,
                'imported_at' => now()->toIso8601ZuluString(),
            ],
        ], DrawResultRows::from($drawn['results'], $athletes, $athletes), $user, AuditAction::DrawOfflineImported, function (Draw $draw) use ($replaces, $user) {
            // The writer holds the lock on the replaced draw here. The admin approved replacing
            // an unconfirmed draw; a confirmation that slipped in before it means they look again.
            if ($replaces && ! $replaces->acknowledged && $this->draws->isAcknowledged($replaces->id)) {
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
     * Replacing it always needs an admin and a reason, confirmed or not: otherwise an
     * official could see the online result, leave it unconfirmed and import an offline
     * draw with dice of their choosing in its place.
     *
     * @param  array<string, mixed>  $competition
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
        $state = $existing->acknowledged ? 'was already confirmed' : 'exists but was never confirmed';
        if ($overrideReason === null) {
            throw new DrawConflict("An official draw ({$existing->id}) {$state} for this competition. Replacing it with the offline draw needs an admin and a reason (supersede_reason).");
        }
        if (! $user->isAdmin()) {
            throw new AuthorizationException('Only an admin can replace an online draw with an offline draw.');
        }
        $prefix = $existing->acknowledged ? self::ADMIN_OVERRIDE : self::CONNECTION_LOST;

        return [$existing, "$prefix $overrideReason"];
    }

    /**
     * @param  array<string, mixed>  $export
     * @return list<string> every reason the file does not verify
     */
    public function check(array $export): array
    {
        $required = ['format', 'mode', 'start_list', 'rule_set', 'start_list_hash', 'rule_set_hash',
            'dice', 'seed', 'algorithm', 'results', 'laptop_draw_time', 'event_log', 'export_hash'];
        $missing = array_values(array_diff($required, array_keys($export)));
        if ($missing !== []) {
            return ['Missing fields: '.implode(', ', $missing)];
        }
        if ($export['format'] !== self::FORMAT) {
            return ["Unknown format {$export['format']}; expected ".self::FORMAT];
        }
        if ($export['algorithm'] !== DrawEngine::ALGORITHM) {
            return ["Unknown algorithm {$export['algorithm']}"];
        }
        if (! DrawMode::tryFrom((string) $export['mode']) || ! Dice::isValid((string) $export['dice'])) {
            return ['mode must be one of '.implode(', ', DrawMode::values()).', and dice exactly '.Dice::ROLLS.' rolls, each 1 to '.Dice::FACES];
        }
        foreach (['start_list_hash', 'rule_set_hash', 'seed', 'export_hash'] as $field) {
            if (! is_string($export[$field]) || ! preg_match('/^[0-9a-f]{64}$/', $export[$field])) {
                return ["$field must be 64 lowercase hex characters"];
            }
        }

        $errors = [];
        try {
            $withoutHash = $export;
            unset($withoutHash['export_hash']);
            if (CanonicalJson::hash($withoutHash) !== $export['export_hash']) {
                $errors[] = 'export_hash does not match the file: it was changed after export';
            }
        } catch (\InvalidArgumentException $exception) {
            $errors[] = 'The file contains values that cannot be canonicalised: '.$exception->getMessage();
        }

        if (StartList::normalize($export['start_list']) !== $export['start_list']) {
            $errors[] = 'start_list is not in canonical form';
        }
        if (StartList::hash($export['start_list']) !== $export['start_list_hash']) {
            $errors[] = 'start_list_hash does not match the start list';
        }
        if (CanonicalJson::hash($export['rule_set']) !== $export['rule_set_hash']) {
            $errors[] = 'rule_set_hash does not match the rule set';
        }
        $seed = Seed::compute($export['start_list_hash'], $export['rule_set_hash'], (new Dice((string) $export['dice']))->randomness(), Dice::ROUND);
        if ($seed !== $export['seed']) {
            $errors[] = 'seed does not match the dice';
        }
        if ($errors === []) {
            try {
                $drawn = $this->engine->draw($export['start_list'], $export['rule_set'], $seed);
                $mine = array_map(fn ($result) => [$result['fis_code'], $result['start_order']], $drawn['results']);
                $theirs = array_map(fn ($result) => [(string) $result['fis_code'], (int) $result['start_order']], $export['results']);
                if ($mine !== $theirs) {
                    $errors[] = 'the start order in the file differs from the recomputed order';
                }
            } catch (DrawInputException $exception) {
                $errors[] = $exception->getMessage();
            }
        }

        return $errors;
    }
}
