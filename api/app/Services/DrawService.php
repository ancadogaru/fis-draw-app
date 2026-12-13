<?php

namespace App\Services;

use App\Domain\Draw\CanonicalJson;
use App\Domain\Draw\DrawEngine;
use App\Domain\Draw\RandomStream;
use App\Domain\Draw\Seed;
use App\Domain\Draw\StartList;
use App\Domain\Randomness\BeaconUnavailable;
use App\Domain\Randomness\RandomnessBeacon;
use App\Enums\AuditAction;
use App\Enums\DrawMode;
use App\Enums\DrawSource;
use App\Enums\DrawStatus;
use App\Enums\FailureStage;
use App\Enums\Verification;
use App\Models\Draw;
use App\Models\User;
use App\Repositories\DrawRepository;
use App\Services\Failures\DrawFailed;
use App\Services\Failures\FailureRecorder;
use Illuminate\Database\UniqueConstraintViolationException;
use Throwable;

/**
 * The one-shot draw behind POST /draws.
 *
 * There is no prior public commitment, so the draw is labelled
 * "reproducible": anyone can recompute it from the published evidence, but it
 * does not prove the operator did not retry.
 */
class DrawService
{
    public function __construct(
        private readonly DrawEngine $engine,
        private readonly RandomnessBeacon $beacon,
        private readonly DrawWriter $writer,
        private readonly FailureRecorder $failures,
        private readonly RuleSetResolver $ruleSets,
        private readonly OfficialDrawGuard $guard,
        private readonly DrawRepository $draws,
    ) {}

    /**
     * @param  array<string, mixed>  $input  validated request
     * @param  array<string, mixed>  $raw  the request body as sent, echoed back in the response
     */
    public function create(array $input, array $raw, User $user, ?string $idempotencyKey = null, array $supersede = []): Draw
    {
        $requestHash = hash('sha256', json_encode($raw));
        if ($idempotencyKey !== null && ($existing = $this->replay($user, $idempotencyKey, $requestHash))) {
            return $existing;
        }

        $mode = DrawMode::fromInput($input['mode'] ?? null);
        $athletes = StartList::normalize($input['athletes']);
        $ruleSet = $this->ruleSets->resolve($input);
        $startListHash = StartList::hash($athletes);
        $ruleSetHash = CanonicalJson::hash($ruleSet);
        $this->guard->assertNoOfficialDraw($mode, $input['competition'] ?? null, $supersede['draw_id'] ?? null);

        // Dry run with a fixed seed: a rule set that rejects this start list fails
        // here with 422, before any randomness is spent and without a failure record.
        $this->engine->draw($athletes, $ruleSet, str_repeat('0', 64));

        // The press: the request is received now. The randomness is the first beacon round
        // published after this moment, so nobody (operator or server) could know it when
        // the button was pressed. The time itself is evidence only, never part of the seed.
        $pressedAt = now();
        $roundNumber = $this->beacon->roundAfter($pressedAt->getPreciseTimestamp(6) / 1e6);
        $secret = bin2hex(random_bytes(RandomStream::SEED_BYTES));

        $context = ['mode' => $mode, 'user_id' => $user->id, 'payload_hash' => $requestHash, 'beacon' => $this->beacon->name(), 'beacon_round' => $roundNumber];
        try {
            $round = $this->beacon->waitForRound($roundNumber, config('draw.randomness.wait_seconds'));
        } catch (BeaconUnavailable $e) {
            $failureId = $this->failures->record(FailureStage::Randomness, $e, $context);
            throw new DrawFailed($failureId, "The public randomness beacon ({$this->beacon->name()}) is not reachable, so no draw was made. Retry, or use the offline backup.", $e);
        }

        $seed = Seed::compute($startListHash, $ruleSetHash, $secret, $round->randomness, $round->round);
        $drawn = $this->engine->draw($athletes, $ruleSet, $seed);

        try {
            return $this->writer->write([
                'mode' => $mode,
                'source' => DrawSource::Automatic,
                'status' => DrawStatus::Completed,
                'verification' => Verification::Reproducible,
                'drawn_at' => $pressedAt,
                'competition' => $input['competition'] ?? null,
                'request_meta' => array_diff_key($raw, array_flip(['athletes', 'mode', 'competition', 'rule_set', 'rule_set_id', 'groups', 'reason', 'reason_code'])) ?: null,
                'rule_set' => $ruleSet,
                'rule_set_hash' => $ruleSetHash,
                'start_list_hash' => $startListHash,
                'groups' => $drawn['groups'],
                'server_secret' => $secret,
                'commitment' => Seed::commitment($secret),
                'external_source' => $round->source,
                'external_chain' => $round->chain,
                'external_round' => $round->round,
                'external_randomness' => $round->randomness,
                'external_signature' => $round->proof,
                'seed' => $seed,
                'algorithm' => DrawEngine::ALGORITHM,
                'created_by' => $user->id,
                'idempotency_key' => $idempotencyKey,
                'request_hash' => $requestHash,
                'supersedes_draw_id' => $supersede['draw_id'] ?? null,
                'supersede_reason' => $supersede['reason'] ?? null,
            ], DrawWriter::resultRows($drawn['results'], $athletes, $raw['athletes']), $user, $supersede ? AuditAction::DrawSuperseded : AuditAction::DrawCreated);
        } catch (Throwable $e) {
            // Two requests with the same key raced; the first one won and is the draw.
            if ($e instanceof UniqueConstraintViolationException && $idempotencyKey !== null
                && ($existing = $this->replay($user, $idempotencyKey, $requestHash))) {
                return $existing;
            }
            $failureId = $this->failures->record(FailureStage::Persist, $e, $context);
            throw new DrawFailed($failureId, 'The draw could not be stored, so it does not exist. It has been recorded as a failure.', $e);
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
