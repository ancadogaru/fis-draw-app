<?php

namespace App\Services;

use App\Domain\Drand\DrandClient;
use App\Domain\Draw\CanonicalJson;
use App\Domain\Draw\DrawEngine;
use App\Domain\Draw\RuleSet;
use App\Domain\Draw\Seed;
use App\Domain\Draw\StartList;
use App\Models\Draw;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

/**
 * The one-shot draw behind POST /draws.
 *
 * There is no prior public commitment, so the draw is labelled
 * "reproducible": anyone can recompute it from the published evidence, but it
 * does not prove the operator did not retry. Ceremony draws are "committed".
 */
class DrawService
{
    public function __construct(
        private readonly DrawEngine $engine,
        private readonly DrandClient $drand,
    ) {}

    /**
     * @param  array<string, mixed>  $input  validated request
     * @param  array<string, mixed>  $raw  the request body as sent, echoed back in the response
     */
    public function create(array $input, array $raw, User $user, ?string $idempotencyKey = null): Draw
    {
        $requestHash = hash('sha256', json_encode($raw));
        if ($idempotencyKey !== null && ($existing = $this->replay($user, $idempotencyKey, $requestHash))) {
            return $existing;
        }

        $athletes = StartList::normalize($input['athletes']);
        $ruleSet = RuleSet::resolve($input['rule_set'] ?? null, $input['groups'] ?? null);
        $startListHash = StartList::hash($athletes);
        $ruleSetHash = CanonicalJson::hash($ruleSet);

        // Dry run with a fixed seed: a rule set that rejects this start list fails
        // here with 422, before any randomness is spent.
        $this->engine->draw($athletes, $ruleSet, str_repeat('0', 64));

        $secret = bin2hex(random_bytes(32));
        $round = $this->drand->latest();
        $seed = Seed::compute($startListHash, $ruleSetHash, $secret, $round->randomness, $round->round);
        $drawn = $this->engine->draw($athletes, $ruleSet, $seed);

        $inputByCode = [];
        foreach ($raw['athletes'] as $a) {
            $inputByCode[(string) $a['fis_code']] = $a;
        }
        $canonicalByCode = array_column($athletes, null, 'fis_code');

        try {
            $draw = DB::transaction(function () use ($input, $raw, $idempotencyKey, $requestHash, $user, $ruleSet, $ruleSetHash, $startListHash, $secret, $round, $seed, $drawn, $inputByCode, $canonicalByCode) {
                $draw = Draw::create([
                    'mode' => $input['mode'] ?? 'official',
                    'source' => 'automatic',
                    'status' => 'completed',
                    'verification' => 'reproducible',
                    'competition' => $input['competition'] ?? null,
                    'request_meta' => array_diff_key($raw, array_flip(['athletes', 'mode', 'competition', 'rule_set', 'groups'])) ?: null,
                    'rule_set' => $ruleSet,
                    'rule_set_hash' => $ruleSetHash,
                    'start_list_hash' => $startListHash,
                    'groups' => $drawn['groups'],
                    'server_secret' => $secret,
                    'commitment' => Seed::commitment($secret),
                    'external_source' => 'drand',
                    'external_chain' => $round->chainHash,
                    'external_round' => $round->round,
                    'external_randomness' => $round->randomness,
                    'external_signature' => $round->signature,
                    'seed' => $seed,
                    'algorithm' => DrawEngine::ALGORITHM,
                    'created_by' => $user->id,
                    'created_at' => now(),
                    'idempotency_key' => $idempotencyKey,
                    'request_hash' => $requestHash,
                ]);

                $rows = [];
                foreach ($drawn['results'] as $r) {
                    $c = $canonicalByCode[$r['fis_code']];
                    $rows[] = [
                        'draw_id' => $draw->id,
                        'fis_code' => $r['fis_code'],
                        'name' => $c['name'],
                        'birth_year' => $c['birth_year'],
                        'nation' => $c['nation'],
                        'seeding' => json_encode($c['seeding']),
                        'input' => json_encode($inputByCode[$r['fis_code']]),
                        'rank' => $r['rank'],
                        'seeded' => $r['seeded'],
                        'group_index' => $r['group'],
                        'position_in_group' => $r['position_in_group'],
                        'start_order' => $r['start_order'],
                    ];
                }
                $draw->results()->insert($rows);

                return $draw;
            });
        } catch (UniqueConstraintViolationException $e) {
            // Two requests with the same key raced; the first one won and is the draw.
            if ($idempotencyKey !== null && ($existing = $this->replay($user, $idempotencyKey, $requestHash))) {
                return $existing;
            }
            throw $e;
        }

        // Read back what the database stored, so the 201 body and GET /draws/{id} are identical.
        return Draw::with('results', 'creator')->findOrFail($draw->id);
    }

    /**
     * A retry with the same Idempotency-Key returns the stored draw instead of
     * drawing again, so a lost response can never become a second draw.
     */
    private function replay(User $user, string $key, string $requestHash): ?Draw
    {
        $draw = Draw::with('results', 'creator')->where('created_by', $user->id)->where('idempotency_key', $key)->first();
        if ($draw && $draw->request_hash !== $requestHash) {
            throw new IdempotencyConflict('This Idempotency-Key was already used for a different request.');
        }
        $draw?->setAttribute('replayed', true);

        return $draw;
    }
}
