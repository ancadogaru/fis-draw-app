<?php

namespace App\Services\Ceremony;

use App\Domain\Drand\DrandClient;
use App\Domain\Drand\DrandUnavailable;
use App\Domain\Draw\CanonicalJson;
use App\Domain\Draw\DrawEngine;
use App\Domain\Draw\Seed;
use App\Domain\Draw\StartList;
use App\Models\Ceremony;
use App\Models\Draw;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use App\Services\DrawConflict;
use App\Services\DrawWriter;
use App\Services\Failures\DrawFailed;
use App\Services\Failures\FailureRecorder;
use App\Services\OfficialDrawGuard;
use App\Services\RuleSetResolver;
use Illuminate\Support\Facades\DB;

/**
 * The public draw ceremony, with commit-reveal:
 *
 *  1. create: lock the start list and rules, generate the server secret and
 *     publish commitment = SHA-256(secret). The secret stays sealed.
 *  2. open: a window (10 minutes by default) starts.
 *  3. trigger: the first press inside the window is recorded. The drand round
 *     used is the first one published after the press, unknown to everyone
 *     when the secret was fixed. The press time is a record, never an input.
 *  4. reveal: fetch that round, compute the seed and the order, store the draw,
 *     and only then reveal the secret.
 *
 * One commitment can produce one draw. A second press is refused (409). If the
 * window ends without a press, the ceremony is abandoned on record.
 */
class CeremonyService
{
    public function __construct(
        private readonly DrandClient $drand,
        private readonly DrawEngine $engine,
        private readonly DrawWriter $writer,
        private readonly AuditLogger $audit,
        private readonly FailureRecorder $failures,
        private readonly RuleSetResolver $ruleSets,
        private readonly OfficialDrawGuard $guard,
    ) {}

    public function create(array $input, User $user, array $supersede = []): Ceremony
    {
        $mode = $input['mode'] ?? 'official';
        $athletes = StartList::normalize($input['athletes']);
        $ruleSet = $this->ruleSets->resolve($input);
        $this->guard->assertNoOfficialDraw($mode, $input['competition'] ?? null, $supersede['draw_id'] ?? null);
        $this->engine->draw($athletes, $ruleSet, str_repeat('0', 64)); // refuse undrawable lists now, not at the press

        $secret = bin2hex(random_bytes(32));

        return DB::transaction(function () use ($input, $user, $mode, $athletes, $ruleSet, $secret, $supersede) {
            $ceremony = Ceremony::create([
                'mode' => $mode,
                'status' => 'committed',
                'competition' => $input['competition'] ?? null,
                'start_list' => $input['athletes'],
                'start_list_hash' => StartList::hash($athletes),
                'rule_set' => $ruleSet,
                'rule_set_hash' => CanonicalJson::hash($ruleSet),
                'commitment' => Seed::commitment($secret),
                'server_secret' => $secret,
                'window_minutes' => $input['window_minutes'] ?? config('draw.ceremony.window_minutes'),
                'created_by' => $user->id,
                'supersedes_draw_id' => $supersede['draw_id'] ?? null,
                'supersede_reason' => $supersede['reason'] ?? null,
            ]);
            $this->audit->record('ceremony.committed', $user, 'ceremony', $ceremony->id, [
                'mode' => $mode,
                'start_list_hash' => $ceremony->start_list_hash,
                'rule_set_hash' => $ceremony->rule_set_hash,
                'commitment' => $ceremony->commitment,
            ]);

            return $ceremony;
        });
    }

    public function open(Ceremony $ceremony, User $user): Ceremony
    {
        return DB::transaction(function () use ($ceremony, $user) {
            $c = Ceremony::lockForUpdate()->findOrFail($ceremony->id);
            if ($c->status !== 'committed') {
                throw new DrawConflict("The window cannot be opened: the ceremony is {$c->status}.");
            }
            $c->update([
                'status' => 'open',
                'window_opens_at' => now(),
                'window_closes_at' => now()->addMinutes($c->window_minutes),
            ]);
            $this->audit->record('ceremony.window_opened', $user, 'ceremony', $c->id, [
                'window_closes_at' => $c->window_closes_at->toIso8601ZuluString('microsecond'),
            ]);

            return $c;
        });
    }

