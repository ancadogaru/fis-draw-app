<?php

namespace App\Services\RuleSets;

use App\Domain\Draw\CanonicalJson;
use App\Domain\Draw\RuleSet;
use App\Models\RuleSetVersion;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use Illuminate\Support\Facades\DB;

/**
 * Publishes rule set versions. A published version is read-only, so a change
 * is always a new version of the same key. Publishing the same name and
 * definition as the latest version is a no-op, which makes fixture loading
 * safe to repeat.
 */
class RuleSetPublisher
{
    public function __construct(private readonly AuditLogger $audit) {}

    /**
     * @param  array{key: string, name: string, sector?: ?string, discipline?: ?string, definition: array}  $data
     * @return array{0: RuleSetVersion, 1: bool} the version, and whether it was created now
     */
    public function publish(array $data, ?User $actor, bool $isExample = false, ?string $actorLabel = null): array
    {
        RuleSet::resolve($data['definition'], null); // throws DrawInputException when invalid

        return DB::transaction(function () use ($data, $actor, $isExample, $actorLabel) {
            $latest = RuleSetVersion::where('key', $data['key'])->orderByDesc('version')->lockForUpdate()->first();
            if ($latest && $latest->name === $data['name']
                && CanonicalJson::encode($latest->definition) === CanonicalJson::encode($data['definition'])) {
                return [$latest, false];
            }

            $rs = RuleSetVersion::create([
                'key' => $data['key'],
                'version' => ($latest->version ?? 0) + 1,
                'name' => $data['name'],
                'sector' => $data['sector'] ?? null,
                'discipline' => $data['discipline'] ?? null,
                'definition' => $data['definition'],
                'is_example' => $isExample,
                'created_by' => $actor?->id,
                'published_at' => now(),
            ]);
            $this->audit->record('rule_set.published', $actor, 'rule_set', (string) $rs->id,
                ['key' => $rs->key, 'version' => $rs->version, 'example' => $isExample], $actorLabel);

            return [$rs, true];
        });
    }
}
