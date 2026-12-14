<?php

namespace App\Services\RuleSets;

use App\Domain\Audit\AuditAction;
use App\Domain\Audit\AuditSubject;
use App\Domain\Draw\CanonicalJson;
use App\Domain\Draw\RuleSet;
use App\Models\RuleSetVersion;
use App\Models\User;
use App\Repositories\Database;
use App\Repositories\RuleSetRepository;
use App\Services\Audit\AuditLogger;

/**
 * Publishes rule set versions. A published version is read-only, so a change
 * is always a new version of the same key. Publishing the same name and
 * definition as the latest version is a no-op, which makes fixture loading
 * safe to repeat.
 */
class RuleSetPublisher
{
    public function __construct(
        private readonly AuditLogger $audit,
        private readonly RuleSetRepository $ruleSets,
        private readonly Database $database,
    ) {}

    /**
     * @param  array{key: string, name: string, sector?: ?string, discipline?: ?string, definition: array<string, mixed>}  $data
     * @return array{0: RuleSetVersion, 1: bool} the version, and whether it was created now
     */
    public function publish(array $data, ?User $actor, bool $isExample = false, ?string $actorLabel = null): array
    {
        RuleSet::resolve($data['definition'], null); // throws DrawInputException when invalid

        return $this->database->transaction(function () use ($data, $actor, $isExample, $actorLabel) {
            $latest = $this->ruleSets->latestVersionForUpdate($data['key']);
            if ($latest && $latest->name === $data['name']
                && CanonicalJson::encode($latest->definition) === CanonicalJson::encode($data['definition'])) {
                return [$latest, false];
            }

            $version = $this->ruleSets->create([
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
            $this->audit->record(AuditAction::RuleSetPublished, $actor, AuditSubject::RuleSet, (string) $version->id,
                ['key' => $version->key, 'version' => $version->version, 'example' => $isExample], $actorLabel);

            return [$version, true];
        });
    }
}