    /** The one press. Returns the stored draw. */
    public function trigger(Ceremony $ceremony, User $user, ?string $idempotencyKey = null): Draw
    {
        $c = DB::transaction(function () use ($ceremony, $user, $idempotencyKey) {
            $c = Ceremony::lockForUpdate()->findOrFail($ceremony->id);

            if (in_array($c->status, ['pressed', 'completed'], true)) {
                if ($idempotencyKey !== null && $c->press_idempotency_key === $idempotencyKey) {
                    return $c; // a retry of the same press: carry on to the reveal / stored draw
                }
                throw new DrawConflict('This ceremony has already been triggered. A second press is refused.');
            }
            if ($c->windowExpired()) {
                $this->abandonLocked($c, $user);

                return null;
            }
            if ($c->status !== 'open') {
                throw new DrawConflict("The draw window is not open (the ceremony is {$c->status}).");
            }

            $pressedAt = now();
            $c->update([
                'status' => 'pressed',
                'triggered_at' => $pressedAt,
                'triggered_by' => $user->id,
                'drand_round' => $this->drand->roundAfter($pressedAt->getPreciseTimestamp(6) / 1e6),
                'press_idempotency_key' => $idempotencyKey,
            ]);
            $this->audit->record('ceremony.pressed', $user, 'ceremony', $c->id, [
                'triggered_at' => $pressedAt->toIso8601ZuluString('microsecond'),
                'drand_round' => $c->drand_round,
            ]);

            return $c;
        });

        if ($c === null) {
            throw new DrawConflict('The draw window has ended without a press. The commitment is cancelled on record; start a new ceremony.');
        }

        return $c->status === 'completed' ? Draw::with('results', 'creator')->findOrFail($c->draw_id) : $this->reveal($c, $user);
    }

    /**
     * Fetch the round fixed at the press and complete the draw. Safe to retry:
     * the round cannot change, so a retry can only produce the same order.
     */
    public function reveal(Ceremony $c, User $user): Draw
    {
        if ($c->status === 'completed') {
            return Draw::with('results', 'creator')->findOrFail($c->draw_id);
        }
        if ($c->status !== 'pressed') {
            throw new DrawConflict("Nothing to reveal: the ceremony is {$c->status}.");
        }

        $context = ['mode' => $c->mode, 'user_id' => $user->id, 'ceremony_id' => $c->id];
        // The round is published at roundTime(); poll until it is, then give up after
        // reveal_wait_seconds. Only this round can be used, so waiting is safe.
        $deadline = $this->drand->roundTime($c->drand_round) + config('draw.ceremony.reveal_wait_seconds');
        while (true) {
            try {
                $round = $this->drand->round($c->drand_round);
                break;
            } catch (DrandUnavailable $e) {
                if (time() >= $deadline) {
                    $failureId = $this->failures->record('reveal', $e, $context);
                    throw new DrawFailed($failureId, "drand round {$c->drand_round} could not be fetched. The press is recorded and the round is fixed: retry the reveal, or after 2 minutes switch to the backup.", $e);
                }
                usleep(500_000);
            }
        }

        $athletes = StartList::normalize($c->start_list);
        $seed = Seed::compute($c->start_list_hash, $c->rule_set_hash, $c->server_secret, $round->randomness, $round->round);
        $drawn = $this->engine->draw($athletes, $c->rule_set, $seed);

        try {
            return $this->writer->write([
                'mode' => $c->mode,
                'source' => 'automatic',
                'status' => 'completed',
                'verification' => 'committed',
                'ceremony_id' => $c->id,
                'competition' => $c->competition,
                'rule_set' => $c->rule_set,
                'rule_set_hash' => $c->rule_set_hash,
                'start_list_hash' => $c->start_list_hash,
                'groups' => $drawn['groups'],
                'server_secret' => $c->server_secret,
                'commitment' => $c->commitment,
                'external_source' => 'drand',
                'external_chain' => $round->chainHash,
                'external_round' => $round->round,
                'external_randomness' => $round->randomness,
                'external_signature' => $round->signature,
                'seed' => $seed,
                'algorithm' => DrawEngine::ALGORITHM,
                'created_by' => $c->triggered_by,
                'drawn_at' => $c->triggered_at,
                'supersedes_draw_id' => $c->supersedes_draw_id,
                'supersede_reason' => $c->supersede_reason,
            ], DrawWriter::resultRows($drawn['results'], $athletes, $c->start_list), $user, 'draw.created',
                function (Draw $draw) use ($c) {
                    DB::table('ceremonies')->where('id', $c->id)->update([
                        'status' => 'completed', 'draw_id' => $draw->id, 'updated_at' => now(),
                    ]);
                });
        } catch (\Throwable $e) {
            $failureId = $this->failures->record('persist', $e, $context);
            throw new DrawFailed($failureId, 'The draw could not be stored. The press and its round are recorded: retry the reveal.', $e);
        }
    }

    /** Mark open ceremonies whose window ended without a press. */
    public function expireWindows(): int
    {
        $n = 0;
        foreach (Ceremony::where('status', 'open')->where('window_closes_at', '<', now())->pluck('id') as $id) {
            DB::transaction(function () use ($id, &$n) {
                $c = Ceremony::lockForUpdate()->find($id);
                if ($c?->windowExpired()) {
                    $this->abandonLocked($c, null);
                    $n++;
                }
            });
        }

        return $n;
    }

    private function abandonLocked(Ceremony $c, ?User $user): void
    {
        $c->update(['status' => 'abandoned']);
        $this->audit->record('ceremony.abandoned', $user, 'ceremony', $c->id, ['reason' => 'window ended without a press'], $user ? null : 'system');
    }
}
