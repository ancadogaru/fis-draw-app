<?php

namespace Tests\Feature;

use App\Domain\Access\Role;
use App\Domain\Audit\AuditAction;
use App\Domain\Audit\AuditSubject;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class AuditEventsTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $official;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = User::factory()->create(['role' => Role::Admin, 'email' => 'admin@example.org']);
        $this->official = User::factory()->create(['role' => Role::Official, 'email' => 'td@example.org']);
        $audit = app(AuditLogger::class);
        for ($number = 1; $number <= 30; $number++) {
            $audit->record(AuditAction::DrawCreated, $this->official, AuditSubject::Draw, "d$number");
        }
        $audit->record(AuditAction::DrawSuperseded, $this->admin, AuditSubject::Draw, 'd1');
        $audit->record(AuditAction::RuleSetPublished, null);
    }

    public function test_events_come_newest_first_page_by_page(): void
    {
        Sanctum::actingAs($this->admin);

        $first = $this->getJson('/audit-events?per_page=10')->assertOk();
        $first->assertJsonPath('meta.total', 32)->assertJsonPath('meta.last_page', 4)->assertJsonPath('meta.page', 1);
        $this->assertCount(10, $first->json('data'));
        $this->assertSame(AuditAction::RuleSetPublished->value, $first->json('data.0.action'));

        $last = $this->getJson('/audit-events?per_page=10&page=4')->assertOk();
        $this->assertCount(2, $last->json('data'));
        $this->assertSame('d1', $last->json('data.1.subject_id'));
    }

    public function test_events_can_be_filtered_by_actor(): void
    {
        Sanctum::actingAs($this->admin);

        $this->getJson('/audit-events?actor=td@example.org')->assertOk()->assertJsonPath('meta.total', 30);
        $admin = $this->getJson('/audit-events?actor=admin@example.org')->assertOk()->assertJsonPath('meta.total', 1);
        $this->assertSame('draw.superseded', $admin->json('data.0.action'));
        $system = $this->getJson('/audit-events?actor=system')->assertOk()->assertJsonPath('meta.total', 1);
        $this->assertNull($system->json('data.0.actor_label'));
        $this->getJson('/audit-events?actor=nobody@example.org')->assertOk()->assertJsonPath('meta.total', 0);
    }

    public function test_actors_lists_everyone_in_the_trail_with_counts(): void
    {
        Sanctum::actingAs($this->admin);

        $this->getJson('/audit-events/actors')->assertOk()->assertExactJson(['data' => [
            ['actor' => 'admin@example.org', 'events' => 1],
            ['actor' => 'system', 'events' => 1],
            ['actor' => 'td@example.org', 'events' => 30],
        ]]);
    }

    public function test_page_size_is_limited(): void
    {
        Sanctum::actingAs($this->admin);

        $this->getJson('/audit-events?per_page=500')->assertUnprocessable();
        $this->getJson('/audit-events?page=0')->assertUnprocessable();
    }

    public function test_only_admins_can_read_the_trail(): void
    {
        $this->getJson('/audit-events')->assertUnauthorized();
        Sanctum::actingAs($this->official);
        $this->getJson('/audit-events')->assertForbidden();
        $this->getJson('/audit-events/actors')->assertForbidden();
    }
}
