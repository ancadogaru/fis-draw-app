<?php

namespace Tests\Feature;

use App\Domain\Access\Role;
use App\Domain\Draw\DrawStatus;
use App\Models\Draw;
use App\Models\User;
use App\Services\OfflineImportService;
use Database\Seeders\MonitorSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Mail\Events\MessageSent;
use Illuminate\Support\Facades\Event;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * A lost response: the draw is stored, the TD never saw it. It stays private
 * until the TD confirms it; if they ran the offline backup instead, the import
 * makes the offline draw official and the online one stays public as superseded.
 */
class AcknowledgementTest extends TestCase
{
    use RefreshDatabase;

    /** @var array<string, mixed> */
    private array $competition = ['name' => 'Example GS', 'codex' => '0042', 'date' => '2027-01-09'];

    private User $delegate;

    protected function setUp(): void
    {
        parent::setUp();
        $this->fakeDrand();
        $this->delegate = $this->official();
        Sanctum::actingAs($this->delegate);
    }

    private function onlineDraw(): string
    {
        return $this->postJson('/draws', ['athletes' => $this->athletes(10), 'competition' => $this->competition])->assertCreated()->json('id');
    }

    private function asAnonymous(): void
    {
        $this->app['auth']->forgetGuards();
    }

    public function test_an_unconfirmed_draw_is_private_and_public_once_confirmed(): void
    {
        $id = $this->onlineDraw();
        $this->getJson("/draws/$id")->assertOk()->assertJsonPath('acknowledged', false); // the TD can reload it

        $this->asAnonymous();
        $this->getJson("/draws/$id")->assertNotFound();
        $this->getJson("/draws/$id/verify")->assertNotFound();
        $this->getJson('/draws')->assertOk()->assertJsonCount(0, 'data');

        Sanctum::actingAs($this->delegate);
        $this->postJson("/draws/$id/acknowledge")->assertOk()->assertJsonPath('acknowledged', true);
        $this->assertDatabaseHas('audit_events', ['action' => 'draw.acknowledged', 'subject_id' => $id, 'actor_id' => $this->delegate->id]);

        $this->asAnonymous();
        $this->getJson("/draws/$id")->assertOk()->assertJsonPath('acknowledged', true);
        $this->getJson("/draws/$id/verify")->assertOk()->assertJsonPath('verified', true);
        $this->getJson('/draws')->assertJsonCount(1, 'data')->assertJsonPath('data.0.acknowledged', true);
    }

    public function test_confirming_twice_is_harmless_and_audited_once(): void
    {
        $id = $this->onlineDraw();
        $this->postJson("/draws/$id/acknowledge")->assertOk();
        $this->postJson("/draws/$id/acknowledge")->assertOk()->assertJsonPath('acknowledged', true);
        $this->assertDatabaseCount('audit_events', 2); // draw.created + one draw.acknowledged
    }

    public function test_only_the_drawing_official_or_an_admin_can_confirm(): void
    {
        $id = $this->onlineDraw();
        Sanctum::actingAs($this->official());
        $this->postJson("/draws/$id/acknowledge")->assertForbidden();

        Sanctum::actingAs(User::factory()->create(['role' => Role::Admin]));
        $this->postJson("/draws/$id/acknowledge")->assertOk();

        $this->asAnonymous();
        $this->postJson("/draws/$id/acknowledge")->assertUnauthorized();
    }

