<?php

namespace Tests\Unit\Services;

use App\Domain\Audit\AuditAction;
use App\Domain\Draw\CanonicalJson;
use App\Domain\Draw\DrawMode;
use App\Domain\Draw\DrawResultRows;
use App\Domain\Draw\DrawSource;
use App\Domain\Draw\DrawStatus;
use App\Domain\Draw\RuleSet;
use App\Domain\Draw\SignedBundle;
use App\Domain\Draw\StartList;
use App\Domain\Draw\Verification;
use App\Models\AuditEvent;
use App\Models\Draw;
use App\Models\User;
use App\Services\DrawWriter;
use App\Services\ManualDrawService;
use App\Services\Signing\Signer;
use App\Services\TransactionalDrawWriter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\CoversClass;
use RuntimeException;
use Tests\TestCase;

#[CoversClass(TransactionalDrawWriter::class)]
class TransactionalDrawWriterTest extends TestCase
{
    use RefreshDatabase;

    /**
     * Columns of a manual test draw: the simplest draw there is.
     *
     * @return array<string, mixed>
     */
    private function attributes(User $user): array
    {
        $athletes = StartList::normalize($this->athletes(1));
        $ruleSet = RuleSet::resolve(null, null);

        return [
            'mode' => DrawMode::Test,
            'source' => DrawSource::Manual,
            'status' => DrawStatus::Completed,
            'verification' => Verification::Manual,
            'rule_set' => $ruleSet,
            'rule_set_hash' => CanonicalJson::hash($ruleSet),
            'start_list_hash' => StartList::hash($athletes),
            'groups' => [],
            'external_source' => ManualDrawService::NO_RANDOMNESS,
            'algorithm' => ManualDrawService::ALGORITHM,
            'created_by' => $user->id,
        ];
    }

    /** @return list<array<string, mixed>> */
    private function results(): array
    {
        $athletes = StartList::normalize($this->athletes(1));
        $drawn = [[
            'fis_code' => '6540001',
            'rank' => 1,
            'seeded' => false,
            'group' => 1,
            'position_in_group' => 1,
            'start_order' => 1,
        ]];

        return DrawResultRows::from($drawn, $athletes, $athletes);
    }

    public function test_is_the_bound_draw_writer(): void
    {
        $this->assertInstanceOf(TransactionalDrawWriter::class, app(DrawWriter::class));
    }

    public function test_stores_the_signed_draw_with_its_results_and_audit_event(): void
    {
        $user = $this->official();
        $draw = app(DrawWriter::class)->write($this->attributes($user), $this->results(), $user, AuditAction::DrawManualRecorded);

        $this->assertSame(['6540001'], $draw->results->pluck('fis_code')->all());
        $bundle = SignedBundle::of($draw->getAttributes() + ['created_at' => $draw->created_at], ['6540001']);
        $this->assertTrue(app(Signer::class)->verify($bundle, $draw->signature));
        $this->assertSame(app(Signer::class)->keyId(), $draw->signing_key_id);
        $this->assertTrue(AuditEvent::where('subject_id', $draw->id)->exists());
    }

    public function test_nothing_is_stored_when_the_extra_writes_fail(): void
    {
        $user = $this->official();
        try {
            app(DrawWriter::class)->write($this->attributes($user), $this->results(), $user, AuditAction::DrawManualRecorded,
                fn () => throw new RuntimeException('extra write failed'));
            $this->fail('The exception should reach the caller');
        } catch (RuntimeException $exception) {
            $this->assertSame('extra write failed', $exception->getMessage());
        }

        $this->assertSame(0, Draw::count());
        $this->assertSame(0, AuditEvent::count());
    }
}
