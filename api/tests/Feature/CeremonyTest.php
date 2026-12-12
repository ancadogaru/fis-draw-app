<?php

namespace Tests\Feature;

use App\Models\Ceremony;
use App\Models\Draw;
use App\Models\DrawFailure;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class CeremonyTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->fakeDrand();
        config(['draw.ceremony.reveal_wait_seconds' => 0]);
    }

    public function test_full_ceremony_commit_open_press_reveal(): void
    {
        Sanctum::actingAs($this->official());
        $c = $this->postJson('/ceremonies', ['athletes' => $this->athletes(16)])->assertCreated()->json();

        $this->assertSame('committed', $c['status']);
        $this->assertNull($c['server_secret'], 'the secret stays sealed before the draw');
        $this->assertMatchesRegularExpression('/^[0-9a-f]{64}$/', $c['commitment']);

        $this->postJson("/ceremonies/{$c['id']}/trigger")->assertStatus(409); // window not open yet
        $this->postJson("/ceremonies/{$c['id']}/open")->assertOk()->assertJsonPath('status', 'open');

        $draw = $this->postJson("/ceremonies/{$c['id']}/trigger")->assertCreated()->json();
        $this->assertSame('committed', $draw['verification']);
        $this->assertSame($c['id'], $draw['ceremony_id']);
        $this->assertSame($c['commitment'], $draw['evidence']['commitment']);
        $this->assertSame($c['commitment'], hash('sha256', hex2bin($draw['evidence']['server_secret'])));

        $after = $this->getJson("/ceremonies/{$c['id']}")->assertOk()->json();
        $this->assertSame('completed', $after['status']);
        $this->assertSame($draw['id'], $after['draw_id']);
        $this->assertSame($draw['evidence']['server_secret'], $after['server_secret']);
        // The round is the first one after the press, fixed at the press.
        $this->assertSame($after['drand_round'], $draw['evidence']['external']['round']);

        $this->getJson("/draws/{$draw['id']}/verify")->assertOk()->assertJsonPath('verified', true)->assertJsonPath('level', 'committed');
    }

    public function test_a_second_press_is_refused(): void
    {
        Sanctum::actingAs($this->official());
        $id = $this->openCeremony();
        $this->postJson("/ceremonies/$id/trigger")->assertCreated();
        $this->postJson("/ceremonies/$id/trigger")->assertStatus(409);
        $this->assertSame(1, Draw::count());
    }

    public function test_a_retried_press_with_the_same_key_returns_the_same_draw(): void
    {
        Sanctum::actingAs($this->official());
        $id = $this->openCeremony();
        $a = $this->withHeader('Idempotency-Key', 'press-1')->postJson("/ceremonies/$id/trigger")->assertCreated()->json('id');
        $b = $this->withHeader('Idempotency-Key', 'press-1')->postJson("/ceremonies/$id/trigger")->assertCreated()->json('id');
        $this->assertSame($a, $b);
        $this->assertSame(1, Draw::count());
    }

    public function test_a_window_that_ends_without_a_press_is_abandoned_on_record(): void
    {
        Sanctum::actingAs($this->official());
        $id = $this->openCeremony();
        $this->travel(11)->minutes();

        $this->postJson("/ceremonies/$id/trigger")->assertStatus(409);
        $this->assertSame('abandoned', Ceremony::find($id)->status);
        $this->assertDatabaseHas('audit_events', ['action' => 'ceremony.abandoned', 'subject_id' => $id]);
    }

    public function test_drand_down_at_reveal_keeps_the_press_and_the_retry_uses_the_same_round(): void
    {
        Sanctum::actingAs($this->official());
        $id = $this->openCeremony();
        $this->drandDown = true;

        $this->postJson("/ceremonies/$id/trigger")->assertStatus(503)->assertJsonStructure(['failure_id']);
        $c = Ceremony::find($id);
        $this->assertSame('pressed', $c->status);
        $this->assertSame(1, DrawFailure::where('stage', 'reveal')->count());
        $this->postJson("/ceremonies/$id/trigger")->assertStatus(409); // still only one press

        $this->drandDown = false;
        $draw = $this->postJson("/ceremonies/$id/reveal")->assertCreated()->json();
        $this->assertSame($c->drand_round, $draw['evidence']['external']['round']);
    }

    public function test_the_ceremony_secret_never_leaks_before_the_draw(): void
    {
        Sanctum::actingAs($this->official());
        $id = $this->openCeremony();
        $body = $this->getJson("/ceremonies/$id")->getContent();
        $this->assertStringNotContainsString(Ceremony::find($id)->server_secret, $body);
    }

    private function openCeremony(): string
    {
        $id = $this->postJson('/ceremonies', ['athletes' => $this->athletes(9), 'mode' => 'test'])->assertCreated()->json('id');
        $this->postJson("/ceremonies/$id/open")->assertOk();

        return $id;
    }
}
