<?php

namespace App\Services;

use App\Domain\Audit\AuditAction;
use App\Domain\Draw\CanonicalJson;
use App\Domain\Draw\DrawEngine;
use App\Domain\Draw\DrawMode;
use App\Domain\Draw\DrawSource;
use App\Domain\Draw\DrawStatus;
use App\Domain\Draw\FailureStage;
use App\Domain\Draw\Seed;
use App\Domain\Draw\StartList;
use App\Domain\Draw\Verification;
use App\Domain\Randomness\BeaconRound;
use App\Domain\Randomness\BeaconUnavailable;
use App\Domain\Randomness\Dice;
use App\Domain\Randomness\RandomnessBeacon;
use App\Http\ApiFormat;
use App\Models\Draw;
use App\Models\User;
use App\Repositories\DiceFallbackRepository;
use App\Repositories\DrawRepository;
use App\Services\Failures\DrawFailed;
use App\Services\Failures\FailureRecorder;
use Carbon\CarbonInterface;
use Illuminate\Database\UniqueConstraintViolationException;
use Throwable;

/**
 * The one-shot draw behind POST /draws, and its dice fallback (POST /draws/dice)
 * for when the randomness beacon is unreachable.
 *
 * There is no prior public commitment, so the draw is labelled
 * "reproducible": anyone can recompute it from the published evidence, but it
 * does not prove the operator did not retry.
 */
class DrawService
{
    /** How long after a beacon failure the official can still enter dice for it. */
    public const DICE_FALLBACK_MINUTES = 15;

    public function __construct(
        private readonly DrawEngine $engine,
        private readonly RandomnessBeacon $beacon,
        private readonly DrawWriter $writer,
        private readonly FailureRecorder $failures,
        private readonly RuleSetResolver $ruleSets,
        private readonly OfficialDrawGuard $guard,
        private readonly DrawRepository $draws,
        private readonly DiceFallbackRepository $fallbacks,
    ) {}

    /**
     * @param  array<string, mixed>  $input  validated request
     * @param  array<string, mixed>  $raw  the request body as sent, echoed back in the response
     * @param  array<string, mixed>  $supersede
     */
    public function create(array $input, array $raw, User $user, ?string $idempotencyKey = null, array $supersede = []): Draw
    {
        $requestHash = self::requestHash($raw);
        if ($idempotencyKey !== null && ($existing = $this->replay($user, $idempotencyKey, $requestHash))) {
            return $existing;
        }
        $prepared = $this->prepare($input, $supersede['draw_id'] ?? null);

        // The press: the request is received now. The randomness is the first beacon round
        // published after this moment, so nobody (operator or server) could know it when
        // the button was pressed. The time itself is evidence only, never part of the seed.
        $pressedAt = now();
        $roundNumber = $this->beacon->roundAfter($pressedAt->getPreciseTimestamp(6) / 1e6);

        $context = $this->context($prepared, $user, $requestHash) + ['beacon' => $this->beacon->name(), 'beacon_round' => $roundNumber];
        try {
            $round = $this->beacon->waitForRound($roundNumber, config('draw.randomness.wait_seconds'));
        } catch (BeaconUnavailable $exception) {
            $failureId = $this->failures->record(FailureStage::Randomness, $exception, $context);
            $fallback = $this->offerDiceFallback($failureId, $user, $requestHash);
            throw new DrawFailed($failureId, "The public randomness beacon ({$this->beacon->name()}) is not reachable, so no draw was made. "
                .'Retry, roll dice in front of the jury and enter them, or use the offline backup.', $exception, $fallback ? ['dice_fallback' => $fallback] : []);
        }

        return $this->drawAndWrite($prepared, $input, $raw, $user, $round, $pressedAt, Verification::Reproducible, [
            'idempotency_key' => $idempotencyKey,
            'request_hash' => $requestHash,
            'supersedes_draw_id' => $supersede['draw_id'] ?? null,
            'supersede_reason' => $supersede['reason'] ?? null,
        ], $supersede ? AuditAction::DrawSuperseded : AuditAction::DrawCreated, $context, $idempotencyKey);
    }

