<?php

namespace App\Services;

use App\Domain\Audit\AuditSubject;
use App\Http\ApiFormat;
use App\Models\AuditEvent;
use App\Models\Draw;
use App\Models\RuleSetVersion;
use App\Models\User;
use App\Repositories\AuditEventRepository;
use App\Repositories\DrawRepository;
use App\Repositories\RuleSetRepository;
use App\Repositories\UserRepository;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/** Read side of the audit trail, shaped for the API. */
class AuditTrailService
{
    public function __construct(
        private readonly AuditEventRepository $events,
        private readonly DrawRepository $draws,
        private readonly UserRepository $users,
        private readonly RuleSetRepository $ruleSets,
    ) {}

    /** @return array{data: mixed, meta: mixed} */
    public function list(?string $actor, int $perPage): array
    {
        $page = $this->events->paginate($actor, $perPage);
        $events = collect($page->items());
        $labels = $this->subjectLabels($events);

        return [
            'data' => $events->map(fn (AuditEvent $event) => $this->row($event, $labels))->values(),
            'meta' => ApiFormat::pageMeta($page),
        ];
    }

    /** Everyone who appears in the trail, for the filter; events with no actor are "system". */
    /** @return list<array{actor: string, events: int}> */
    public function actors(): array
    {
        return $this->events->actors();
    }

    /**
     * @param  array<string, array<int|string, string>>  $labels
     * @return array<string, mixed>
     */
    private function row(AuditEvent $event, array $labels): array
    {
        return [
            'id' => $event->id,
            'occurred_at' => ApiFormat::timestamp(Carbon::parse($event->occurred_at, 'UTC')),
            'action' => $event->action,
            'actor_label' => $event->actor_label,
            'subject_type' => $event->subject_type,
            'subject_id' => $event->subject_id,
            'subject_label' => $labels[$event->subject_type][$event->subject_id] ?? null,
        ];
    }

    /**
     * A readable name for each subject on the page, looked up with one query per subject type.
     *
     * @param  Collection<int, AuditEvent>  $events
     * @return array<string, array<int|string, string>> by subject type, then subject id
     */
    private function subjectLabels(Collection $events): array
    {
        $idsByType = $events
            ->whereNotNull('subject_id')
            ->groupBy('subject_type')
            ->map(fn (Collection $group) => $group->pluck('subject_id')->unique()->values()->all());

        $draws = $this->draws->findMany($idsByType[AuditSubject::Draw->value] ?? []);
        $users = $this->users->findMany($idsByType[AuditSubject::User->value] ?? []);
        $ruleSets = $this->ruleSets->findMany($idsByType[AuditSubject::RuleSet->value] ?? []);

        return [
            AuditSubject::Draw->value => $draws->map(fn (Draw $draw) => $this->drawLabel($draw))->filter()->all(),
            AuditSubject::User->value => $users->map(fn (User $user) => $user->name)->all(),
            AuditSubject::RuleSet->value => $ruleSets->map(fn (RuleSetVersion $ruleSet) => "{$ruleSet->name} (v{$ruleSet->version})")->all(),
        ];
    }

    /** The competition's name and codex, such as "Sölden GS (1234)"; null when the draw has neither. */
    private function drawLabel(Draw $draw): ?string
    {
        $name = $draw->competition['name'] ?? null;
        $codex = $draw->competition['codex'] ?? null;

        $parts = array_filter([
            $name,
            $codex === null ? null : "({$codex})",
        ]);

        return $parts === [] ? null : implode(' ', $parts);
    }
}