    public function test_an_unconfirmed_online_draw_is_replaced_only_by_an_admin_with_a_reason_and_alerts_support(): void
    {
        Event::fake([MessageSent::class]);
        $this->seed(MonitorSeeder::class); // the on-call recipient
        $online = $this->onlineDraw();
        $export = $this->buildOfflineExport($this->competition);
        $reason = 'Connection lost before the TD saw the draw (jury decision 2).';

        // The official who drew cannot swap the online result for an offline one, with or without a reason.
        $this->postJson('/draws/offline', $export)->assertStatus(409);
        $this->postJson('/draws/offline?supersede_reason='.urlencode($reason), $export)->assertForbidden();
        $this->assertSame(DrawStatus::Completed, Draw::findOrFail($online)->status);
        Event::assertNotDispatched(MessageSent::class);

        Sanctum::actingAs(User::factory()->create(['role' => Role::Admin]));
        $this->postJson('/draws/offline', $export)->assertStatus(409);
        $offline = $this->postJson('/draws/offline?supersede_reason='.urlencode($reason), $export)->assertCreated()
            ->assertJsonPath('acknowledged', true)
            ->assertJsonPath('supersedes_draw_id', $online)
            ->json('id');

        $old = Draw::findOrFail($online);
        $this->assertSame(DrawStatus::Superseded, $old->status);
        $this->assertSame(OfflineImportService::CONNECTION_LOST.' '.$reason, Draw::findOrFail($offline)->supersede_reason);
        $this->assertDatabaseHas('audit_events', ['action' => 'draw.offline_imported', 'subject_id' => $offline]);
        Event::assertDispatched(MessageSent::class, fn ($event) => str_contains($event->message->getSubject(), 'Online draw replaced by an offline draw'));

        // The replaced draw is not hidden: it stays public, marked superseded, and links to the official one.
        $this->asAnonymous();
        $this->getJson("/draws/$online")->assertOk()->assertJsonPath('status', 'superseded')->assertJsonPath('superseded_by', $offline);
        $this->getJson("/draws/$online/verify")->assertOk()->assertJsonPath('verified', true);

        // And it can no longer be confirmed.
        Sanctum::actingAs($this->delegate);
        $this->postJson("/draws/$online/acknowledge")->assertStatus(409);
    }

    public function test_every_replacement_alerts_again(): void
    {
        Event::fake([MessageSent::class]);
        $this->seed(MonitorSeeder::class);

        $admin = User::factory()->create(['role' => Role::Admin]);
        foreach (['0042', '0043'] as $codex) {
            $competition = ['codex' => $codex] + $this->competition;
            Sanctum::actingAs($this->delegate);
            $this->postJson('/draws', ['athletes' => $this->athletes(10), 'competition' => $competition])->assertCreated();
            Sanctum::actingAs($admin);
            $this->postJson('/draws/offline?supersede_reason='.urlencode('Connection lost at the venue.'), $this->buildOfflineExport($competition))->assertCreated();
        }
        Event::assertDispatchedTimes(MessageSent::class, 2);
    }

    public function test_a_confirmed_online_draw_is_not_replaced_without_an_admin_and_a_reason(): void
    {
        Event::fake([MessageSent::class]);
        $this->seed(MonitorSeeder::class);
        $online = $this->onlineDraw();
        $this->postJson("/draws/$online/acknowledge")->assertOk();
        $export = $this->buildOfflineExport($this->competition);

        $this->postJson('/draws/offline', $export)->assertStatus(409);
        $this->postJson('/draws/offline?supersede_reason='.urlencode('The TD asked for it'), $export)->assertForbidden();

        Sanctum::actingAs(User::factory()->create(['role' => Role::Admin]));
        $this->postJson('/draws/offline?supersede_reason=short', $export)->assertUnprocessable();
        $offline = $this->postJson('/draws/offline?supersede_reason='.urlencode('Online draw used a wrong start list (jury decision 3).'), $export)
            ->assertCreated()->json('id');

        $this->assertSame('[admin_override] Online draw used a wrong start list (jury decision 3).', Draw::findOrFail($offline)->supersede_reason);
        $this->assertSame(DrawStatus::Superseded, Draw::findOrFail($online)->status);
        Event::assertDispatchedTimes(MessageSent::class, 1);
    }

    public function test_offline_and_manual_draws_are_confirmed_when_entered(): void
    {
        $this->postJson('/draws/offline', $this->buildOfflineExport())->assertCreated()->assertJsonPath('acknowledged', true);

        $athletes = array_map(fn ($athlete, $index) => $athlete + ['start_order' => $index + 1], $this->athletes(3), range(0, 2));
        $this->postJson('/draws/manual', ['athletes' => $athletes, 'method' => 'Numbered tokens from a bag', 'drawn_at' => '2027-01-09T09:10:00Z'])
            ->assertCreated()->assertJsonPath('acknowledged', true);

        $this->assertDatabaseCount('audit_events', 4); // two draws, each with its draw.acknowledged
    }
}
