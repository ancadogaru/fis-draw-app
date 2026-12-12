<?php

namespace Tests\Feature;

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

    private array $competition = ['name' => 'Example GS', 'codex' => '0042', 'date' => '2027-01-09'];

    private User $td;

    protected function setUp(): void
    {
        parent::setUp();
        $this->fakeDrand();
        $this->td = $this->official();
        Sanctum::actingAs($this->td);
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

        Sanctum::actingAs($this->td);
        $this->postJson("/draws/$id/acknowledge")->assertOk()->assertJsonPath('acknowledged', true);
        $this->assertDatabaseHas('audit_events', ['action' => 'draw.acknowledged', 'subject_id' => $id, 'actor_id' => $this->td->id]);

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

        Sanctum::actingAs(User::factory()->create(['role' => 'admin']));
        $this->postJson("/draws/$id/acknowledge")->assertOk();

        $this->asAnonymous();
        $this->postJson("/draws/$id/acknowledge")->assertUnauthorized();
    }

    public function test_the_ceremony_page_hides_the_draw_and_secret_until_confirmed(): void
    {
        config(['draw.ceremony.reveal_wait_seconds' => 0]);
        $c = $this->postJson('/ceremonies', ['athletes' => $this->athletes(8)])->json('id');
        $this->postJson("/ceremonies/$c/open")->assertOk();
        $draw = $this->postJson("/ceremonies/$c/trigger")->assertCreated()->json('id');

        $this->asAnonymous();
        $this->getJson("/ceremonies/$c")->assertOk()->assertJsonPath('status', 'completed')
            ->assertJsonPath('draw_id', null)->assertJsonPath('server_secret', null)->assertJsonPath('draw_acknowledged', false);

        Sanctum::actingAs($this->td);
        $this->getJson("/ceremonies/$c")->assertJsonPath('draw_id', $draw); // the TD's control screen recovers it
        $this->postJson("/draws/$draw/acknowledge")->assertOk();

        $this->asAnonymous();
        $this->getJson("/ceremonies/$c")->assertJsonPath('draw_id', $draw)->assertJsonPath('draw_acknowledged', true);
    }

    public function test_an_offline_import_replaces_an_unconfirmed_online_draw_and_alerts_support(): void
    {
        Event::fake([MessageSent::class]);
        $this->seed(MonitorSeeder::class); // the on-call recipient
        $online = $this->onlineDraw();

        $offline = $this->postJson('/draws/offline', $this->buildOfflineExport($this->competition))->assertCreated()
            ->assertJsonPath('acknowledged', true)
            ->assertJsonPath('supersedes_draw_id', $online)
            ->json('id');

        $old = Draw::findOrFail($online);
        $this->assertSame('superseded', $old->status);
        $this->assertSame(OfflineImportService::CONNECTION_LOST, Draw::findOrFail($offline)->supersede_reason);
        $this->assertDatabaseHas('audit_events', ['action' => 'draw.offline_imported', 'subject_id' => $offline]);
        Event::assertDispatched(MessageSent::class, fn ($e) => str_contains($e->message->getSubject(), 'Online draw replaced by an offline draw'));

        // The replaced draw is not hidden: it stays public, marked superseded, and links to the official one.
        $this->asAnonymous();
        $this->getJson("/draws/$online")->assertOk()->assertJsonPath('status', 'superseded')->assertJsonPath('superseded_by', $offline);
        $this->getJson("/draws/$online/verify")->assertOk()->assertJsonPath('verified', true);

        // And it can no longer be confirmed.
        Sanctum::actingAs($this->td);
        $this->postJson("/draws/$online/acknowledge")->assertStatus(409);
    }

    public function test_every_replacement_alerts_again(): void
    {
        Event::fake([MessageSent::class]);
        $this->seed(MonitorSeeder::class);

        foreach (['0042', '0043'] as $codex) {
            $competition = ['codex' => $codex] + $this->competition;
            $this->postJson('/draws', ['athletes' => $this->athletes(10), 'competition' => $competition])->assertCreated();
            $this->postJson('/draws/offline', $this->buildOfflineExport($competition))->assertCreated();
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

        Sanctum::actingAs(User::factory()->create(['role' => 'admin']));
        $this->postJson('/draws/offline?supersede_reason=short', $export)->assertUnprocessable();
        $offline = $this->postJson('/draws/offline?supersede_reason='.urlencode('Online draw used a wrong start list (jury decision 3).'), $export)
            ->assertCreated()->json('id');

        $this->assertSame('[admin_override] Online draw used a wrong start list (jury decision 3).', Draw::findOrFail($offline)->supersede_reason);
        $this->assertSame('superseded', Draw::findOrFail($online)->status);
        Event::assertDispatchedTimes(MessageSent::class, 1);
    }

    public function test_offline_and_manual_draws_are_confirmed_when_entered(): void
    {
        $this->postJson('/draws/offline', $this->buildOfflineExport())->assertCreated()->assertJsonPath('acknowledged', true);

        $athletes = array_map(fn ($a, $i) => $a + ['start_order' => $i + 1], $this->athletes(3), range(0, 2));
        $this->postJson('/draws/manual', ['athletes' => $athletes, 'method' => 'Numbered tokens from a bag', 'drawn_at' => '2027-01-09T09:10:00Z'])
            ->assertCreated()->assertJsonPath('acknowledged', true);

        $this->assertDatabaseCount('audit_events', 4); // two draws, each with its draw.acknowledged
    }
}