    /**
     * The same draw, after the beacon failed: the randomness is dice rolled in front of the
     * jury and the officials. Only
     * for the official whose draw failed, with the same request, once, before the fallback expires.
     *
     * @param  array<array-key, string>  $witnesses
     * @param  array<string, mixed>  $input
     * @param  array<string, mixed>  $raw
     */
    public function createWithDice(array $input, array $raw, User $user, string $failureId, Dice $dice, array $witnesses, string $reason): Draw
    {
        $requestHash = self::requestHash($raw);
        $fallback = $this->fallbacks->find($failureId);
        if (! $fallback || (int) $fallback->user_id !== $user->id) {
            throw new DrawConflict('There is no dice fallback for this failure. Only the official whose draw failed can enter dice for it.');
        }
        if ($fallback->request_hash !== $requestHash) {
            throw new DrawConflict('The start list or settings changed since the draw failed. Make a new draw.');
        }
        // The answer to an earlier entry of the same dice was lost: return that draw, never a second one.
        if ($fallback->draw_id !== null && ($drawn = $this->draws->find($fallback->draw_id)) && ($drawn->details['dice'] ?? null) === $dice->digits) {
            return $drawn->setAttribute('replayed', true);
        }
        if (! $fallback->isOpen()) {
            throw new DrawConflict('This dice fallback was already used or has expired. Make a new draw.');
        }
        $prepared = $this->prepare($input, null);
        $context = $this->context($prepared, $user, $requestHash) + ['dice_fallback' => $fallback->failure_id];

        return $this->drawAndWrite($prepared, $input, $raw, $user, $dice->round(), now(), Verification::WitnessedDice, [
            'request_hash' => $requestHash,
            'details' => [
                'dice' => $dice->digits,
                'randomness_fallback' => [
                    'failure_id' => $fallback->failure_id,
                    'beacon' => $fallback->beacon,
                    'reason' => $reason,
                    'witnesses' => array_values($witnesses),
                    'entered_by' => $user->email,
                ],
            ],
        ], AuditAction::DrawCreatedWithDice, $context, null, function (Draw $draw) use ($fallback) {
            if (! $this->fallbacks->markUsed($fallback->failure_id, $draw->id)) {
                throw new DrawConflict('This dice fallback was already used.');
            }
        });
    }

    /** @param  array<string, mixed>  $raw */
    public static function requestHash(array $raw): string
    {
        return hash('sha256', json_encode($raw));
    }

    /**
     * Everything that does not depend on the randomness, checked before any is spent.
     *
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    private function prepare(array $input, ?string $supersedesDrawId): array
    {
        $mode = DrawMode::fromInput($input['mode'] ?? null);
        $athletes = StartList::normalize($input['athletes']);
        $ruleSet = $this->ruleSets->resolve($input);
        $this->guard->assertNoOfficialDraw($mode, $input['competition'] ?? null, $supersedesDrawId);

        // Dry run with a fixed seed: a rule set that rejects this start list fails
        // here with 422, before any randomness is spent and without a failure record.
        $this->engine->draw($athletes, $ruleSet, str_repeat('0', 64));

        return [
            'mode' => $mode,
            'athletes' => $athletes,
            'rule_set' => $ruleSet,
            'start_list_hash' => StartList::hash($athletes),
            'rule_set_hash' => CanonicalJson::hash($ruleSet),
        ];
    }

    /**
     * @param  array<string, mixed>  $prepared
     * @return array<string, mixed>
     */
    private function context(array $prepared, User $user, string $requestHash): array
    {
        return ['mode' => $prepared['mode'], 'user_id' => $user->id, 'payload_hash' => $requestHash];
    }

