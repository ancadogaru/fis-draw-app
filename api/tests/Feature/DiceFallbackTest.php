<?php

namespace Tests\Feature;

use App\Domain\Access\Role;
use App\Domain\Audit\AuditAction;
use App\Domain\Draw\Seed;
use App\Domain\Draw\Verification;
use App\Domain\Randomness\Dice;
use App\Models\AuditEvent;
use App\Models\User;
use App\Services\DrawService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/** POST /draws/dice: when the beacon is unreachable, the same draw with dice rolled in front of the jury. */
class DiceFallbackTest extends TestCase
{
    use RefreshDatabase;

    private const DICE = '316254162534126';

    private User $delegate;

    /** @var array<string, mixed> */
    private array $body;

    protected function setUp(): void
    {
        parent::setUp();
        $this->fakeDrand();
        $this->delegate = $this->official();
        Sanctum::actingAs($this->delegate);
        $this->body = ['athletes' => $this->athletes(8), 'mode' => 'official', 'competition' => ['codex' => '4711']];
    }

    /** @return array<string, mixed> the dice_fallback offer of a failed draw */
    private function failedDraw(): array
    {
        $this->drandDown = true;
        $res = $this->postJson('/draws', $this->body)->assertStatus(503);
        $this->drandDown = false;

        return $res->json('dice_fallback');
    }

    /**
     * @param  array<string, mixed>  $offer
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function withDice(array $offer, array $overrides = []): array
    {
        return $this->body + ['dice_fallback' => $overrides + [
            'failure_id' => $offer['failure_id'], 'dice' => self::DICE,
            'witnesses' => ['Jury member A', 'Jury member B'], 'reason' => 'drand unreachable at the team captains meeting',
        ]];
    }

    public function test_a_beacon_failure_offers_dice(): void
    {
        $offer = $this->failedDraw();

        $this->assertSame([Dice::ROLLS, Dice::FACES], [$offer['dice_rolls'], $offer['dice_faces']]);
        $this->assertSame(['failure_id', 'expires_at', 'dice_rolls', 'dice_faces'], array_keys($offer));
        $this->assertNotNull($offer['expires_at']);
    }

    public function test_dice_make_a_verifiable_draw(): void
    {
        $offer = $this->failedDraw();

        $res = $this->postJson('/draws/dice', $this->withDice($offer))->assertCreated();

        $res->assertJsonPath('verification', Verification::WitnessedDice->value)
            ->assertJsonPath('evidence.external.source', Dice::SOURCE)
            ->assertJsonPath('evidence.external.randomness', Seed::diceRandomness(self::DICE))
            ->assertJsonPath('details.dice', self::DICE)
            ->assertJsonPath('details.randomness_fallback.failure_id', $offer['failure_id'])
            ->assertJsonPath('details.randomness_fallback.witnesses', ['Jury member A', 'Jury member B']);
        $this->assertFalse($res->json('acknowledged'), 'the TD still confirms it on screen');

        $verify = $this->getJson('/draws/'.$res->json('id').'/verify')->assertOk();
        $verify->assertJsonPath('verified', true)->assertJsonPath('checks.dice_randomness', true);
        $this->assertSame(1, AuditEvent::where('action', AuditAction::DrawCreatedWithDice)->count());
    }

    public function test_dice_draw_once(): void
    {
        $offer = $this->failedDraw();
        $first = $this->postJson('/draws/dice', $this->withDice($offer))->assertCreated();

        // A lost answer, sent again with the same dice: the same draw comes back.
        $this->postJson('/draws/dice', $this->withDice($offer))->assertOk()
            ->assertHeader('Idempotent-Replayed', 'true')->assertJsonPath('id', $first->json('id'));

        $this->postJson('/draws/dice', $this->withDice($offer, ['dice' => '111111111111111']))->assertConflict();
    }

    public function test_the_request_must_be_the_one_that_failed(): void
    {
        $offer = $this->failedDraw();
        $this->body['athletes'] = $this->athletes(9);

        $this->postJson('/draws/dice', $this->withDice($offer))->assertConflict();
    }

    public function test_only_the_official_whose_draw_failed_can_enter_dice(): void
    {
        $offer = $this->failedDraw();
        Sanctum::actingAs($this->official());

        $this->postJson('/draws/dice', $this->withDice($offer))->assertConflict();
    }

    public function test_the_fallback_expires(): void
    {
        $offer = $this->failedDraw();
        $this->travel(DrawService::DICE_FALLBACK_MINUTES + 1)->minutes();

        $this->postJson('/draws/dice', $this->withDice($offer))->assertConflict();
    }

    public function test_dice_witnesses_and_a_reason_are_required(): void
    {
        $offer = $this->failedDraw();

        $this->postJson('/draws/dice', $this->withDice($offer, ['dice' => '123']))->assertUnprocessable();
        $this->postJson('/draws/dice', $this->withDice($offer, ['witnesses' => []]))->assertUnprocessable();
        $this->postJson('/draws/dice', $this->withDice($offer, ['reason' => '']))->assertUnprocessable();
    }

    public function test_viewers_cannot_enter_dice(): void
    {
        $offer = $this->failedDraw();
        Sanctum::actingAs(User::factory()->create(['role' => Role::Viewer]));

        $this->postJson('/draws/dice', $this->withDice($offer))->assertForbidden();
    }
}
