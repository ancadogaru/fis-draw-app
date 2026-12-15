<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * Draws for the independent verifier. Makes draws of every kind through the API, checks
 * each with GET /draws/{id}/verify, and writes each as GET /draws/{id} returns it to
 * VERIFIER_EXPORT_DIR (default storage/framework/testing/verifier-draws). CI then runs
 * tools/verify.py on every file, so the PHP engine and the Python verifier must agree
 * on draws the API really made, not only on the published test vectors.
 */
class VerifierExportTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->fakeDrand();
        Sanctum::actingAs($this->official());
    }

    public function test_draws_of_every_kind_are_exported_for_the_verifier(): void
    {
        $directory = $this->exportDirectory();

        foreach ($this->drawRequests() as $name => $body) {
            $id = $this->postJson('/draws', $body + ['mode' => 'test'])->assertCreated()->json('id');
            $this->getJson("/draws/$id/verify")->assertOk()->assertJsonPath('verified', true);

            $draw = $this->getJson("/draws/$id")->assertOk()->getContent();
            file_put_contents("$directory/$name.json", $draw);
        }

        $this->assertCount(count($this->drawRequests()), glob("$directory/*.json") ?: []);
    }

    /** @return array<string, array<string, mixed>> file name => POST /draws body */
    private function drawRequests(): array
    {
        $boundaryTie = $this->athletes(20);
        $boundaryTie[6]['fis_points'] = $boundaryTie[7]['fis_points'] = $boundaryTie[8]['fis_points'] = 17;
        $someUnseeded = $this->athletes(18);
        unset($someUnseeded[3]['fis_points'], $someUnseeded[11]['fis_points']);
        $worldCupPoints = array_map(fn (array $athlete) => $athlete + ['wc_points' => 1000 - 10 * $athlete['fis_points']], $this->athletes(12));

        return [
            'default-groups' => ['athletes' => $this->athletes(25)],
            'one-athlete' => ['athletes' => $this->athletes(1)],
            'custom-group-orders' => [
                'athletes' => $this->athletes(16),
                'groups' => [
                    ['from' => 1, 'to' => 5, 'order' => 'reverse_seeding'],
                    ['from' => 6, 'to' => 10, 'order' => 'random'],
                    ['from' => 11, 'to' => null, 'order' => 'by_seeding'],
                ],
            ],
            'tie-fis' => ['athletes' => $boundaryTie, 'rule_set' => ['tie_policy' => 'fis']],
            'tie-extend-group' => ['athletes' => $boundaryTie, 'rule_set' => ['tie_policy' => 'extend_group']],
            'tie-draw-tie' => ['athletes' => $boundaryTie, 'rule_set' => ['tie_policy' => 'draw_tie']],
            'unseeded-athletes' => ['athletes' => $someUnseeded],
            'world-cup-points-descending' => [
                'athletes' => $worldCupPoints,
                'rule_set' => ['seeding_field' => 'wc_points', 'seeding_order' => 'desc'],
            ],
        ];
    }

    private function exportDirectory(): string
    {
        $directory = getenv('VERIFIER_EXPORT_DIR') ?: storage_path('framework/testing/verifier-draws');
        if (! is_dir($directory)) {
            mkdir($directory, 0o775, true);
        }
        array_map('unlink', glob("$directory/*.json") ?: []);

        return $directory;
    }
}