    /**
     * Lets the official whose draw failed draw the same request with witnessed dice. Null if it cannot be stored.
     *
     * @return array<string, mixed>
     */
    private function offerDiceFallback(string $failureId, User $user, string $requestHash): ?array
    {
        try {
            $fallback = $this->fallbacks->create([
                'failure_id' => $failureId,
                'user_id' => $user->id,
                'request_hash' => $requestHash,
                'beacon' => $this->beacon->name(),
                'expires_at' => now()->addMinutes(self::DICE_FALLBACK_MINUTES),
            ]);
        } catch (Throwable) {
            return null; // the failure itself may be in the spool: no fallback, the offline backup remains
        }

        return [
            'failure_id' => $failureId,
            'expires_at' => ApiFormat::timestamp($fallback->expires_at),
            'dice_rolls' => Dice::ROLLS,
            'dice_faces' => Dice::FACES,
        ];
    }

    /**
     * @param  array<string, mixed>  $attributes
     * @param  array<string, mixed>  $context
     * @param  array<string, mixed>  $input
     * @param  array<string, mixed>  $prepared
     * @param  array<string, mixed>  $raw
     */
    private function drawAndWrite(array $prepared, array $input, array $raw, User $user, BeaconRound $round, CarbonInterface $drawnAt,
        Verification $verification, array $attributes, AuditAction $action, array $context, ?string $idempotencyKey, ?callable $inTransaction = null): Draw
    {
        $seed = Seed::compute($prepared['start_list_hash'], $prepared['rule_set_hash'], $round->randomness, $round->round);
        $drawn = $this->engine->draw($prepared['athletes'], $prepared['rule_set'], $seed);

        try {
            return $this->writer->write($attributes + [
                'mode' => $prepared['mode'],
                'source' => DrawSource::Automatic,
                'status' => DrawStatus::Completed,
                'verification' => $verification,
                'drawn_at' => $drawnAt,
                'competition' => $input['competition'] ?? null,
                'request_meta' => array_diff_key($raw, array_flip(['athletes', 'mode', 'competition', 'rule_set', 'rule_set_id', 'groups', 'reason', 'reason_code'])) ?: null,
                'rule_set' => $prepared['rule_set'],
                'rule_set_hash' => $prepared['rule_set_hash'],
                'start_list_hash' => $prepared['start_list_hash'],
                'groups' => $drawn['groups'],
                'external_source' => $round->source,
                'external_chain' => $round->chain,
                'external_round' => $round->round,
                'external_randomness' => $round->randomness,
                'external_signature' => $round->proof,
                'seed' => $seed,
                'algorithm' => DrawEngine::ALGORITHM,
                'created_by' => $user->id,
            ], DrawWriter::resultRows($drawn['results'], $prepared['athletes'], $raw['athletes']), $user, $action, $inTransaction);
        } catch (DrawConflict $exception) {
            throw $exception;
        } catch (Throwable $exception) {
            // Two requests with the same key raced; the first one won and is the draw.
            if ($exception instanceof UniqueConstraintViolationException && $idempotencyKey !== null
                && ($existing = $this->replay($user, $idempotencyKey, $context['payload_hash']))) {
                return $existing;
            }
            $failureId = $this->failures->record(FailureStage::Persist, $exception, $context);
            throw new DrawFailed($failureId, 'The draw could not be stored, so it does not exist. It has been recorded as a failure.', $exception);
        }
    }

    /**
     * A retry with the same Idempotency-Key returns the stored draw instead of
     * drawing again, so a lost response can never become a second draw.
     */
    private function replay(User $user, string $key, string $requestHash): ?Draw
    {
        $draw = $this->draws->findByIdempotencyKey($user->id, $key);
        if ($draw && $draw->request_hash !== $requestHash) {
            throw new IdempotencyConflict('This Idempotency-Key was already used for a different request.');
        }
        $draw?->setAttribute('replayed', true);

        return $draw;
    }
}
