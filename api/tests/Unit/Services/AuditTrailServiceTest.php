<?php

namespace Tests\Unit\Services;

use App\Models\AuditEvent;
use App\Models\Draw;
use App\Models\RuleSetVersion;
use App\Models\User;
use App\Repositories\AuditEventRepository;
use App\Repositories\DrawRepository;
use App\Repositories\RuleSetRepository;
use App\Repositories\UserRepository;
use App\Services\AuditTrailService;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(AuditTrailService::class)]
class AuditTrailServiceTest extends TestCase
{
    /**
     * @param  list<AuditEvent>  $events
     * @param  array<string, Draw>  $draws
     * @param  array<int, User>  $users
     * @param  array<int, RuleSetVersion>  $ruleSets
     */
    private function service(array $events = [], array $draws = [], array $users = [], array $ruleSets = []): AuditTrailService
    {
        $eventRepository = $this->createStub(AuditEventRepository::class);
        $eventRepository->method('paginate')->willReturn(new LengthAwarePaginator($events, count($events), 25, 1));
        $drawRepository = $this->createStub(DrawRepository::class);
        $drawRepository->method('findMany')->willReturn(new Collection($draws));
        $userRepository = $this->createStub(UserRepository::class);
        $userRepository->method('findMany')->willReturn(new Collection($users));
        $ruleSetRepository = $this->createStub(RuleSetRepository::class);
        $ruleSetRepository->method('findMany')->willReturn(new Collection($ruleSets));

        return new AuditTrailService($eventRepository, $drawRepository, $userRepository, $ruleSetRepository);
    }

    private function event(int $id, ?string $subjectType, ?string $subjectId): AuditEvent
    {
        return (new AuditEvent)->forceFill([
            'id' => $id,
            'occurred_at' => '2026-12-01 10:00:00',
            'action' => 'draw.created',
            'actor_label' => 'official@example.test',
            'subject_type' => $subjectType,
            'subject_id' => $subjectId,
        ]);
    }

    public function test_lists_rows_for_one_actor_with_page_meta(): void
    {
        $events = $this->createMock(AuditEventRepository::class);
        $events->expects($this->once())->method('paginate')->with('official@example.test', 25)
            ->willReturn(new LengthAwarePaginator([$this->event(7, 'draw', 'a')], 1, 25, 1));
        $draws = $this->createStub(DrawRepository::class);
        $draws->method('findMany')->willReturn(new Collection);
        $users = $this->createStub(UserRepository::class);
        $users->method('findMany')->willReturn(new Collection);
        $ruleSets = $this->createStub(RuleSetRepository::class);
        $ruleSets->method('findMany')->willReturn(new Collection);

        $page = (new AuditTrailService($events, $draws, $users, $ruleSets))->list('official@example.test', 25);

        $this->assertSame(['page' => 1, 'last_page' => 1, 'per_page' => 25, 'total' => 1], $page['meta']);
        $this->assertSame(
            ['id', 'occurred_at', 'action', 'actor_label', 'subject_type', 'subject_id', 'subject_label'],
            array_keys($page['data']->first()),
        );
        $this->assertSame('draw.created', $page['data']->first()['action']);
    }

    public function test_looks_up_each_subject_once_per_type(): void
    {
        $events = $this->createStub(AuditEventRepository::class);
        $events->method('paginate')->willReturn(new LengthAwarePaginator([
            $this->event(1, 'draw', 'a'),
            $this->event(2, 'draw', 'a'),
            $this->event(3, 'draw', 'b'),
            $this->event(4, 'user', '1'),
            $this->event(5, null, null),
        ], 5, 25, 1));
        $draws = $this->createMock(DrawRepository::class);
        $draws->expects($this->once())->method('findMany')->with(['a', 'b'])->willReturn(new Collection);
        $users = $this->createMock(UserRepository::class);
        $users->expects($this->once())->method('findMany')->with(['1'])->willReturn(new Collection);
        $ruleSets = $this->createMock(RuleSetRepository::class);
        $ruleSets->expects($this->once())->method('findMany')->with([])->willReturn(new Collection);

        (new AuditTrailService($events, $draws, $users, $ruleSets))->list(null, 25);
    }

    public function test_labels_draws_users_and_rule_sets(): void
    {
        $service = $this->service(
            events: [
                $this->event(1, 'draw', 'a'),
                $this->event(2, 'draw', 'b'),
                $this->event(3, 'user', '1'),
                $this->event(4, 'rule_set', '6'),
                $this->event(5, null, null),
            ],
            draws: [
                'a' => (new Draw)->forceFill(['competition' => ['name' => 'Sölden GS', 'codex' => '1234']]),
                'b' => (new Draw)->forceFill(['competition' => ['codex' => '5678']]),
            ],
            users: [1 => (new User)->forceFill(['name' => 'Demo Admin'])],
            ruleSets: [6 => (new RuleSetVersion)->forceFill(['name' => 'Top 30 reversed', 'version' => 2])],
        );

        $labels = $service->list(null, 25)['data']->pluck('subject_label')->all();

        $this->assertSame(['Sölden GS (1234)', '(5678)', 'Demo Admin', 'Top 30 reversed (v2)', null], $labels);
    }

    public function test_a_subject_that_is_gone_or_has_no_competition_has_no_label(): void
    {
        $service = $this->service(
            events: [
                $this->event(1, 'draw', 'gone'),
                $this->event(2, 'draw', 'bare'),
            ],
            draws: ['bare' => (new Draw)->forceFill(['competition' => null])],
        );

        $labels = $service->list(null, 25)['data']->pluck('subject_label')->all();

        $this->assertSame([null, null], $labels);
    }

    public function test_actors_come_straight_from_the_repository(): void
    {
        $events = $this->createStub(AuditEventRepository::class);
        $events->method('actors')->willReturn(['system', 'admin@example.test']);
        $others = [
            $this->createStub(DrawRepository::class),
            $this->createStub(UserRepository::class),
            $this->createStub(RuleSetRepository::class),
        ];

        $this->assertSame(['system', 'admin@example.test'], (new AuditTrailService($events, ...$others))->actors());
    }
}
