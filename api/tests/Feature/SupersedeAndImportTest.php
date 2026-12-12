<?php

namespace Tests\Feature;

use App\Domain\Draw\CanonicalJson;
use App\Domain\Draw\DrawEngine;
use App\Domain\Draw\RuleSet;
use App\Domain\Draw\Seed;
use App\Domain\Draw\StartList;
use App\Models\Draw;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class SupersedeAndImportTest extends TestCase
{
    use RefreshDatabase;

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

        Sanctum::actingAs(User::factory()->create(['role' => 'admin']));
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
        $export = $this->offlineExport();

        $draw = $this->postJson('/draws/offline', $export)->assertCreated()->json();

        $this->assertSame('offline', $draw['source']);
        $this->assertSame('dice', $draw['evidence']['external']['source']);
        $this->assertSame($export['results'][0]['fis_code'], $draw['athletes'][0]['fis_code']);
        $this->assertSame('2027-01-09T09:04:32.000000Z', $draw['drawn_at']);
        $this->assertSame(74, $draw['details']['time_difference_seconds']);
        $this->getJson("/draws/{$draw['id']}/verify")->assertJsonPath('verified', true);
    }

    public function test_a_changed_offline_export_is_refused(): void
    {
        Sanctum::actingAs($this->official());
        $export = $this->offlineExport();
        [$export['results'][0], $export['results'][1]] = [$export['results'][1], $export['results'][0]];

        $this->postJson('/draws/offline', $export)->assertUnprocessable();

        $export = $this->offlineExport();
        $export['dice'] = '1111111111';
        $this->postJson('/draws/offline', $export)->assertUnprocessable()
            ->assertJsonFragment(['seed does not match the secret and the dice']);
        $this->assertSame(0, Draw::count());
    }

    public function test_a_manual_draw_is_recorded_as_unverifiable(): void
    {
        Sanctum::actingAs($this->official());
        $athletes = array_map(fn ($a, $i) => $a + ['start_order' => 5 - $i], $this->athletes(5), range(0, 4));
        $draw = $this->postJson('/draws/manual', [
            'athletes' => $athletes, 'method' => 'Numbered tokens drawn from a bag by two witnesses',
            'drawn_at' => '2027-01-09T09:10:00+01:00', 'witnesses' => ['A. Witness'],
        ])->assertCreated()->json();

        $this->assertSame('manual', $draw['verification']);
        $this->assertSame('6540005', $draw['athletes'][0]['fis_code']);
        $this->getJson("/draws/{$draw['id']}/verify")->assertJsonPath('verified', false)->assertJsonPath('level', 'manual');
    }

    /** What the offline app produces, built here with the same engine. */
    private function offlineExport(): array
    {
        $start = StartList::normalize($this->athletes(10));
        $rules = RuleSet::resolve(null, null);
        $secret = hash('sha256', 'offline-secret');
        $dice = '3870142596';
        $slh = StartList::hash($start);
        $rsh = CanonicalJson::hash($rules);
        $seed = Seed::compute($slh, $rsh, $secret, Seed::diceRandomness($dice), 0);
        $drawn = (new DrawEngine)->draw($start, $rules, $seed);

        $export = [
            'format' => 'fis-draw-offline/1', 'app_version' => '1.0.0', 'app_sha256' => str_repeat('a', 64),
            'mode' => 'official', 'competition' => $this->competition,
            'start_list' => $start, 'rule_set' => $rules, 'start_list_hash' => $slh, 'rule_set_hash' => $rsh,
            'commitment' => Seed::commitment($secret), 'server_secret' => $secret, 'dice' => $dice,
            'seed' => $seed, 'algorithm' => DrawEngine::ALGORITHM,
            'results' => array_map(fn ($r) => ['fis_code' => $r['fis_code'], 'start_order' => $r['start_order'], 'group' => $r['group']], $drawn['results']),
            'window_opened_at' => '2027-01-09T09:00:02.120+01:00',
            'laptop_draw_time' => '2027-01-09T10:05:46.311+01:00',
            'official_draw_time' => '2027-01-09T10:04:32+01:00',
            'time_difference_seconds' => 74, 'gap_warning' => true, 'gap_reason' => 'laptop clock not synced',
            'operator' => 'TD Example', 'witness' => 'Witness Example',
            'event_log' => [['at' => '2027-01-09T09:00:02.120+01:00', 'step' => 'window_opened', 'values' => []]],
            'superseded' => [],
        ];
        $export['export_hash'] = CanonicalJson::hash($export);

        return $export;
    }
}
