<?php

namespace App\Services;

use App\Domain\Audit\AuditAction;
use App\Domain\Draw\AcknowledgedVia;
use App\Domain\Draw\CanonicalJson;
use App\Domain\Draw\DrawInputException;
use App\Domain\Draw\DrawMode;
use App\Domain\Draw\DrawResultRows;
use App\Domain\Draw\DrawSource;
use App\Domain\Draw\DrawStatus;
use App\Domain\Draw\RuleSet;
use App\Domain\Draw\StartList;
use App\Domain\Draw\Verification;
use App\Models\Draw;
use App\Models\User;
use Illuminate\Support\Carbon;

/**
 * Records a draw made by another method (numbered tokens from a bag, a
 * different tool). Nothing about it can be verified cryptographically: the
 * signed paper protocol is the evidence, and the API says so.
 */
class ManualDrawService
{
    /** A manual draw has no algorithm and no randomness source; these mark it. */
    public const ALGORITHM = 'manual';

    public const NO_RANDOMNESS = 'none';

    public function __construct(
        private readonly DrawWriter $writer,
        private readonly OfficialDrawGuard $guard,
        private readonly DrawAcknowledger $acknowledger,
    ) {}

    /**
     * @param  array<string, mixed>  $input
     * @param  array<string, mixed>  $raw
     */
    public function record(array $input, array $raw, User $user, ?string $protocolPath): Draw
    {
        $mode = DrawMode::fromInput($input['mode'] ?? null);
        $this->guard->assertNoOfficialDraw($mode, $input['competition'] ?? null, null);
        $athletes = StartList::normalize($input['athletes']);
        $ruleSet = RuleSet::resolve($input['rule_set'] ?? null, $input['groups'] ?? null);

        $orders = array_map(fn ($athlete) => (int) $athlete['start_order'], $input['athletes']);
        sort($orders);
        if ($orders !== range(1, count($orders))) {
            throw new DrawInputException('start_order must run 1..n without gaps or repeats.', ['athletes' => ['Invalid start orders.']]);
        }

        $byCode = [];
        foreach ($input['athletes'] as $athlete) {
            $byCode[(string) $athlete['fis_code']] = $athlete;
        }
        $results = [];
        foreach ($athletes as $canonical) {
            $athlete = $byCode[$canonical['fis_code']];
            $results[] = [
                'fis_code' => $canonical['fis_code'], 'rank' => (int) $athlete['start_order'], 'seeded' => false,
                'group' => (int) ($athlete['group'] ?? 1), 'position_in_group' => (int) $athlete['start_order'],
                'start_order' => (int) $athlete['start_order'],
            ];
        }
        usort($results, fn ($result1, $result2) => $result1['start_order'] <=> $result2['start_order']);

        return $this->writer->write([
            'mode' => $mode,
            'source' => DrawSource::Manual,
            'status' => DrawStatus::Completed,
            'acknowledged' => true, // entered by the TD: confirmed by the entry itself
            'verification' => Verification::Manual,
            'competition' => $input['competition'] ?? null,
            'rule_set' => $ruleSet,
            'rule_set_hash' => CanonicalJson::hash($ruleSet),
            'start_list_hash' => StartList::hash($athletes),
            'groups' => [],
            'external_source' => self::NO_RANDOMNESS,
            'algorithm' => self::ALGORITHM,
            'created_by' => $user->id,
            'drawn_at' => Carbon::parse($input['drawn_at'])->utc(),
            'details' => [
                'method' => $input['method'],
                'witnesses' => $input['witnesses'] ?? [],
                'protocol_file' => $protocolPath,
                'entered_by' => $user->name,
            ],
        ], DrawResultRows::from($results, $athletes, $raw['athletes']), $user, AuditAction::DrawManualRecorded,
            fn (Draw $draw) => $this->acknowledger->recordAtCreation($draw, $user, AcknowledgedVia::ManualEntry));
    }
}
