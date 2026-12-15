<?php

namespace Tests\Feature;

use App\Domain\Access\Role;
use App\Domain\Draw\CanonicalJson;
use App\Domain\Draw\Seed;
use App\Models\Draw;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class SupersedeAndImportTest extends TestCase
{
    use RefreshDatabase;

    /** @var array<string, mixed> */
    private array $competition = ['name' => 'Example GS', 'codex' => '0042', 'date' => '2027-01-09'];

    protected function setUp(): void
    {
        parent::setUp();
        $this->fakeDrand();
    }

    public function test_only_one_official_draw_per_competition(): void
    {
        Sanctum::actingAs($this->official());
        $this->postJson('/draws', ['athletes' => $this->athletes(5), 'competition' => $this->competition])->assertCreated();
        $this->postJson('/draws', ['athletes' => $this->athletes(5), 'competition' => $this->competition])->assertStatus(409);
        // Test draws are always allowed.
        $this->postJson('/draws', ['athletes' => $this->athletes(5), 'competition' => $this->competition, 'mode' => 'test'])->assertCreated();
    }

    public function test_an_admin_can_supersede_with_a_reason_and_both_draws_stay_on_record(): void
    {
        Sanctum::actingAs($this->official());
        $old = $this->postJson('/draws', ['athletes' => $this->athletes(6), 'competition' => $this->competition])->json('id');

        $this->postJson("/draws/$old/supersede", ['athletes' => $this->athletes(7), 'reason_code' => 'factual_error', 'reason' => 'Athlete 7 was missing from the start list.'])
            ->assertForbidden();

        Sanctum::actingAs(User::factory()->create(['role' => Role::Admin]));
        $this->postJson("/draws/$old/supersede", ['athletes' => $this->athletes(7), 'reason_code' => 'did_not_like_it', 'reason' => 'We prefer another order.'])
            ->assertUnprocessable();

        $new = $this->postJson("/draws/$old/supersede", ['athletes' => $this->athletes(7), 'reason_code' => 'postponement', 'reason' => 'Race postponed by one day (ICR 217.5).'])
            ->assertCreated()->assertJsonPath('supersedes_draw_id', $old)->json('id');

        $this->getJson("/draws/$old")->assertOk()->assertJsonPath('status', 'superseded')->assertJsonPath('superseded_by', $new);
        $this->assertDatabaseHas('audit_events', ['action' => 'draw.superseded', 'subject_id' => $new]);
    }

    public function test_an_offline_export_is_recomputed_and_imported(): void
    {
        Sanctum::actingAs($this->official());
        $export = $this->buildOfflineExport($this->competition);

        $draw = $this->postJson('/draws/offline', $export)->assertCreated()->json();

        $this->assertSame('offline', $draw['source']);
        $this->assertSame('dice', $draw['evidence']['external']['source']);
        $this->assertSame($export['results'][0]['fis_code'], $draw['athletes'][0]['fis_code']);
        $this->assertSame('2027-01-09T09:05:46.311000Z', $draw['drawn_at']);
        $this->getJson("/draws/{$draw['id']}/verify")->assertJsonPath('verified', true);
    }

    public function test_a_changed_offline_export_is_refused(): void
    {
        Sanctum::actingAs($this->official());
        $export = $this->buildOfflineExport($this->competition);
        [$export['results'][0], $export['results'][1]] = [$export['results'][1], $export['results'][0]];

        $this->postJson('/draws/offline', $export)->assertUnprocessable();

        $export = $this->buildOfflineExport($this->competition);
        $export['dice'] = '111111111111111';
        $this->postJson('/draws/offline', $export)->assertUnprocessable()
            ->assertJsonFragment(['seed does not match the dice']);
        $this->assertSame(0, Draw::count());
    }

    /** A rule set changed in the file and every hash recomputed: refused with the reason (422), never a server error. */
    public function test_an_offline_export_with_a_broken_rule_set_is_refused_clearly(): void
    {
        Sanctum::actingAs($this->official());
        $cases = [
            'Unknown tie policy coin_flip.' => fn (array $ruleSet) => ['tie_policy' => 'coin_flip'] + $ruleSet,
            'Unknown seeding order sideways.' => fn (array $ruleSet) => ['seeding_order' => 'sideways'] + $ruleSet,
            'The rule set is incomplete or not in its resolved form.' => function (array $ruleSet) {
                unset($ruleSet['tie_policy']);

                return $ruleSet;
            },
        ];
        foreach ($cases as $message => $break) {
            $export = $this->buildOfflineExport($this->competition);
            $export['rule_set'] = $break($export['rule_set']);
            $export['rule_set_hash'] = CanonicalJson::hash($export['rule_set']);
            $export['seed'] = Seed::compute($export['start_list_hash'], $export['rule_set_hash'], Seed::diceRandomness($export['dice']), 0);
            unset($export['export_hash']);
            $export['export_hash'] = CanonicalJson::hash($export);

            $this->postJson('/draws/offline', $export)->assertUnprocessable()->assertJsonFragment([$message]);
        }
        $this->assertSame(0, Draw::count());
    }

    public function test_a_manual_draw_is_recorded_as_unverifiable(): void
    {
        Sanctum::actingAs($this->official());
        $athletes = array_map(fn ($athlete, $index) => $athlete + ['start_order' => 5 - $index], $this->athletes(5), range(0, 4));
        $draw = $this->postJson('/draws/manual', [
            'athletes' => $athletes,
            'method' => 'Numbered tokens drawn from a bag by two witnesses',
            'drawn_at' => '2027-01-09T09:10:00+01:00',
            'witnesses' => ['A. Witness'],
        ])->assertCreated()->json();

        $this->assertSame('manual', $draw['verification']);
        $this->assertSame('6540005', $draw['athletes'][0]['fis_code']);
        $this->getJson("/draws/{$draw['id']}/verify")->assertJsonPath('verified', false)->assertJsonPath('level', 'manual');
    }
}
