<?php

namespace Tests\Feature;

use App\Domain\Access\Role;
use App\Domain\Draw\CanonicalJson;
use App\Domain\Draw\DrawEngine;
use App\Domain\Draw\Seed;
use App\Models\Draw;
use App\Models\DrawFailure;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Laravel\Sanctum\Sanctum;
use LogicException;
use Tests\TestCase;

class DrawApiTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->fakeDrand();
    }

    public function test_post_draws_returns_the_payload_with_a_start_order_on_every_athlete(): void
    {
        Sanctum::actingAs($this->official());
        $athletes = $this->athletes(20);
        $athletes[0]['team'] = 'unknown fields are not published';
        $athletes[0]['seeding'] = ['verified_by_fis' => true];

        $res = $this->postJson('/draws', ['athletes' => $athletes, 'note' => 'dropped', 'id' => 'not-the-id'])->assertCreated();

        $res->assertHeader('Location')
            ->assertJsonPath('mode', 'official')
            ->assertJsonPath('source', 'automatic')
            ->assertJsonPath('verification', 'reproducible')
            ->assertJsonMissingPath('note')
            ->assertJsonCount(20, 'athletes')
            ->assertJsonCount(3, 'groups');
        $this->assertSame(range(1, 20), array_column($res->json('athletes'), 'start_order'));
        $echoed = $res->collect('athletes')->firstWhere('fis_code', '6540001');
        $this->assertArrayNotHasKey('team', $echoed);
        $this->assertSame([], $echoed['seeding']);
        $this->assertSame(1, $echoed['group']);
        $this->assertNotSame('not-the-id', $res->json('id'));
        // Nor later, to anyone.
        $shown = $this->getJson('/draws/'.$res->json('id'))->assertOk()->assertJsonMissingPath('note');
        $this->assertStringNotContainsString('unknown fields', $shown->getContent());
        $this->assertStringNotContainsString('verified_by_fis', $shown->getContent());
    }

    public function test_get_returns_exactly_what_post_returned(): void
    {
        Sanctum::actingAs($this->official());
        $created = $this->postJson('/draws', ['athletes' => $this->athletes(12)])->assertCreated()->json();

        $fetched = $this->getJson('/draws/'.$created['id'])->assertOk()->json();

        $this->assertSame($created, $fetched);
        $this->assertFalse($created['acknowledged']);
    }

    public function test_the_evidence_recomputes_to_the_same_order(): void
    {
        Sanctum::actingAs($this->official());
        $draw = $this->postJson('/draws', ['athletes' => $this->athletes(16)])->assertCreated()->json();
        $evidence = $draw['evidence'];

        $seed = Seed::compute($evidence['start_list_hash'], $evidence['rule_set_hash'], $evidence['external']['randomness'], $evidence['external']['round']);
        $this->assertSame($seed, $evidence['seed']);
        $this->assertSame($evidence['start_list_hash'], CanonicalJson::hash($evidence['start_list']));
        $recomputed = (new DrawEngine)->draw($evidence['start_list'], $draw['rule_set'], $seed);
        $this->assertSame(array_column($recomputed['results'], 'fis_code'), array_column($draw['athletes'], 'fis_code'));
    }

    public function test_unknown_id_is_404(): void
    {
        $this->getJson('/draws/01JZZZZZZZZZZZZZZZZZZZZZZZ')->assertNotFound();
    }

    public function test_creating_a_draw_needs_a_token(): void
    {
        $this->postJson('/draws', ['athletes' => $this->athletes(3)])->assertUnauthorized();
    }

    public function test_viewers_cannot_draw(): void
    {
        Sanctum::actingAs(User::factory()->create(['role' => Role::Viewer]));
        $this->postJson('/draws', ['athletes' => $this->athletes(3)])->assertForbidden();
    }

    public function test_test_draws_are_hidden_from_anonymous_users(): void
    {
        $official = $this->official();
        Sanctum::actingAs($official);
        $id = $this->postJson('/draws', ['athletes' => $this->athletes(5), 'mode' => 'test'])->assertCreated()->json('id');

        $this->app['auth']->forgetGuards();
        $this->getJson("/draws/$id")->assertNotFound();

        $token = $official->createToken('t')->plainTextToken;
        $this->withToken($token)->getJson("/draws/$id")->assertOk()->assertJsonPath('mode', 'test');
    }

    public function test_validation_errors_return_422(): void
    {
        Sanctum::actingAs($this->official());
        $athletes = $this->athletes(4);
        $athletes[1]['fis_code'] = $athletes[0]['fis_code'];
        $this->postJson('/draws', ['athletes' => $athletes])->assertUnprocessable()->assertJsonValidationErrors('athletes.1.fis_code');

        $this->postJson('/draws', ['athletes' => [['fis_code' => '1']]])->assertUnprocessable()
            ->assertJsonValidationErrors(['athletes.0.name', 'athletes.0.birth_year', 'athletes.0.nation']);

        $this->postJson('/draws', ['athletes' => $this->athletes(9), 'groups' => [['from' => 1, 'to' => 7], ['from' => 9, 'to' => null]]])
            ->assertUnprocessable();

        $this->assertSame(0, Draw::count());
    }

    public function test_an_unknown_rule_set_value_is_422_naming_the_field(): void
    {
        Sanctum::actingAs($this->official());
        foreach (['seeding_field' => 'shoe_size', 'seeding_order' => 'sideways', 'tie_policy' => 'coin_flip'] as $key => $value) {
            $this->postJson('/draws', ['athletes' => $this->athletes(5), 'rule_set' => [$key => $value]])
                ->assertUnprocessable()->assertJsonValidationErrors(["rule_set.$key"]);
        }
        $this->postJson('/draws', ['athletes' => $this->athletes(5), 'groups' => [['from' => 1, 'to' => null, 'order' => 'alphabetical']]])
            ->assertUnprocessable()->assertJsonValidationErrors(['groups.0.order']);
        $this->assertSame(0, Draw::count());
    }

    public function test_a_tie_the_rule_set_rejects_is_422_and_spends_no_randomness(): void
    {
        Sanctum::actingAs($this->official());
        $athletes = $this->athletes(10);
        $athletes[6]['fis_points'] = $athletes[7]['fis_points'] = 16;

        $this->postJson('/draws', ['athletes' => $athletes, 'rule_set' => ['tie_policy' => 'reject']])->assertUnprocessable();

        Http::assertNothingSent(); // drand was never asked for a round
        $this->assertSame(0, DrawFailure::count()); // a refused input is not a draw failure
    }

    public function test_the_same_athlete_twice_with_different_rankings_is_422_and_spends_no_randomness(): void
    {
        Sanctum::actingAs($this->official());
        $athletes = $this->athletes(10);
        $athletes[9] = ['fis_points' => 3.5] + $athletes[2]; // athlete 3 again, with other points

        $this->postJson('/draws', ['athletes' => $athletes])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['athletes.9.fis_code' => 'This FIS code appears more than once in the start list.']);

        Http::assertNothingSent();
        $this->assertSame(0, Draw::count());
        $this->assertSame(0, DrawFailure::count());
    }

    public function test_a_probable_duplicate_person_is_drawn_with_a_warning(): void
    {
        Sanctum::actingAs($this->official());
        $athletes = $this->athletes(5);
        $athletes[4] = ['fis_code' => '9999999'] + $athletes[1];

        $id = $this->postJson('/draws', ['athletes' => $athletes])
            ->assertCreated()
            ->assertJsonPath('warnings.0.code', 'possible_duplicate_person')
            ->assertJsonPath('warnings.0.fis_codes', [(string) $athletes[1]['fis_code'], '9999999'])
            ->json('id');

        $this->getJson("/draws/$id")->assertOk()->assertJsonCount(1, 'warnings');
    }

    public function test_impossible_seeding_values_and_missing_fields_are_422(): void
    {
        Sanctum::actingAs($this->official());
        $athletes = $this->athletes(4);
        $athletes[0]['fis_points'] = -1;
        $athletes[1]['rank'] = 0;
        unset($athletes[2]['nation']);

        $this->postJson('/draws', ['athletes' => $athletes])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['athletes.0.fis_points', 'athletes.1.rank', 'athletes.2.nation']);

        Http::assertNothingSent();
    }

    public function test_drand_unreachable_gives_503_and_no_draw(): void
    {
        Sanctum::actingAs($this->official());
        $this->drandDown = true;
        $this->postJson('/draws', ['athletes' => $this->athletes(5)])->assertStatus(503);
        $this->assertSame(0, Draw::count());
    }

    public function test_stored_draws_cannot_be_changed_by_the_model(): void
    {
        $draw = $this->makeDraw();
        $this->expectException(LogicException::class);
        $draw->update(['seed' => str_repeat('0', 64)]);
    }

    public function test_stored_draws_cannot_be_changed_by_direct_sql(): void
    {
        $draw = $this->makeDraw();
        foreach ([
            fn () => DB::table('draws')->where('id', $draw->id)->update(['seed' => str_repeat('0', 64)]),
            fn () => DB::table('draws')->where('id', $draw->id)->update(['external_source' => 'other-beacon']),
            fn () => DB::table('draws')->where('id', $draw->id)->update(['external_chain' => 'other-chain']),
            fn () => DB::table('draws')->where('id', $draw->id)->update(['external_proof' => 'ab']),
            fn () => DB::table('draws')->where('id', $draw->id)->delete(),
            fn () => DB::table('draw_results')->where('draw_id', $draw->id)->update(['start_order' => 99]),
            fn () => DB::table('draw_results')->where('draw_id', $draw->id)->delete(),
        ] as $attempt) {
            try {
                $attempt();
                $this->fail('The database allowed a change to a stored draw.');
            } catch (QueryException $evidence) {
                $this->assertStringContainsString('immutable', $evidence->getMessage());
            }
        }
    }

    public function test_a_retry_with_the_same_idempotency_key_returns_the_stored_draw(): void
    {
        Sanctum::actingAs($this->official());
        $body = ['athletes' => $this->athletes(10)];

        $first = $this->withHeader('Idempotency-Key', 'td-2027-01-09-gs-1')->postJson('/draws', $body)->assertCreated();
        $retry = $this->withHeader('Idempotency-Key', 'td-2027-01-09-gs-1')->postJson('/draws', $body)->assertOk();

        $retry->assertHeader('Idempotent-Replayed', 'true');
        $this->assertSame($first->json(), $retry->json());
        $this->assertSame(1, Draw::count());

        $this->withHeader('Idempotency-Key', 'td-2027-01-09-gs-1')
            ->postJson('/draws', ['athletes' => $this->athletes(11)])->assertStatus(409);
        $this->assertSame(1, Draw::count());
    }

    private function makeDraw(): Draw
    {
        Sanctum::actingAs($this->official());

        return Draw::findOrFail($this->postJson('/draws', ['athletes' => $this->athletes(3)])->assertCreated()->json('id'));
    }
}
